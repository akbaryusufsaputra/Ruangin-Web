<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LogActivityController extends Controller
{
    private function breadcrumbs(): array
    {
        return $this->crumbs(['System' => route('admin.log-activity.index'), 'Log Activity' => route('admin.log-activity.index')]);
    }

    public function index(): Response
    {
        return Inertia::render('Admin/LogActivity/Index', ['breadcrumbs' => $this->breadcrumbs()]);
    }

    public function table(Request $request): JsonResponse
    {
        return $this->datatable(ActivityLog::with('user:id,name,email')->latest('created_at'), $request);
    }

    public function detail(ActivityLog $activityLog): Response
    {
        return Inertia::render('Admin/LogActivity/Detail', [
            'breadcrumbs' => [...$this->breadcrumbs(), ['text' => 'Detail', 'route' => route('admin.log-activity.detail', $activityLog)]],
            'log' => $activityLog->load('user:id,name,email'),
        ]);
    }
}
