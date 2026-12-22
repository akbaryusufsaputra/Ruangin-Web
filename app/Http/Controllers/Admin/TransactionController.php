<?php

namespace App\Http\Controllers\Admin;

use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Inertia\Inertia;
use Inertia\Response;

/** Read-only payment ledger: rows come from Google Play purchases and admin manual assignments. */
class TransactionController extends CrudController
{
    public const PAYMENT_METHODS = [
        'google_play' => 'Google Play',
        'manual_wa' => 'Konfirmasi WhatsApp Manual',
        'transfer_bank' => 'Transfer Bank / QRIS Manual',
        'promo_admin' => 'Complimentary / Tim Internal',
    ];

    protected string $model = Transaction::class;

    protected string $prefix = 'transactions';

    protected string $page = 'Transaction';

    protected string $section = 'Monetization';

    protected string $title = 'Transaksi';

    protected string $noun = 'Transaksi';

    protected function tableQuery(): Builder
    {
        return Transaction::with([
            'user:id,name,email,deleted_at',
            'package:id,name,code',
            'processor:id,name',
        ])->orderByRaw("status = 'pending' desc")->latest('requested_at')->latest('id');
    }

    public function index(): Response
    {
        return Inertia::render('Admin/Transaction/Index', [
            'breadcrumbs' => $this->breadcrumbs(),
            ...$this->formProps(),
            'summary' => [
                'approvedTotal' => (int) Transaction::revenue()->sum('amount_paid_idr'),
                'approvedCount' => Transaction::revenue()->count(),
                'pendingTotal' => (int) Transaction::where('status', 'pending')->sum('amount_idr'),
                'pendingCount' => Transaction::where('status', 'pending')->count(),
                'refundedTotal' => (int) Transaction::where('status', 'refunded')->sum('amount_paid_idr'),
                'refundedCount' => Transaction::where('status', 'refunded')->count(),
            ],
        ]);
    }

    protected function formProps(): array
    {
        return [
            'statuses' => self::options(Transaction::STATUSES),
            'sources' => self::options(Transaction::SOURCES),
            'paymentMethods' => self::options(self::PAYMENT_METHODS),
        ];
    }

    protected function rules(?Model $record): array
    {
        return [];
    }
}
