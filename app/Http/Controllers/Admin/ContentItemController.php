<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContentItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class ContentItemController extends CrudController
{
    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'];

    protected string $model = ContentItem::class;

    protected string $prefix = 'content-items';

    protected string $page = 'ContentItem';

    protected string $section = 'App Management';

    protected string $title = 'Content';

    protected string $noun = 'Konten';

    protected function formProps(): array
    {
        return [
            'types' => self::options(ContentItem::typeOptions()),
            'statuses' => self::options(self::STATUSES),
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'content_type' => ['required', Rule::in(array_keys(ContentItem::typeOptions()))],
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'publish_at' => ['nullable', 'date'],
            'sort_order' => ['required', 'integer'],
        ];
    }
}
