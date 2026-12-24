<?php

namespace App\Services\Contest;

use App\Models\AppSetting;
use App\Models\ContestEntry;
use App\Models\Feedback;
use App\Models\Package;
use App\Models\User;
use App\Services\FounderSlots;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Lomba Desain Rumah" for the testers. `contest_status` moves it:
 *
 *   preview  prizes and rules can be read, uploads closed
 *   running  testers join and upload, scores appear at once
 *   judging  uploads closed, the ranking is checked
 *   done     winner announced, prizes given
 *
 * Separate from it, `contest_visible` shows or hides the announcement and the page /event. While
 * hidden only a signed-in admin can open the page, so an upload can be tried before testers see it.
 */
class Contest
{
    public const STATUSES = ['preview', 'running', 'judging', 'done'];

    public const STARTS_ON = '2026-12-25';

    public const ENDS_ON = '2026-12-28';

    /** Free accounts that join get Pro until then, because the survey and RAB PDFs are Pro. */
    public const PASS_UNTIL = '2026-12-30 23:59:59';

    public const TIMEZONE = 'Asia/Jakarta';

    public const WINNER_PRIZE_IDR = 100_000;

    private const PASS_PACKAGE = 'pro_pass_2d';

    public static function status(): string
    {
        $status = AppSetting::getValue('contest_status', 'preview');

        return in_array($status, self::STATUSES, true) ? $status : 'preview';
    }

    public static function isVisible(): bool
    {
        return AppSetting::getValue('contest_visible', '0') === '1';
    }

    public static function setVisible(bool $visible): void
    {
        AppSetting::setValue('contest_visible', $visible ? '1' : '0');
    }

    public static function setStatus(string $status): void
    {
        AppSetting::setValue('contest_status', $status);
        if ($status === 'running' && ! AppSetting::getValue('contest_started_at')) {
            AppSetting::setValue('contest_started_at', now()->toIso8601String());
        }
        // Back to "not started" after a trial: bug reports count from the real start.
        if ($status === 'preview') {
            AppSetting::setValue('contest_started_at', null);
        }
    }

    public static function founderPriceIdr(): int
    {
        return (int) (Package::where('code', FounderSlots::PACKAGE_CODE)->value('price_idr') ?? 899_000);
    }

    /** @return Collection<int, ContestEntry> best first; the ones that do not count come last */
    public static function ranking(): Collection
    {
        $entries = ContestEntry::with('user.package')->whereHas('user')->get();
        $bugs = self::bugCounts($entries->pluck('user_id')->all());
        $entries->each(fn (ContestEntry $e) => $e->setAttribute('bugs', (int) ($bugs[$e->user_id] ?? 0)));

        return $entries->sort(fn (ContestEntry $a, ContestEntry $b) => [$b->counts(), $b->finalScore(), $b->bugs, $a->last_upload_at]
            <=> [$a->counts(), $a->finalScore(), $a->bugs, $b->last_upload_at])->values();
    }

    /** Bug reports sent since the start; they break ties. */
    private static function bugCounts(array $userIds): Collection
    {
        $since = AppSetting::getValue('contest_started_at');
        if (! $since) {
            return collect();
        }

        return Feedback::query()->whereIn('user_id', $userIds)->where('category', 'bug_report')
            ->where('is_hidden', false)->where('title', 'not like', '[Tiket]%')
            ->where('created_at', '>=', CarbonImmutable::parse($since)->utc())
            ->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
    }

    public static function join(User $user): ContestEntry
    {
        $entry = ContestEntry::firstOrCreate(['user_id' => $user->id]);
        self::openPro($user);

        return $entry;
    }

    /** Only Free and 2-day-pass accounts: any other package was paid for and must not be replaced. */
    private static function openPro(User $user): void
    {
        $until = CarbonImmutable::parse(self::PASS_UNTIL, self::TIMEZONE)->utc();
        $pass = Package::where('code', self::PASS_PACKAGE)->first();
        $current = $user->effectivePackage()?->code;
        $longEnough = $current === self::PASS_PACKAGE && $user->package_expires_at?->gte($until);
        if (! $pass || $until->isPast() || ! in_array($current, ['free', self::PASS_PACKAGE], true) || $longEnough) {
            return;
        }
        $user->assignPackageManually(
            newPackage: $pass, amountPaidIdr: 0, paymentMethod: 'promo_admin',
            notes: 'Pro selama Lomba Desain Rumah', customExpiresAt: $until, sendMail: false,
        );
        // Not a purchase that runs out: no "segera habis" email.
        $user->forceFill(['package_expiry_reminded_at' => now()])->saveQuietly();
    }

    /** Fixes the ranking, gives Sahabat Sket to every entry that counts, and announces the winner. */
    public static function finish(User $admin): Collection
    {
        $ranked = self::ranking()->filter->counts()->values();
        $sahabat = Package::where('code', Package::SAHABAT_SKET_CODE)->firstOrFail();

        DB::transaction(function () use ($ranked, $sahabat, $admin): void {
            foreach ($ranked as $i => $entry) {
                $entry->offsetUnset('bugs');
                $entry->update(['final_rank' => $i + 1, 'prize_status' => self::givePrize($entry->user, $sahabat, $admin)]);
            }
            self::setStatus('done');
        });

        return $ranked;
    }

