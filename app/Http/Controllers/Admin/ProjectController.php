<?php

namespace App\Http\Controllers\Admin;

use App\Models\Project;
use App\Models\User;
use App\Services\ProjectPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Projects are created by mobile sync: list, read-only detail, delete. */
class ProjectController extends CrudController
{
    protected string $model = Project::class;

    protected string $prefix = 'projects';

    protected string $page = 'Project';

    protected string $section = 'Master Data';

    protected string $title = 'Projects';

    protected string $noun = 'Proyek';

    protected function tableQuery(): Builder
    {
        return Project::with('user:id,name')->latest('synced_at');
    }

    protected function formProps(): array
    {
        return ['owners' => User::whereHas('projects')->orderBy('name')->get(['id', 'name'])
            ->map(fn ($u) => ['value' => $u->id, 'label' => $u->name])];
    }

    public function show(Project $project): Response
    {
        return Inertia::render('Admin/Project/Show', [
            'breadcrumbs' => $this->breadcrumbs(['Detail' => route('admin.projects.show', $project)]),
            'project' => $project->load('user:id,name,email')->makeHidden('payload_json'),
            // Floor plan drawn from the synced snapshot; null when the app sent no payload.
            'plan' => ProjectPlan::fromPayload($project->payload_json),
            'sceneUrl' => $project->scene_json !== null ? route('admin.projects.scene', $project) : null,
        ]);
    }

    /** The app-built 3D scene, fetched by the viewer only when the 3D tab opens. */
    public function scene(Project $project): HttpResponse
    {
        abort_if($project->scene_json === null, 404);

        return response($project->scene_json, 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    protected function rules(?Model $record): array
    {
        return [];
    }
}
