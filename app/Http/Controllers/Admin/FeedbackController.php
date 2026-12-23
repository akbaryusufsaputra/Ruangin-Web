<?php

namespace App\Http\Controllers\Admin;

use App\Mail\FeedbackRepliedMail;
use App\Models\Feedback;
use App\Models\FeedbackComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * In-app "Masukan & Lapor Bug": triage status, reply as Tim SketYuk!, hide spam.
 * Private tickets are listed by TicketController; the detail page and its actions here serve both.
 */
class FeedbackController extends CrudController
{
    protected string $model = Feedback::class;

    protected string $prefix = 'feedback';

    protected string $page = 'Feedback';

    protected string $section = 'App Management';

    protected string $title = 'Masukan & Bug';

    protected string $noun = 'Masukan';

    /** The items this menu lists and counts. */
    protected function items(): Builder
    {
        return Feedback::withoutTickets();
    }

    protected function tableQuery(): Builder
    {
        return $this->items()->with(['user:id,name,email,package_id,deleted_at', 'user.package:id,code', 'assignee:id,name'])
            ->select('feedback.*')->withOpenReportsCount()
            ->orderByRaw("status = 'new' desc")->latest()->latest('id');
    }

    /**
     * Adds ?reported=1: only items with unresolved user reports (on the item or a comment),
     * and ?founder=1: only items from Lifetime Founder owners.
     */
    public function table(Request $request): JsonResponse
    {
        $query = $this->tableQuery()
            ->when($request->boolean('reported'), fn ($q) => $q->hasOpenReports())
            ->when($request->boolean('founder'), fn ($q) => $q->whereHas('user', fn ($u) => $u->founders()));

        return $this->datatable($query, $request);
    }

    public function index(): Response
    {
        $counts = $this->items()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('Admin/Feedback/Index', [
            'breadcrumbs' => $this->breadcrumbs(),
            ...$this->formProps(),
            'categories' => self::options(Arr::except(Feedback::CATEGORIES, Feedback::TICKET_CATEGORY)),
            'reportedCount' => $this->items()->hasOpenReports()->count(),
            'founderCount' => $this->items()->whereHas('user', fn ($u) => $u->founders())->count(),
            'summary' => collect(Feedback::STATUSES)->map(fn ($label, $code) => [
                'code' => $code, 'label' => $label, 'total' => (int) ($counts[$code] ?? 0),
            ])->values(),
        ]);
    }

    public function show(Feedback $feedback): Response
    {
        $reports = fn ($q) => $q->with('user:id,name,email,deleted_at')->latest();
        $feedback->load([
            'user:id,name,email,deleted_at',
            'assignee:id,name',
            'reports' => $reports,
            'comments' => fn ($q) => $q->with(['user:id,name,email,deleted_at', 'reports' => $reports])->oldest()->oldest('id'),
        ]);

        return Inertia::render('Admin/Feedback/Show', [
            'breadcrumbs' => $this->crumbs([
                $this->section => $this->indexUrl($feedback),
                $feedback->isTicket() ? TicketController::TITLE : $this->title => $this->indexUrl($feedback),
                'Detail' => route('admin.feedback.show', $feedback),
            ]),
            'indexUrl' => $this->indexUrl($feedback),
            ...($feedback->isTicket() ? ['mainMenu' => prepare_main_menu('admin.tickets.index')] : []),
            'feedback' => $feedback->makeHidden('reports'),
            'attachments' => $feedback->attachmentUrls(),
            'reports' => $feedback->reports->map->toAdminArray(),
            'comments' => $feedback->comments->map(fn (FeedbackComment $c) => [
                'id' => $c->id,
                'body' => $c->body,
                'is_staff' => $c->is_staff,
                'is_hidden' => $c->is_hidden,
                'author' => $c->authorName(),
                'admin' => $c->is_staff ? $c->user?->name : null,
                'email' => $c->is_staff ? null : $c->user?->email,
                'created_at' => $c->created_at,
                'reports' => $c->reports->map->toAdminArray(),
            ]),
            ...$this->formProps(),
        ]);
    }

    public function destroy(): RedirectResponse
    {
        $feedback = $this->record();
        $response = parent::destroy();

        return $feedback->isTicket() ? $this->done('admin.tickets.index', 'Tiket berhasil dihapus.') : $response;
    }

    /** The menu an item belongs to. */
    private function indexUrl(Feedback $feedback): string
    {
        return route($feedback->isTicket() ? 'admin.tickets.index' : 'admin.feedback.index');
    }

