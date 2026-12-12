<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\AppVersionPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Minimum / latest app build ("wajib update"), served to the app in GET /api/v1/config. */
class AppVersionController extends Controller
{
    public function index(AppVersionPolicy $policy): Response
    {
        return Inertia::render('Admin/AppVersion/Index', [
            'breadcrumbs' => $this->crumbs(['App Management' => route('admin.app-version.index'), 'Versi Aplikasi' => route('admin.app-version.index')]),
            'settings' => [
                'app_min_build' => $policy->minBuild(),
                'app_latest_build' => $policy->latestBuild(),
                'app_update_message' => $policy->message(),
                'app_sync_block_enabled' => $policy->syncBlockEnabled(),
            ],
            'updateUrl' => $policy->updateUrl(),
            'defaultMessage' => AppVersionPolicy::DEFAULT_MESSAGE,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'app_min_build' => ['required', 'integer', 'min:0', 'max:2100000000'],
            'app_latest_build' => ['required', 'integer', 'min:0', 'max:2100000000', 'gte:app_min_build'],
            'app_update_message' => ['nullable', 'string', 'max:300'],
            'app_sync_block_enabled' => ['required', 'boolean'],
        ], [
            'app_latest_build.gte' => 'Build terbaru tidak boleh lebih kecil dari build minimum.',
        ]);

        AppSetting::setValue('app_min_build', (string) $data['app_min_build']);
        AppSetting::setValue('app_latest_build', (string) $data['app_latest_build']);
        AppSetting::setValue('app_update_message', trim((string) ($data['app_update_message'] ?? '')));
        AppSetting::setValue('app_sync_block_enabled', $data['app_sync_block_enabled'] ? '1' : '0');

        $block = $data['app_sync_block_enabled'] ? 'aktif' : 'nonaktif';
        log_activity(
            "Memperbarui versi aplikasi: build minimum {$data['app_min_build']}, build terbaru {$data['app_latest_build']}, tolak sinkron {$block}.",
            action: 'settings.app_version_updated',
        );

        return $this->done('admin.app-version.index', 'Pengaturan versi aplikasi berhasil disimpan.');
    }
}
