<?php

namespace App\Http\Controllers\Admin;

use App\Models\UpgradeRequest;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Upgrade requests: list, approve (assigns the package) or reject. */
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
        return ['statuses' => self::options(self::STATUSES)];
    }

    /** Requests only come from the mobile app; admins approve or reject them here. */
    protected function rules(?Model $record): array
    {
        return [];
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
