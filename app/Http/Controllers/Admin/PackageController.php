<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Feature;
use App\Models\Package;
use App\Services\Referral\ProRewards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PackageController extends Controller
{
    /** Codes the mobile app depends on: never renamed or deleted. */
    public const CORE_CODES = ['free', 'pro_pass_2d', 'quick_calc_unlock', 'ruangin_pro_monthly', 'ruangin_pro_yearly', 'ruangin_pro_lifetime', Package::SAHABAT_SKET_CODE, ProRewards::PACKAGE_CODE];

    private function breadcrumbs(array $extra = []): array
    {
        return $this->crumbs(['Monetization' => route('admin.packages.index'), 'Packages' => route('admin.packages.index')] + $extra);
    }

    public function index(): Response
    {
        return Inertia::render('Admin/Package/Index', ['breadcrumbs' => $this->breadcrumbs(), 'coreCodes' => self::CORE_CODES]);
    }

    public function table(Request $request): JsonResponse
    {
        return $this->datatable(Package::withCount('users')->orderBy('sort_order'), $request, fn (Package $p) => [
            ...$p->toArray(),
            'formatted_price' => $p->formattedPrice(),
            'duration_summary' => $p->durationSummary(),
        ]);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function edit(Package $package): Response
    {
        return $this->form($package->load('entitledFeatures:id'));
    }

    private function form(?Package $package = null): Response
    {
        return Inertia::render('Admin/Package/Form', [
            'breadcrumbs' => $this->breadcrumbs([$package ? 'Edit' : 'Tambah' => $package ? route('admin.packages.edit', $package) : route('admin.packages.create')]),
            'package' => $package,
            'codeLocked' => $package && in_array($package->code, self::CORE_CODES, true),
            'productTypes' => collect(Package::productTypeOptions())->map(fn ($label, $value) => compact('label', 'value'))->values(),
            'features' => Feature::orderBy('sort_order')->get(['id', 'name', 'feature_code', 'category']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $features] = $this->validated($request);

        $package = DB::transaction(function () use ($data, $features) {
            $package = Package::create($data);
            $package->entitledFeatures()->sync($features);

            return $package;
        });
        log_activity("Tambah paket {$package->name}", $package, action: 'package.created');

        return $this->done('admin.packages.index', 'Paket berhasil ditambahkan.');
    }

    public function update(Request $request, Package $package): RedirectResponse
    {
        [$data, $features] = $this->validated($request, $package);

        if (in_array($package->code, self::CORE_CODES, true)) {
            unset($data['code']);
        }

        DB::transaction(function () use ($package, $data, $features) {
            $package->update($data);
            $package->entitledFeatures()->sync($features);
        });
        log_activity("Edit paket {$package->name}", $package, action: 'package.updated');

        return $this->done('admin.packages.index', 'Paket berhasil diperbarui.');
    }

    public function destroy(Package $package): RedirectResponse
    {
        if (in_array($package->code, self::CORE_CODES, true)) {
            return $this->failed('Paket inti tidak dapat dihapus.');
        }
        if ($package->users()->exists()) {
            return $this->failed('Paket masih dipakai user. Pindahkan user ke paket lain terlebih dahulu.');
        }
        if ($package->hasHistory()) {
            return $this->failed('Paket sudah punya riwayat transaksi / perubahan paket, jadi tidak bisa dihapus. Nonaktifkan saja paketnya.');
        }

        $package->delete();
        log_activity("Hapus paket {$package->name}", null, action: 'package.deleted');

        return $this->done('admin.packages.index', 'Paket berhasil dihapus.');
    }

    /** Header button: runs the hourly expiry job now and shows its output. */
    public function runExpire(): RedirectResponse
    {
        Artisan::call('packages:expire-overdue');

        return back()->with('alertState', 'success')->with('alertMessage', trim(Artisan::output()) ?: 'Cron expire paket selesai dijalankan.');
    }

    private function validated(Request $request, ?Package $package = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:100', 'alpha_dash', Rule::unique('packages')->ignore($package?->id)],
            'product_type' => ['required', Rule::in(array_keys(Package::productTypeOptions()))],
            'store_product_id' => ['nullable', 'string', 'max:100'],
            'price_idr' => ['required', 'integer', 'min:0'],
            'price_label' => ['nullable', 'string', 'max:100'],
            'duration_days' => ['nullable', 'integer', 'min:1'],
            'sort_order' => ['required', 'integer'],
            'is_pro' => ['boolean'],
            'is_active' => ['boolean'],
            'max_projects' => ['nullable', 'integer', 'min:0'],
            'max_rooms_per_project' => ['nullable', 'integer', 'min:0'],
            'max_floors_per_project' => ['nullable', 'integer', 'min:0'],
            'max_wa_shares_per_day' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:2000'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'max:255'],
            'entitled_features' => ['array'],
            'entitled_features.*' => [Rule::exists('features', 'id')],
        ]);

        $features = $data['entitled_features'] ?? [];
        unset($data['entitled_features']);

        // Pro unlocks everything; the quota fields are locked in the form and left as stored.
        if ($data['is_pro'] ?? false) {
            unset($data['max_projects'], $data['max_rooms_per_project'], $data['max_floors_per_project'], $data['max_wa_shares_per_day']);
        }

        return [$data, $features];
    }
}