    public function resolveReports(Feedback $feedback): RedirectResponse
    {
        $count = $feedback->resolveReports();
        log_activity("Tandai {$count} laporan pada masukan \"{$feedback->title}\" sudah ditinjau", $feedback, action: 'feedback.reports_resolved');

        return $this->done('admin.feedback.show', 'Laporan ditandai sudah ditinjau.', [$feedback]);
    }

    public function updateStatus(Request $request, Feedback $feedback): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Feedback::STATUSES))]]);
        if ($data['status'] !== $feedback->status) {
            $from = Feedback::STATUSES[$feedback->status] ?? $feedback->status;
            $feedback->update(['status' => $data['status'], 'status_changed_at' => now()]);
            log_activity("Ubah status masukan \"{$feedback->title}\": {$from} → ".Feedback::STATUSES[$data['status']], $feedback, action: 'feedback.status');
            if ($data['status'] === 'done') {
                $this->notifyReporter($feedback);
            }
        }

        return $this->done('admin.feedback.show', 'Status masukan diperbarui.', [$feedback]);
    }

    public function toggleHidden(Feedback $feedback): RedirectResponse
    {
        $feedback->update(['is_hidden' => ! $feedback->is_hidden]);
        $verb = $feedback->is_hidden ? 'Sembunyikan' : 'Tampilkan';
        log_activity("{$verb} masukan \"{$feedback->title}\"", $feedback, action: 'feedback.visibility');

        return $this->done('admin.feedback.show', $feedback->is_hidden ? 'Masukan disembunyikan dari aplikasi.' : 'Masukan kembali tampil di aplikasi.', [$feedback]);
    }

    public function storeComment(Request $request, Feedback $feedback): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $feedback->addComment($request->user(), trim($data['body']), staff: true);
        log_activity("Balas masukan \"{$feedback->title}\"", $feedback, action: 'feedback.reply');
        $this->notifyReporter($feedback, trim($data['body']));

        return $this->done('admin.feedback.show', 'Balasan terkirim sebagai '.FeedbackComment::STAFF_NAME.'.', [$feedback]);
    }

    /** PIC, priority and the internal note: admin panel only, never sent to the app. */
    public function triage(Request $request, Feedback $feedback): RedirectResponse
    {
        $data = $request->validate([
            'priority' => ['required', Rule::in(array_keys(Feedback::PRIORITIES))],
            'assigned_to' => ['nullable', Rule::exists('users', 'id')->where('user_type', 'admin')->whereNull('deleted_at')],
            'internal_note' => ['nullable', 'string', 'max:5000'],
        ]);
        $feedback->update($data);
        log_activity("Ubah PIC, prioritas & catatan internal masukan \"{$feedback->title}\"", $feedback, action: 'feedback.triage');

        return $this->done('admin.feedback.show', 'PIC, prioritas & catatan internal disimpan.', [$feedback]);
    }

    /** Email the author about a team reply ($reply) or that the item is done; a mail failure never fails the action. */
    private function notifyReporter(Feedback $feedback, ?string $reply = null): void
    {
        $user = $feedback->user;
        if (! $user || $user->trashed() || ! $user->is_active || $feedback->is_hidden) {
            return;
        }

        try {
            Mail::to($user->email)->send(new FeedbackRepliedMail($feedback, $reply));
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim email balasan masukan #{$feedback->id} ke {$user->email}: {$e->getMessage()}");
        }
    }

    public function toggleCommentHidden(Feedback $feedback, FeedbackComment $comment): RedirectResponse
    {
        abort_unless($comment->feedback_id === $feedback->id, 404);
        $feedback->setCommentHidden($comment, ! $comment->is_hidden);
        log_activity(($comment->is_hidden ? 'Sembunyikan' : 'Tampilkan')." komentar pada masukan \"{$feedback->title}\"", $feedback, action: 'feedback.comment-visibility');

        return $this->done('admin.feedback.show', $comment->is_hidden ? 'Komentar disembunyikan.' : 'Komentar kembali tampil.', [$feedback]);
    }

    protected function formProps(): array
    {
        return [
            'statuses' => self::options(Feedback::STATUSES),
            'categories' => self::options(Feedback::CATEGORIES),
            'reporterRoles' => self::options(Feedback::REPORTER_ROLES),
            'priorities' => self::options(Feedback::PRIORITIES),
            'admins' => User::where('user_type', 'admin')->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['label' => $u->name, 'value' => $u->id]),
        ];
    }

    protected function rules(?Model $record): array
    {
        return [];
    }
}
