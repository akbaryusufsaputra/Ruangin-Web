<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\ProReward;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\Transaction;
use App\Services\Referral\Referrals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** "Kode Undangan": codes for videos, their numbers, and the switch for the whole feature. */
class ReferralCodeController extends Controller
{
    public function index(Request $request): Response
    {
        $rewards = ProReward::where('source', ProReward::INVITE)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return Inertia::render('Admin/ReferralCode/Index', [
            'breadcrumbs' => $this->breadcrumbs(),
            'enabled' => Referrals::enabled(),
            'canSwitch' => $request->user()->isSuperAdmin(),
            'totals' => [
                'friends' => Referral::whereNotNull('inviter_id')->count(),
                'held' => (int) ($rewards['held'] ?? 0),
                'given' => (int) ($rewards['stored'] ?? 0) + (int) ($rewards['active'] ?? 0) + (int) ($rewards['used'] ?? 0),
                'refused' => (int) ($rewards['rejected'] ?? 0) + (int) ($rewards['revoked'] ?? 0),
            ],
        ]);
    }

    public function table(Request $request): JsonResponse
    {
        $paid = fn () => Transaction::revenue()
            ->join('referrals', 'referrals.friend_id', '=', 'transactions.user_id')
            ->whereColumn('referrals.referral_code_id', 'referral_codes.id');

        $query = ReferralCode::where('kind', 'video')->latest('id')
            ->withCount('referrals as signups')
            ->selectSub($paid()->selectRaw('count(distinct transactions.user_id)'), 'buyers')
            ->selectSub($paid()->selectRaw('coalesce(sum(transactions.amount_paid_idr), 0)'), 'revenue');

        return $this->datatable($query, $request, fn (ReferralCode $c) => [
            'id' => $c->id,
            'code' => $c->code,
            'name' => $c->name,
            'air_date' => $c->air_date?->toDateString(),
            'closes_on' => $c->closesAt()?->toDateString(),
            'max_uses' => $c->max_uses,
            'signups' => (int) $c->signups,
            'buyers' => (int) $c->buyers,
            'revenue' => (int) $c->revenue,
            'state' => $c->state(),
        ]);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function edit(int $referralCode): Response
    {
        return $this->form($this->video($referralCode));
    }

    public function store(Request $request): RedirectResponse
    {
        $code = ReferralCode::create($this->validated($request) + [
            'code' => ReferralCode::newCode(), 'kind' => 'video', 'created_by' => $request->user()->id,
        ]);
        $this->log('referral.code_created', "Membuat kode undangan {$code->code} untuk {$code->name}.", $code, ['new' => $this->facts($code)]);

        return $this->done('admin.referral-codes.index', "Kode {$code->code} siap dipakai untuk {$code->name}.");
    }

    public function update(Request $request, int $referralCode): RedirectResponse
    {
        $code = $this->video($referralCode);
        $old = $this->facts($code);
        $code->update($this->validated($request, $code));
        $this->log('referral.code_updated', "Mengubah kode undangan {$code->code}.", $code, ['old' => $old, 'new' => $this->facts($code)]);

        return $this->done('admin.referral-codes.index', "Kode {$code->code} diperbarui.");
    }

    public function toggle(int $referralCode): RedirectResponse
    {
        $code = $this->video($referralCode);
        $code->update(['disabled_at' => $code->disabled_at ? null : now()]);
        $word = $code->disabled_at ? 'dimatikan' : 'dinyalakan';
        $this->log('referral.code_toggled', "Kode undangan {$code->code} {$word}.", $code, ['disabled' => $code->disabled_at !== null]);

        return $this->done('admin.referral-codes.index', "Kode {$code->code} {$word}.");
    }

    public function switch(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $on = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        AppSetting::setValue(Referrals::SWITCH, $on ? '1' : '0');
        $word = $on ? 'dinyalakan' : 'dimatikan';
        ActivityLog::record('referral.switched', "Fitur kode undangan {$word}.", $request->user(), null, ['enabled' => $on]);

        return $this->done('admin.referral-codes.index', "Fitur kode undangan {$word}.");
    }

    private function form(?ReferralCode $code = null): Response
    {
        return Inertia::render('Admin/ReferralCode/Form', [
            'breadcrumbs' => $this->breadcrumbs([$code ? 'Edit' : 'Tambah' => url()->current()]),
            'record' => $code ? ['id' => $code->id, 'code' => $code->code, 'uses' => $code->uses, ...$this->facts($code)] : null,
            'openDays' => ReferralCode::OPEN_DAYS,
        ]);
    }

    private function validated(Request $request, ?ReferralCode $code = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'air_date' => ['required', 'date_format:Y-m-d'],
            'max_uses' => ['required', 'integer', 'min:'.max(1, $code?->uses ?? 0), 'max:100000'],
        ], ['max_uses.min' => $code?->uses ? "Sudah dipakai {$code->uses} orang, jadi batasnya tidak bisa lebih kecil." : 'Batas pemakai minimal 1.']);
    }

    /** Codes of users are not the admin's to edit. */
    private function video(int $id): ReferralCode
    {
        return ReferralCode::where('kind', 'video')->findOrFail($id);
    }

    private function facts(ReferralCode $code): array
    {
        return ['name' => $code->name, 'air_date' => $code->air_date?->toDateString(), 'max_uses' => $code->max_uses];
    }

    private function log(string $action, string $text, ReferralCode $code, array $properties): void
    {
        ActivityLog::record($action, $text, auth()->user(), $code, $properties);
    }

    private function breadcrumbs(array $extra = []): array
    {
        $index = route('admin.referral-codes.index');

        return $this->crumbs(['Monetization' => $index, 'Kode Undangan' => $index] + $extra);
    }
}
