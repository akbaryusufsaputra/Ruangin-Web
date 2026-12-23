<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Before the support_ticket category existed the app fell back to bug_report with a
 * "[Tiket] " title prefix. Moves those rows to support_ticket and drops the prefix.
 * Both categories are private, so attachments stay on the local disk.
 */
return new class extends Migration
{
    private const PREFIX = '[Tiket] ';

    public function up(): void
    {
        DB::table('feedback')
            ->where('category', 'bug_report')
            ->where('title', 'like', '[Tiket]%')
            ->orderBy('id')
            ->get(['id', 'title'])
            ->each(function ($row) {
                $title = str_starts_with($row->title, self::PREFIX)
                    ? substr($row->title, strlen(self::PREFIX))
                    : ltrim(substr($row->title, strlen('[Tiket]')));

                DB::table('feedback')->where('id', $row->id)->update([
                    'category' => 'support_ticket',
                    'title' => $title !== '' ? $title : $row->title,
                ]);
            });
    }

    public function down(): void
    {
        DB::table('feedback')->where('category', 'support_ticket')->orderBy('id')->get(['id', 'title'])
            ->each(fn ($row) => DB::table('feedback')->where('id', $row->id)->update([
                'category' => 'bug_report',
                'title' => self::PREFIX.$row->title,
            ]));
    }
};
