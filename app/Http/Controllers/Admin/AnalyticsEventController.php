<?php

namespace App\Http\Controllers\Admin;

use App\Models\AnalyticsEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Read-only telemetry list. */
class AnalyticsEventController extends CrudController
{
    public const EVENTS = ['first_open', 'app_open', 'project_created', 'calculation_completed', 'share_whatsapp_clicked', 'paywall_viewed', 'purchase_started', 'purchase_succeeded', 'app_error'];

    protected string $model = AnalyticsEvent::class;

    protected string $prefix = 'analytics-events';

    protected string $page = 'AnalyticsEvent';

    protected string $section = 'User & Device';

    protected string $title = 'Analytics Events';

    protected string $noun = 'Event';

    protected function tableQuery(): Builder
    {
        return AnalyticsEvent::with(['user:id,name', 'installation:id,install_uuid'])->latest('event_time');
    }

    protected function formProps(): array
    {
        return ['events' => self::EVENTS];
    }

    protected function rules(?Model $record): array
    {
        return [];
    }
}
