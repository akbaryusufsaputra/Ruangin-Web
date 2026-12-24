<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContestEntry;
use App\Services\Contest\Contest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "Lomba Desain": show/hide, the steps (preview → running → judging → done), ranking and corrections. */
class ContestController extends Controller
{
    /** Status => what it may change to. "done" is reached only through finish(). */
    private const NEXT = [
        'preview' => ['running'],
        'running' => ['judging'],
        'judging' => ['running'],
        'done' => [],
    ];

    /** A hidden, running contest is a trial and may go back to "not started". */
    private static function next(): array
    {
        $status = Contest::status();

        return [...self::NEXT[$status], ...($status === 'running' && ! Contest::isVisible() ? ['preview'] : [])];
    }

    public function index(): Response
    {
        return Inertia::render('Admin/Contest/Index', [
            'breadcrumbs' => $this->crumbs(['App Management' => route('admin.contest.index'), 'Lomba Desain' => route('admin.contest.index')]),
            'event' => Contest::publicPayload(),
            'next' => self::next(),
            'visible' => Contest::isVisible(),
            'pageUrl' => route('event'),
            'entries' => Contest::ranking()->map(fn (ContestEntry $e, int $i) => [
                'id' => $e->id,
                'rank' => $e->counts() ? $i + 1 : null,
                'user_id' => $e->user_id,
                'name' => $e->user->name,
                'email' => $e->user->email,
                'package' => $e->user->package?->name,
                'files' => collect($e->files)->map(fn (array $f) => ['name' => $f['name'], 'size' => $f['size']]),
                'parts' => $e->result['parts'] ?? [],
                'auto_score' => $e->auto_score,
                'adjustment' => $e->adjustment,
                'score' => $e->finalScore(),
                'bugs' => $e->bugs,
                'judge_note' => $e->judge_note,
                'is_valid' => $e->is_valid,
                'is_disqualified' => $e->is_disqualified,
                'last_upload_at' => $e->last_upload_at?->toIso8601String(),
                'prize_status' => $e->prize_status,
            ]),
        ]);
    }

    public function status(Request $request): RedirectResponse
    {
        $from = Contest::status();
        $data = $request->validate(['status' => ['required', Rule::in(self::next())]]);
        Contest::setStatus($data['status']);
        log_activity("Lomba desain: {$from} → {$data['status']}.", action: 'contest.status');

        return $this->done('admin.contest.index', 'Status lomba berhasil diubah.');
    }

    public function visibility(Request $request): RedirectResponse
    {
        $visible = $request->validate(['visible' => ['required', 'boolean']])['visible'];
        Contest::setVisible((bool) $visible);
        log_activity('Lomba desain: '.($visible ? 'ditampilkan ke tester' : 'disembunyikan').'.', action: 'contest.visibility');

        return $this->done('admin.contest.index', $visible ? 'Event sekarang tampil ke tester.' : 'Event sekarang tersembunyi.');
    }

    public function finish(Request $request): RedirectResponse
    {
        if (Contest::status() !== 'judging') {
            return $this->failed('Tutup lombanya dulu.');
        }
        $ranked = Contest::finish($request->user());
        log_activity("Lomba desain selesai: {$ranked->count()} peserta diberi hadiah.", action: 'contest.finished');

        return $this->done('admin.contest.index', "Pemenang diumumkan dan {$ranked->count()} peserta diproses.");
    }

    public function judge(Request $request, ContestEntry $entry): RedirectResponse
    {
        if (Contest::status() === 'done') {
            return $this->failed('Pemenang sudah diumumkan, nilai tidak bisa diubah.');
        }
        $data = $request->validate([
            'adjustment' => ['required', 'numeric', 'between:-100,100'],
            'is_disqualified' => ['required', 'boolean'],
            'judge_note' => ['nullable', 'string', 'max:500', Rule::requiredIf(fn () => (float) $request->input('adjustment') !== 0.0 || $request->boolean('is_disqualified'))],
        ], ['judge_note.required' => 'Tulis alasannya, karena peserta akan membacanya.']);
        $entry->update($data);
        log_activity("Koreksi nilai lomba {$entry->user?->name}: {$data['adjustment']}".($data['is_disqualified'] ? ', gugur' : ''), $entry, action: 'contest.judged');

        return $this->done('admin.contest.index', 'Koreksi nilai tersimpan.');
    }

    public function file(ContestEntry $entry, string $slot): StreamedResponse
    {
        $file = $entry->files[$slot] ?? null;
        abort_if($file === null || ! Storage::disk(ContestEntry::DISK)->exists($file['path']), 404);
        $ext = pathinfo($file['path'], PATHINFO_EXTENSION);

        return Storage::disk(ContestEntry::DISK)->response($file['path'], "peserta-{$entry->user_id}-{$slot}.{$ext}");
    }
}
