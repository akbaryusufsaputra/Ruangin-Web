<?php

namespace App\Services\Contest;

/**
 * Automatic score of an entry, 100 points: Laporan Hasil Survey 50, RAB 30, denah 2D 10 and
 * 3D Realistis 10. Reads the texts the app prints (Indonesian and English), so a change to the
 * labels in the app's app_id.arb / app_en.arb (sr*, rc*, expPdf*) must be repeated in LABELS.
 *
 * What it cannot see (is the 3D picture really isometric, are the photos of a real room) is
 * checked by a person or Claude in the panel, with an adjustment or a disqualification.
 */
class ContestScorer
{
    public const SLOTS = ['survey', 'rab', 'view3d'];

    public const MAX = ['survey' => 50, 'rab' => 30, 'view' => 20];

    private const LABELS = [
        'survey_title' => 'Laporan Hasil Survey|Site Survey Report',
        'client' => 'Klien|Client',
        'address' => 'Alamat|Address',
        'date' => 'Tanggal survey|Survey date',
        'surveyor' => 'Surveyor',
        'rooms' => 'Jumlah ruangan|Rooms',
        'summary' => 'Ringkasan Ruangan|Room Summary',
        'plan' => 'Denah|Floor Plan',
        'purpose' => 'Fungsi|Use',
        'floor' => 'Luas lantai|Floor area',
        'note' => 'Catatan|Notes',
        'condition' => 'Baik|Rusak Ringan|Rusak Sedang|Rusak Berat',
        'photos' => 'Foto Before|Foto Progress|Foto After|Before photos|Progress photos|After photos',
        'work' => 'Rencana Pekerjaan|Work Plan',
        'no_work' => 'Belum ada rencana pekerjaan|No work planned yet',
        'recap' => 'Rekap Pekerjaan & Biaya|Works & Cost Recap',
        'rab_title' => 'Rincian Kebutuhan Material & Estimasi|Material Requirements & Cost Estimate',
        'rab_head' => 'No Material / Pekerjaan Qty Satuan Estimasi|No Material / Work Qty Unit Estimate',
        'rab_end' => 'Estimasi Jadwal & Tenaga Kerja|Schedule & Labor Estimate|Lampiran Foto Survei Lapangan|Site Survey Photo Attachments|Syarat & Termin Pembayaran|Payment Terms & Schedule|Hormat kami|Best regards',
        'rab_total' => 'TOTAL PENAWARAN KLIEN|TOTAL ESTIMASI MATERIAL|TOTAL CLIENT QUOTATION|TOTAL MATERIAL ESTIMATE',
        'rab_labor' => 'Biaya Jasa / Upah Tukang|Labor / Service Cost|Estimasi Jadwal & Tenaga Kerja|Schedule & Labor Estimate',
        'rab_photos' => 'Lampiran Foto Survei Lapangan|Site Survey Photo Attachments',
    ];

