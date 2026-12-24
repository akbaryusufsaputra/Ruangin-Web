<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContentItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** FAQ, banners and release notes. Announcements have their own menu (AnnouncementController). */
class ContentItemController extends CrudController
{
    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'];

    protected string $model = ContentItem::class;

    protected string $prefix = 'content-items';

    protected string $page = 'ContentItem';

    protected string $section = 'App Management';

    protected string $title = 'Content';

    protected string $noun = 'Konten';

    protected function tableQuery(): Builder
    {
        return parent::tableQuery()->where('content_type', '!=', 'announcement');
    }

    private static function types(): array
    {
        return Arr::except(ContentItem::typeOptions(), 'announcement');
    }

    protected function formProps(): array
    {
        return [
            'types' => self::options(self::types()),
            'statuses' => self::options(self::STATUSES),
            'langs' => self::options(ContentItem::langOptions()),
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'content_type' => ['required', Rule::in(array_keys(self::types()))],
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'category' => ['nullable', 'string', 'max:100'],
            'lang' => ['nullable', Rule::in(array_keys(ContentItem::langOptions()))],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'publish_at' => ['nullable', 'date'],
            'sort_order' => ['required', 'integer'],
        ];
    }
}
