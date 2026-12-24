<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContentItem;
use App\Services\Push\AnnouncementPush;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/** "Pengumuman": content items of type announcement, with the pop up and phone notification options. */
class AnnouncementController extends CrudController
{
    public const STATUSES = ['published' => 'Tayang', 'draft' => 'Draf', 'archived' => 'Selesai'];

    protected string $model = ContentItem::class;

    protected string $prefix = 'announcements';

    protected string $page = 'Announcement';

    protected string $section = 'App Management';

    protected string $title = 'Pengumuman';

    protected string $noun = 'Pengumuman';

    public function __construct(private readonly AnnouncementPush $push) {}

    protected function tableQuery(): Builder
    {
        return ContentItem::query()->where('content_type', 'announcement')->latest('id');
    }

    protected function record(): Model
    {
        return $this->tableQuery()->findOrFail(request()->route('announcement'));
    }

    protected function formProps(): array
    {
        return [
            'statuses' => self::options(self::STATUSES),
            'langs' => self::options(ContentItem::langOptions()),
            'pushReady' => $this->push->isConfigured(),
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:5000'],
            'lang' => ['nullable', Rule::in(array_keys(ContentItem::langOptions()))],
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'popup' => ['required', 'boolean'],
            'push' => ['required', 'boolean'],
            'publish_at' => ['nullable', 'date'],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $item = new ContentItem(['content_type' => 'announcement', 'sort_order' => 0]);

        return $this->save($item, $request, 'Tambah', 'created');
    }

    public function update(Request $request): RedirectResponse
    {
        return $this->save($this->record(), $request, 'Edit', 'updated');
    }

    /** Sends the text in the form, saved or not, to phones with the Dev app only. */
    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:5000'], 'popup' => ['required', 'boolean']]);
        try {
            $this->push->sendTest($data['title'], $data['body'], (bool) $data['popup']);
        } catch (Throwable $e) {
            report($e);

            return $this->failed('Tes gagal dikirim. '.$this->push->explain($e));
        }

        return back()->with('alertState', 'success')->with('alertMessage', 'Tes dikirim ke HP yang memakai SketYuk! Dev.');
    }

    private function save(ContentItem $item, Request $request, string $verb, string $action): RedirectResponse
    {
        $data = $request->validate($this->rules($item));
        // The newest announcement is the one that pops up, so a live one always has a time.
        if ($data['status'] === 'published' && empty($data['publish_at'])) {
            $data['publish_at'] = $item->publish_at ?? now();
        }
        $item->fill($data)->forceFill(['push_error' => null])->save();
        log_activity("{$verb} {$this->noun} {$item->title}", $item, action: "{$this->prefix}.{$action}");

        if ($this->push->sendIfDue($item)) {
            log_activity("Kirim notifikasi {$item->title}", $item, action: "{$this->prefix}.pushed");

            return $this->done('admin.announcements.index', 'Pengumuman tayang dan notifikasi HP sudah dikirim.');
        }
        if ($item->push_error) {
            return redirect()->route('admin.announcements.index')->with('alertState', 'error')
                ->with('alertMessage', 'Pengumuman tersimpan, tapi notifikasi HP gagal dikirim. '.$item->push_error);
        }

        return $this->done('admin.announcements.index', 'Pengumuman berhasil disimpan.');
    }
}