    /** What a survey PDF holds, or null when it is not the app's Laporan Hasil Survey. */
    public static function readSurvey(ContestPdf $pdf): ?array
    {
        $t = $pdf->text;
        $l = fn (string $key) => '(?:'.self::LABELS[$key].')';
        if (! $pdf->fromApp || ! preg_match("~{$l('client')} ((?:(?!{$l('client')} ).)*?) {$l('address')} (.*?) {$l('date')} .*? {$l('surveyor')} (.*?) {$l('rooms')} (\d+)~u", $t, $cover)
            || ! preg_match("~{$l('survey_title')}~u", $t)) {
            return null;
        }
        // The sign-off block also says "Klien", so the cover match starts at the last one before the address.
        $rooms = (int) $cover[4];
        $summary = preg_match("~{$l('summary')}(.*?)(?:{$l('plan')}|{$l('floor')})~u", $t, $m) ? $m[1] : '';
        $body = preg_split("~{$l('recap')}~u", $t)[0];

        // One block per room, from its "Fungsi ... Luas lantai" to the next one.
        preg_match_all("~{$l('purpose')} (\S(?:(?!{$l('purpose')} ).)*?) {$l('floor')} (.*?)(?={$l('purpose')} (?:(?!{$l('purpose')} ).)*? {$l('floor')} |$)~us", $body, $blocks, PREG_SET_ORDER);
        // The white-label logo is drawn on every page; a photo is drawn once.
        preg_match_all('/\x01(I\d+)\x02/', $t, $marks);
        $once = array_filter(array_count_values($marks[1]), fn (int $n) => $n === 1);

        $purposes = $notes = $works = $withPhotos = $photos = 0;
        foreach ($blocks as [, $purpose, $block]) {
            $purposes += trim($purpose) !== '-' ? 1 : 0;
            $beforePhotos = preg_split("~{$l('photos')}|{$l('work')}~u", $block)[0];
            $notes += preg_match("~{$l('note')} \S~u", $beforePhotos);
            $works += preg_match("~{$l('work')}~u", $block) && ! preg_match("~{$l('no_work')}~u", $block) ? 1 : 0;
            preg_match_all('/\x01(I\d+)\x02/', $block, $inBlock);
            $shots = preg_match("~{$l('photos')}~u", $block) ? count(array_intersect_key(array_flip($inBlock[1]), $once)) : 0;
            $photos += $shots;
            $withPhotos += $shots > 0 ? 1 : 0;
        }

        $filled = fn (string $v) => ! in_array(trim($v), ['', '-'], true);

        return [
            'rooms' => $rooms,
            'client' => $filled($cover[1]),
            'address' => $filled($cover[2]),
            'surveyor' => $filled($cover[3]),
            'purposes' => min($purposes, $rooms),
            'conditions' => min(preg_match_all("~\b{$l('condition')}\b~u", $summary), $rooms),
            'notes' => min($notes, $rooms),
            'works' => min($works, $rooms),
            'rooms_with_photos' => min($withPhotos, $rooms),
            // The same picture used again counts once.
            'photos' => min($photos, $pdf->distinctPhotos),
            'plan' => (bool) preg_match("~{$l('summary')}.*?{$l('plan')}~u", $body),
        ];
    }

    /** What a RAB PDF holds, or null when it is not the app's "PDF Penawaran Resmi (SPH)" with its table. */
    public static function readRab(ContestPdf $pdf): ?array
    {
        $l = fn (string $key) => '(?:'.self::LABELS[$key].')';
        if (! $pdf->fromApp || ! preg_match("~{$l('rab_title')}(.*?)(?:{$l('rab_total')} Rp ?([\d.,]+)|$)~us", $pdf->text, $m)) {
            return null;
        }
        // The table head is printed again on every page.
        $table = trim(preg_replace("~{$l('rab_head')}~u", '', preg_split("~{$l('rab_end')}~u", $m[1])[0]));
        $rows = $priced = 0;
        // Row n ends with its price (or "-") right before n + 1, so numbers inside a name do not count.
        while (preg_match('/^'.($rows + 1).' .*?(Rp ?[\d.,]+|-)(?: +(?='.($rows + 2).' )|$)/us', $table, $row)) {
            $rows++;
            $priced += preg_match('/[1-9]/', $row[1]);
            $table = substr($table, strlen($row[0]));
        }

        return [
            'rows' => $rows,
            'priced' => $priced,
            'total' => (int) preg_replace('/\D/', '', $m[2] ?? ''),
            'labor' => (bool) preg_match("~{$l('rab_labor')}~u", $pdf->text),
            'photos' => (bool) preg_match("~{$l('rab_photos')}~u", $pdf->text),
            'plan' => $pdf->strokes >= 4,
        ];
    }

