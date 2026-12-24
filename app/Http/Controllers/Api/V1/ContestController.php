<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContestEntry;
use App\Models\User;
use App\Services\Contest\Contest;
use App\Services\Contest\ContestPdf;
use App\Services\Contest\ContestScorer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** "Lomba Desain Rumah": the page /event calls these with the tester's own account. */
class ContestController extends Controller
{
    /** Kilobytes. Survey photos go into the PDF as taken, so a complete report is large. */
    private const MAX_PDF_KB = 61_440;

    private const MAX_IMAGE_KB = 15_360;

    private const LINK_SECONDS = 120;

    public function show(): JsonResponse
    {
        abort_unless(Contest::isVisible(), 404);

        return response()->json(['event' => Contest::publicPayload()]);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->mine($request->user());
    }

    public function join(Request $request): JsonResponse
    {
        $this->mustBeOpen();
        Contest::join($request->user());

        return $this->mine($request->user());
    }

    /** One file per call; the score is ready in the answer. A new file replaces the old one. */
    public function upload(Request $request, string $slot): JsonResponse
    {
        $this->mustBeOpen();
        $isPdf = $slot !== 'view3d';
        $request->validate([
            'file' => ['required', 'file', $isPdf ? 'mimes:pdf' : 'mimes:jpg,jpeg,png', 'max:'.($isPdf ? self::MAX_PDF_KB : self::MAX_IMAGE_KB)],
        ], [
            'file.uploaded' => 'File tidak sampai ke server, mungkin terlalu besar. Kurangi foto lalu coba lagi.',
            'file.max' => 'File terlalu besar. Batasnya '.($isPdf ? '60' : '15').' MB.',
            'file.mimes' => $isPdf ? 'File harus PDF dari SketYuk!.' : 'File harus gambar JPG atau PNG.',
        ]);
        $file = $request->file('file');
        $user = $request->user();

        $facts = $isPdf ? $this->readPdf($slot, (string) $file->get()) : $this->readImage($file->getRealPath());
        $sha = hash_file('sha256', $file->getRealPath());
        Contest::join($user);

        DB::transaction(function () use ($user, $slot, $file, $facts, $sha): void {
            $entry = ContestEntry::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $copied = ContestEntry::where('user_id', '!=', $user->id)->whereNotNull('files')->get(['id', 'files'])
                ->contains(fn (ContestEntry $e) => collect($e->files)->contains('sha', $sha));
            if ($copied) {
                $this->reject('File ini sudah dikirim peserta lain. Kirim karyamu sendiri.');
            }

            $files = $entry->files ?? [];
            $old = $files[$slot]['path'] ?? null;
            $files[$slot] = [
                'path' => $file->store($entry->folder(), ContestEntry::DISK),
                'name' => Str::limit(basename($file->getClientOriginalName()), 120, ''),
                'size' => $file->getSize(),
                'sha' => $sha,
                'facts' => $facts,
                'uploaded_at' => now()->toIso8601String(),
            ];
            $result = ContestScorer::score(array_map(fn (array $f) => $f['facts'], $files));
            $entry->update([
                'files' => $files,
                'result' => $result,
                'auto_score' => $result['total'],
                'is_valid' => $result['valid'],
                'last_upload_at' => now(),
            ]);
            if ($old) {
                DB::afterCommit(fn () => Storage::disk(ContestEntry::DISK)->delete($old));
            }
        });

        return $this->mine($user);
    }

    /** The app's event button: a one-time code so the page opens already signed in. */
    public function link(Request $request): JsonResponse
    {
        abort_unless(Contest::isVisible(), 404);
        $code = Str::random(48);
        Cache::put('contest-link:'.hash('sha256', $code), $request->user()->id, self::LINK_SECONDS);

        // After "#", so the code never reaches a server log.
        return response()->json(['url' => route('event').'#kode='.$code]);
    }

    public function session(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:48']]);
        $user = User::find(Cache::pull('contest-link:'.hash('sha256', $data['code'])));
        if (! $user?->is_active) {
            return response()->json(['message' => 'Tautan sudah kedaluwarsa. Buka lagi dari aplikasi, atau masuk di sini.'], 401);
        }

        return response()->json([
            'token' => $user->createToken('SketYuk! Lomba', ['*'], now()->addDays(7))->plainTextToken,
        ]);
    }

    private function mine(User $user): JsonResponse
    {
        $user->refresh();
        $entry = ContestEntry::where('user_id', $user->id)->first();
        $rank = null;
        if ($entry?->counts()) {
            $rank = Contest::ranking()->search(fn (ContestEntry $e) => $e->id === $entry->id) + 1;
        }

        return response()->json([
            'event' => Contest::publicPayload(),
            'user' => ['name' => $user->name, 'email' => $user->email, 'is_pro' => $user->isProActive()],
            'entry' => $entry ? [
                'files' => collect($entry->files)->map(fn (array $f) => ['name' => $f['name'], 'size' => $f['size'], 'uploaded_at' => $f['uploaded_at']]) ?: (object) [],
                'result' => $entry->result ?? ContestScorer::score([]),
                'score' => $entry->finalScore(),
                'judge_note' => $entry->judge_note,
                'is_valid' => $entry->is_valid,
                'is_disqualified' => $entry->is_disqualified,
                'rank' => $rank,
                'prize_status' => $entry->prize_status,
            ] : null,
        ]);
    }

    private function readPdf(string $slot, string $bytes): array
    {
        $pdf = ContestPdf::read($bytes);
        $facts = $slot === 'survey' ? ContestScorer::readSurvey($pdf) : ContestScorer::readRab($pdf);
        if ($facts === null) {
            $this->reject($slot === 'survey'
                ? 'Ini bukan Laporan Hasil Survey dari SketYuk!. Buat lewat tab Export di sketmu, lalu kirim file aslinya.'
                : 'Ini bukan PDF Penawaran Resmi (SPH) dari SketYuk!, atau tabel RAB-nya tidak ikut. Buat lewat tab Export di sketmu.');
        }

        return $facts;
    }

    private function readImage(string $path): array
    {
        [$width, $height] = getimagesize($path) ?: [0, 0];
        if (max($width, $height) < 1000) {
            $this->reject('Gambarnya terlalu kecil. Ambil lewat ikon kamera di 3D Realistis.');
        }

        return ['width' => $width, 'height' => $height];
    }

    private function mustBeOpen(): void
    {
        $status = Contest::status();
        if ($status !== 'running') {
            $this->reject($status === 'preview' ? 'Lomba belum dimulai.' : 'Lomba sudah ditutup.', 'event');
        }
    }

    private function reject(string $message, string $field = 'file'): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
