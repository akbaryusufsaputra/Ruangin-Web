<?php

namespace App\Http\Controllers\Admin;

use App\Models\Package;
use App\Models\UpgradeRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Upgrade requests: list, record a manual request, approve (assigns the package) or reject. */
class UpgradeRequestController extends CrudController
{
    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

    protected string $model = UpgradeRequest::class;

    protected string $prefix = 'upgrade-requests';

    protected string $page = 'UpgradeRequest';

    protected string $section = 'Monetization';

    protected string $title = 'Upgrade Requests';

    protected string $noun = 'Request Upgrade';

    protected function tableQuery(): Builder
    {
        return UpgradeRequest::with([
            'user:id,name,email,phone',
            'currentPackage:id,name',
            'requestedPackage:id,name,price_idr',
            'processor:id,name',
        ])->orderByRaw("status = 'pending' desc")->latest();
    }

    protected function formProps(): array
    {
        return [
            'statuses' => self::options(self::STATUSES),
            'proPackages' => Package::where('is_active', true)->where('is_pro', true)->orderBy('sort_order')->get()
                ->map(fn (Package $p) => ['value' => $p->id, 'label' => "{$p->name} — {$p->formattedPrice()}"]),
            // shortcut: every user in one <select>; switch to a remote search select if the user count grows large.
            'users' => request()->routeIs('admin.upgrade-requests.create')
                ? User::orderBy('name')->get(['id', 'name', 'email'])->map(fn (User $u) => ['value' => $u->id, 'label' => "{$u->name} ({$u->email})"])
                : [],
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'user_id' => ['required', Rule::exists('users', 'id')],
            'requested_package_id' => ['required', Rule::exists('packages', 'id')->where('is_active', true)->where('is_pro', true)],
            'user_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** "Catat Request Manual": logs and emails the user and admin, like a request from the app. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(null));

        UpgradeRequest::submitForUser(User::findOrFail($data['user_id']), Package::findOrFail($data['requested_package_id']), $data['user_note'] ?? null);

        return $this->done('admin.upgrade-requests.index', 'Request upgrade berhasil dicatat.');
    }

    public function approve(Request $request, UpgradeRequest $upgradeRequest): RedirectResponse
    {
        if ($upgradeRequest->status !== 'pending') {
            return $this->failed('Request ini sudah diproses.');
        }

        $data = $request->validate([
            'amount_paid_idr' => ['required', 'integer', 'min:0'],
            'payment_method' => ['required', Rule::in(['manual_wa', 'transfer_bank', 'promo_admin'])],
            'custom_expires_at' => ['nullable', 'date'],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $upgradeRequest->approve(
            admin: $request->user(),
            amountPaidIdr: (int) $data['amount_paid_idr'],
            paymentMethod: $data['payment_method'],
            adminNote: $data['admin_note'] ?? null,
            customExpiresAt: filled($data['custom_expires_at'] ?? null) ? Carbon::parse($data['custom_expires_at']) : null,
        );

        return back()->with('alertState', 'success')->with('alertMessage', 'Request disetujui & paket user langsung aktif.');
    }

    public function reject(Request $request, UpgradeRequest $upgradeRequest): RedirectResponse
    {
        if ($upgradeRequest->status !== 'pending') {
            return $this->failed('Request ini sudah diproses.');
        }

        $data = $request->validate(['admin_note' => ['required', 'string', 'max:1000']]);
        $upgradeRequest->reject($request->user(), $data['admin_note']);

        return back()->with('alertState', 'success')->with('alertMessage', 'Request upgrade ditolak.');
    }
}
