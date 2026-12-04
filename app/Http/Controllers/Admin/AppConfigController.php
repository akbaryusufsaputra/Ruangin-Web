<?php

namespace App\Http\Controllers\Admin;

use App\Models\AppConfig;
use App\Models\ConfigVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Remote app parameters with versioning: every value change is a new ConfigVersion. */
class AppConfigController extends CrudController
{
    public const TYPES = ['string' => 'String', 'integer' => 'Integer', 'boolean' => 'Boolean', 'json' => 'JSON'];

    protected string $model = AppConfig::class;

    protected string $prefix = 'app-configs';

    protected string $page = 'AppConfig';

    protected string $section = 'App Management';

    protected string $title = 'App Configs';

    protected string $noun = 'Config';

    protected function tableQuery(): Builder
    {
        return AppConfig::with(['versions' => fn ($q) => $q->orderByDesc('version')->select('id', 'app_config_id', 'version', 'value', 'change_note')])
            ->orderBy('config_key');
    }

    protected function formProps(): array
    {
        return ['types' => self::options(self::TYPES)];
    }

    protected function rules(?Model $record): array
    {
        return [
            'config_key' => [$record ? 'sometimes' : 'required', 'string', 'max:100', 'regex:/^[a-z0-9_.]+$/', Rule::unique('app_configs')->ignore($record?->getKey())],
            'data_type' => ['required', Rule::in(array_keys(self::TYPES))],
            'description' => ['nullable', 'string', 'max:255'],
            'current_value' => ['required', 'string'],
            'is_public' => ['boolean'],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(null));

        DB::transaction(function () use ($data) {
            $config = AppConfig::create([...$data, 'current_version' => 1]);
            $config->versions()->create([
                'version' => 1,
                'value' => $config->current_value,
                'change_note' => 'Versi awal',
                'published_by' => auth()->id(),
                'published_at' => now(),
            ]);
        });

        return $this->done('admin.app-configs.index', 'Config berhasil ditambahkan (v1).');
    }

    /** The key is fixed after creation; a changed value is published as a new version. */
    public function update(Request $request): RedirectResponse
    {
        /** @var AppConfig $config */
        $config = $this->record();
        $data = collect($request->validate($this->rules($config)))->except('config_key');

        DB::transaction(function () use ($config, $data) {
            $config->update($data->except('current_value')->all());

            if ($data['current_value'] !== $config->current_value) {
                $config->publishNewVersion($data['current_value'], 'Diubah via form edit', auth()->user());
            }
        });

        return $this->done('admin.app-configs.index', 'Config berhasil diperbarui.');
    }

    public function publish(Request $request, AppConfig $appConfig): RedirectResponse
    {
        $data = $request->validate([
            'value' => ['required', 'string'],
            'change_note' => ['nullable', 'string', 'max:255'],
        ]);

        $version = $appConfig->publishNewVersion($data['value'], $data['change_note'] ?? null, $request->user());

        return back()->with('alertState', 'success')->with('alertMessage', "{$appConfig->config_key} dipublikasikan sebagai v{$version->version}.");
    }

    public function rollback(Request $request, AppConfig $appConfig, ConfigVersion $version): RedirectResponse
    {
        abort_unless($version->app_config_id === $appConfig->id, 404);

        $new = $appConfig->publishNewVersion($version->value, "Rollback ke nilai v{$version->version}", $request->user());

        return back()->with('alertState', 'success')->with('alertMessage', "Rollback {$appConfig->config_key} → dipublikasikan sebagai v{$new->version}.");
    }
}