    /**
     * @param  array{survey?: ?array, rab?: ?array, view3d?: ?array}  $facts  per uploaded file
     * @return array{total: float, valid: bool, parts: list<array>}
     */
    public static function score(array $facts): array
    {
        $s = $facts['survey'] ?? null;
        $r = $facts['rab'] ?? null;
        $v = $facts['view3d'] ?? null;
        $rooms = max(1, $s['rooms'] ?? 1);
        $share = fn (string $key) => ($s[$key] ?? 0) / $rooms;
        $item = fn (string $label, float $got, int $max, string $hint) => [
            'label' => $label, 'points' => round($got, 1), 'max' => $max, 'hint' => $got + 0.05 < $max ? $hint : null,
        ];

        $cover = (($s['client'] ?? false) ? 2 : 0) + (($s['address'] ?? false) ? 2 : 0) + (($s['surveyor'] ?? false) ? 2 : 0);
        $photos = $s['photos'] ?? 0;
        $rows = $r['rows'] ?? 0;
        $hasPlan = ($s['plan'] ?? false) || ($r['plan'] ?? false);
        $planRooms = ($s['plan'] ?? false) ? ($s['rooms'] ?? 0) : 1;

        $parts = [
            ['key' => 'survey', 'title' => 'Laporan Hasil Survey', 'max' => self::MAX['survey'], 'items' => [
                $item('Data sampul: klien, alamat, surveyor', $cover, 6, 'Isi ketiganya saat membuat laporan.'),
                $item('Jumlah ruangan', 6 * min(1, ($s['rooms'] ?? 0) / 5), 6, 'Nilai penuh mulai 5 ruangan.'),
                $item('Fungsi, kondisi, dan catatan ruangan', 3 * $share('purposes') + 3 * $share('conditions') + 2 * $share('notes'), 8, 'Lengkapi Kartu Ruangan di semua ruangan.'),
                $item('Semua ruangan ada fotonya', 8 * $share('rooms_with_photos'), 8, 'Tambah minimal 1 foto di tiap ruangan.'),
                $item('Banyaknya foto', 14 * min(1, $photos / 20), 14, "Terbaca {$photos} foto berbeda. Nilai penuh mulai 20 foto."),
                $item('Rencana pekerjaan tiap ruangan', 8 * $share('works'), 8, 'Isi rencana pekerjaan di semua ruangan.'),
            ]],
            ['key' => 'rab', 'title' => 'Perhitungan RAB', 'max' => self::MAX['rab'], 'items' => [
                $item('Banyaknya baris material', 12 * min(1, $rows / 20), 12, "Terbaca {$rows} baris. Nilai penuh mulai 20 baris."),
                $item('Semua baris ada harganya', $rows > 0 ? 8 * ($r['priced'] / $rows) * min(1, $rows / 5) : 0, 8, 'Isi harga material yang masih kosong.'),
                $item('Total biaya tercetak', ($r['total'] ?? 0) > 0 ? 4 : 0, 4, 'Total muncul setelah harga diisi.'),
                $item('Upah atau jadwal tukang', ($r['labor'] ?? false) ? 3 : 0, 3, 'Nyalakan Penawaran Klien atau hitung ongkos tukang.'),
                $item('Lampiran foto di RAB', ($r['photos'] ?? false) ? 3 : 0, 3, 'Centang lampiran foto saat membuat PDF.'),
            ]],
            ['key' => 'view', 'title' => 'Denah 2D dan 3D Realistis', 'max' => self::MAX['view'], 'items' => [
                $item('Denah 2D di dalam PDF', $hasPlan ? 6 + 4 * min(1, $planRooms / 4) : 0, 10, $hasPlan ? 'Nilai penuh mulai 4 ruangan di Laporan Hasil Survey.' : 'Denah dibaca dari PDF laporan atau RAB.'),
                $item('Gambar 3D Realistis tampak isometri', $v ? 10 : 0, 10, 'Buka 3D Realistis, putar sampai tampak dari pojok atas, lalu ketuk ikon kamera.'),
            ]],
        ];

        $total = 0.0;
        foreach ($parts as &$part) {
            $part['points'] = round(array_sum(array_column($part['items'], 'points')), 1);
            $total += $part['points'];
        }

        return ['total' => round($total, 1), 'valid' => $hasPlan && $v !== null, 'parts' => $parts];
    }
}
