<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** In-app "Masukan & Lapor Bug" board: list, submit, detail, upvote, comment. */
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
        ]);

        $feedback = Feedback::create([...$data, 'user_id' => $request->user()->id])->load('user:id,name,deleted_at');

        return response()->json([
            'message' => 'Terima kasih! Masukan kamu sudah masuk ke tim pengembang.',
            'feedback' => $feedback->toApiArray($request->user(), false),
        ], 201);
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
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $item = $this->find($request, $feedback, visibleOnly: true);
        $comment = $item->addComment($request->user(), trim($data['body']))->load('user:id,name,deleted_at');

        return response()->json([
            'comment' => $comment->toApiArray($request->user()),
            'comments_count' => $item->comments_count,
        ], 201);
    }

    /** Hidden items stay readable by their author, but nobody can vote or comment on them. */
    private function find(Request $request, int $id, bool $visibleOnly = false): Feedback
    {
        $query = Feedback::with('user:id,name,deleted_at');

        return ($visibleOnly ? $query->where('is_hidden', false) : $query->visibleTo($request->user()))->findOrFail($id);
    }
}
