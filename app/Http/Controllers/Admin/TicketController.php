<?php

namespace App\Http\Controllers\Admin;

use App\Models\Feedback;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Response;

/** "Tiket": the private tickets, listed apart from "Masukan & Bug". Opening one uses admin.feedback.show. */
class TicketController extends FeedbackController
{
    public const TITLE = 'Tiket';

    protected string $prefix = 'tickets';

    protected string $title = self::TITLE;

    protected string $noun = 'Tiket';

    protected function items(): Builder
    {
        return Feedback::tickets();
    }

    public function index(): Response
    {
        return parent::index()->with('tickets', true);
    }
}
