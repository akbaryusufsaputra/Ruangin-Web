<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\FeedbackBugReportedMail;
use App\Models\AppSetting;
use App\Models\ContentReport;
use App\Models\Feedback;
use App\Models\FeedbackComment;
use App\Models\User;
use App\Services\FounderSlots;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/** In-app "Masukan & Lapor Bug" board: list, submit, detail, upvote, comment, report. */
class FeedbackController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'category' => ['nullable', Rule::in(array_keys(Feedback::CATEGORIES))],
            'status' => ['nullable', Rule::in(array_keys(Feedback::STATUSES))],
            'sort' => ['nullable', Rule::in(['top', 'new'])],
            'mine' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $user = $request->user();

        $query = Feedback::with('user:id,name,deleted_at')->visibleTo($user)
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->input('category')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->boolean('mine'), fn ($q) => $q->where('user_id', $user->id));

        $request->input('sort') === 'new'
            ? $query->latest()->latest('id')
            : $query->orderByDesc('upvotes_count')->latest()->latest('id');

        $page = $query->paginate($request->integer('per_page', 20));
        $upvoted = DB::table('feedback_votes')->where('user_id', $user->id)
            ->whereIn('feedback_id', $page->pluck('id'))->pluck('feedback_id')->flip();

        return response()->json([
            'feedback' => $page->getCollection()->map(fn (Feedback $f) => $f->toApiArray($user, $upvoted->has($f->id)))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'filters' => Feedback::apiFilters(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Feedback::CATEGORIES))],
            'reporter_role' => ['nullable', Rule::in(array_keys(Feedback::REPORTER_ROLES))],
            'title' => ['required', 'string', 'min:5', 'max:120'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'platform' => ['nullable', 'string', 'max:32'],
            'device_model' => ['nullable', 'string', 'max:120'],
            'client_uuid' => ['nullable', 'string', 'max:64'],
            'screenshots' => ['nullable', 'array', 'max:'.Feedback::MAX_ATTACHMENTS],
            'screenshots.*' => ['image', 'max:2048'],
        ]);
        $user = $request->user();

        // The app's offline outbox may resend the same submission: answer with the first copy.
        $uuid = ! empty($data['client_uuid']) ? $data['client_uuid'] : null;
        if ($uuid !== null && ($saved = $this->savedFeedback($user, $uuid))) {
            return $this->resentFeedback($saved, $user);
        }

        try {
            $feedback = Feedback::create([
                ...Arr::except($data, 'screenshots'),
                'user_id' => $user->id,
                'priority' => $user->package?->code === FounderSlots::PACKAGE_CODE ? 'high' : 'normal',
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // Two copies raced; the other one was saved first.
            $saved = $uuid !== null ? $this->savedFeedback($user, $uuid) : null;
            if (! $saved) {
                throw $e;
            }

            return $this->resentFeedback($saved, $user);
        }

        $paths = array_map(
            fn (UploadedFile $file) => $file->store("feedback/{$feedback->id}", $feedback->attachmentDisk()),
            $request->file('screenshots', [])
        );
        if ($paths) {
            $feedback->update(['attachments' => $paths]);
        }
        $feedback->load('user:id,name,deleted_at');

        $this->notifyAdmin($feedback);

        return response()->json([
            'message' => 'Terima kasih! Masukan kamu sudah masuk ke tim pengembang.',
            'feedback' => $feedback->toApiArray($user, false),
        ], 201);
    }

    /** Deleted items count too: the unique index still holds their client_uuid. */
    private function savedFeedback(User $user, string $clientUuid): ?Feedback
    {
        return Feedback::withTrashed()->with('user:id,name,deleted_at')
            ->where('user_id', $user->id)->where('client_uuid', $clientUuid)->first();
    }

    private function resentFeedback(Feedback $saved, User $user): JsonResponse
    {
        return response()->json([
            'message' => 'Masukan ini sudah diterima sebelumnya.',
            'feedback' => $saved->toApiArray($user),
        ]);
    }

    private function notifyAdmin(Feedback $feedback, ?FeedbackComment $comment = null): void
    {
        $to = AppSetting::getValue('admin_notification_email');
        if (! $to) {
            return;
        }

        try {
            Mail::to($to)->send(new FeedbackBugReportedMail($feedback, $comment));
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim email masukan #{$feedback->id} ke {$to}: {$e->getMessage()}");
        }
    }

    public function show(Request $request, int $feedback): JsonResponse
    {
        $user = $request->user();
        $item = $this->find($request, $feedback);
        $comments = $item->comments()->with('user:id,name,deleted_at')->where('is_hidden', false)
            ->oldest()->oldest('id')->get();

        return response()->json([
            'feedback' => $item->toApiArray($user),
            'comments' => $comments->map->toApiArray($user)->values(),
        ]);
    }

    public function upvote(Request $request, int $feedback): JsonResponse
    {
        $item = $this->find($request, $feedback, visibleOnly: true);
        $request->isMethod('delete') ? $item->removeUpvote($request->user()) : $item->upvote($request->user());

        return response()->json([
            'upvotes_count' => $item->upvotes_count,
            'has_upvoted' => $item->hasUpvoteFrom($request->user()),
        ]);
    }

    public function comment(Request $request, int $feedback): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'client_uuid' => ['nullable', 'string', 'max:64'],
        ]);
        $user = $request->user();
        $uuid = $data['client_uuid'] ?? null;
        $item = $this->find($request, $feedback, visibleOnly: true);

        // A resend after a lost answer: reply with the saved comment, count and email nothing again.
        if ($uuid !== null && ($saved = $this->savedComment($user, $uuid))) {
            return $this->resentComment($item, $saved, $user);
        }

        try {
            $comment = $item->addComment($user, trim($data['body']), clientUuid: $uuid);
        } catch (UniqueConstraintViolationException $e) {
            // Two copies raced; the other one was saved first.
            $saved = $uuid !== null ? $this->savedComment($user, $uuid) : null;
            if (! $saved) {
                throw $e;
            }

            return $this->resentComment($item, $saved, $user);
        }

        $comment->load('user:id,name,deleted_at');
        if ($item->user_id === $user->id) {
            $this->notifyAdmin($item, $comment);
        }

        return response()->json([
            'comment' => $comment->toApiArray($user),
            'comments_count' => $item->comments_count,
        ], 201);
    }

    /** Deleted comments count too: the unique index still holds their client_uuid. */
    private function savedComment(User $user, string $clientUuid): ?FeedbackComment
    {
        return FeedbackComment::withTrashed()->with('user:id,name,deleted_at')
            ->where('user_id', $user->id)->where('client_uuid', $clientUuid)->first();
    }

    private function resentComment(Feedback $item, FeedbackComment $saved, User $user): JsonResponse
    {
        abort_if($saved->feedback_id !== $item->id, 422, 'client_uuid sudah dipakai untuk komentar lain.');

        return response()->json([
            'comment' => $saved->toApiArray($user),
            'comments_count' => (int) Feedback::withTrashed()->whereKey($item->id)->value('comments_count'),
        ]);
    }

    /** "Laporkan" on a feedback item. Reporting the same item twice just updates the reason. */
    public function report(Request $request, int $feedback): JsonResponse
    {
        $item = $this->find($request, $feedback, visibleOnly: true);

        return $this->storeReport($request, $item);
    }

    /** "Laporkan" on a comment of a feedback item the user can see. */
    public function reportComment(Request $request, int $feedback, int $comment): JsonResponse
    {
        $item = $this->find($request, $feedback, visibleOnly: true);
        $target = $item->comments()->where('is_hidden', false)->findOrFail($comment);

        return $this->storeReport($request, $target);
    }

    private function storeReport(Request $request, Feedback|FeedbackComment $target): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(ContentReport::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $target->reports()->updateOrCreate(
            ['user_id' => $request->user()->id],
            [...$data, 'resolved_at' => null],
        );

        return response()->json([
            'message' => 'Terima kasih, laporan kamu akan ditinjau Admin.',
        ], 201);
    }

    /**
     * Hidden items stay readable by their author, but nobody can vote or comment on them.
     * Bug reports are readable and commentable only by their author.
     */
    private function find(Request $request, int $id, bool $visibleOnly = false): Feedback
    {
        $query = Feedback::with('user:id,name,deleted_at');

        return ($visibleOnly ? $query->interactableBy($request->user()) : $query->visibleTo($request->user()))->findOrFail($id);
    }
}