    private static function givePrize(User $user, Package $sahabat, User $admin): string
    {
        $current = $user->effectivePackage();
        if ($current?->is_pro && $current->isLifetime()) {
            return 'already_lifetime';
        }
        // A running Play subscription keeps billing and would overwrite the gift: the person cancels it first.
        if ($current?->product_type === 'subscription') {
            return 'needs_manual';
        }
        $user->assignPackageManually(
            newPackage: $sahabat, admin: $admin, amountPaidIdr: 0, paymentMethod: 'promo_admin',
            notes: 'Hadiah peserta Lomba Desain Rumah',
        );

        return 'granted';
    }

    /** "Budi Santoso" → "Budi S." for the public ranking. */
    public static function shortName(?string $name): string
    {
        $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        // Accounts named after an email address must not show it.
        $first = mb_substr(explode('@', $words[0] ?? 'Peserta')[0], 0, 14);

        return count($words) > 1 ? $first.' '.mb_strtoupper(mb_substr(end($words), 0, 1)).'.' : $first;
    }

    /** Public facts for the page and for GET /api/v1/event. */
    public static function publicPayload(): array
    {
        $status = self::status();
        $ranking = in_array($status, ['running', 'judging', 'done'], true) ? self::ranking()->filter->counts()->values() : collect();

        return [
            'status' => $status,
            'starts_on' => self::STARTS_ON,
            'ends_on' => self::ENDS_ON,
            'winner_prize_idr' => self::WINNER_PRIZE_IDR,
            'founder_price_idr' => self::founderPriceIdr(),
            'participants' => $ranking->count(),
            'top' => $ranking->take(5)->map(fn (ContestEntry $e, int $i) => [
                'rank' => $i + 1, 'name' => self::shortName($e->user->name), 'score' => $e->finalScore(),
            ])->all(),
        ];
    }

    /**
     * The announcement as content items, first in GET /config. App 1.0.13 and older show it as
     * a normal announcement on Home; newer apps know category `event` and add the button.
     * The id changes with the status, so closing one announcement does not hide the next.
     */
    public static function notices(): array
    {
        if (! self::isVisible()) {
            return [];
        }
        $status = self::status();
        $url = route('event');
        $address = preg_replace('~^https?://~', '', $url);
        $prize = 'Rp'.number_format(self::WINNER_PRIZE_IDR, 0, ',', '.');
        $founder = 'Rp'.number_format(self::founderPriceIdr(), 0, ',', '.');
        $text = match ($status) {
            'preview' => [
                'id' => ['Lomba Desain Rumah mulai 25 Desember', "Juara 1 dapat {$prize}. Semua peserta dapat Pro selamanya, senilai {$founder}.\n\nLihat hadiah, cara ikut, dan cara menilainya di {$address}", 'Lihat lomba'],
                'en' => ['House Design Contest starts 25 December', "1st place wins {$prize}. Every participant gets lifetime Pro, worth {$founder}.\n\nSee the prizes and rules at {$address}", 'View contest'],
            ],
            'running' => [
                'id' => ['Lomba Desain Rumah sudah dimulai', "Juara 1 dapat {$prize}. Semua peserta dapat Pro selamanya, senilai {$founder}.\n\nKirim desainmu sampai Senin, 28 Desember di {$address}\nMasuk pakai akun SketYuk! kamu. Fitur Pro langsung terbuka selama lomba.", 'Ikut lomba'],
                'en' => ['The House Design Contest is on', "1st place wins {$prize}. Every participant gets lifetime Pro, worth {$founder}.\n\nSend your design by Monday, 28 December at {$address}\nSign in with your SketYuk! account. Pro is open during the contest.", 'Join contest'],
            ],
            'judging' => [
                'id' => ['Lomba ditutup, nilai sedang dicek', "Terima kasih sudah ikut. Pemenang diumumkan di sini dan di {$address}", 'Lihat peringkat'],
                'en' => ['Contest closed, scores being checked', "Thank you for joining. The winner will be announced here and at {$address}", 'View ranking'],
            ],
            'done' => [
                'id' => ['Pemenang Lomba Desain Rumah', "Lihat pemenang dan nilaimu di {$address}\n\nPro selamanya sudah masuk ke akun peserta. Buka ulang aplikasi kalau belum terlihat.", 'Lihat pemenang'],
                'en' => ['House Design Contest winner', "See the winner and your score at {$address}\n\nLifetime Pro is now on participants' accounts. Reopen the app if you do not see it.", 'View winner'],
            ],
        };

        return collect($text)->map(fn (array $t, string $lang) => [
            'id' => "event-lomba-{$status}-{$lang}",
            'type' => 'announcement',
            'title' => $t[0],
            'body' => $t[1],
            'publish_at' => null,
            'category' => 'event',
            'lang' => $lang,
            'action_label' => $t[2],
            'url' => $url,
        ])->values()->all();
    }
}
