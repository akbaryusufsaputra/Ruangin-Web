<?php

namespace App\Console\Commands;

use App\Models\ContentItem;
use App\Services\Push\AnnouncementPush;
use Illuminate\Console\Command;

class PushDueAnnouncementsCommand extends Command
{
    protected $signature = 'announcements:push';

    protected $description = 'Kirim notifikasi HP untuk pengumuman terjadwal yang waktunya sudah tiba';

    public function handle(AnnouncementPush $push): int
    {
        $sent = ContentItem::query()->live()
            ->where('content_type', 'announcement')
            ->where('push', true)->whereNull('push_sent_at')->whereNull('push_error')
            ->get()->filter(fn (ContentItem $item) => $push->sendIfDue($item))->count();
        $this->info("{$sent} pengumuman dikirim.");

        return self::SUCCESS;
    }
}
