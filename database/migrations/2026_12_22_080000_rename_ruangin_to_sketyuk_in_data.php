<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Moves rows from before the rebrand to the SketYuk! name: visible text and the built-in
 * @ruangin.local logins. The code and seeders look those rows up by the new values.
 */
return new class extends Migration
{
    private const DISPLAY_TEXT = [
        'content_items' => ['title', 'body'],
        'packages' => ['name', 'description', 'features'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::DISPLAY_TEXT as $table => $columns) {
                foreach ($columns as $column) {
                    $this->replace($table, $column, 'Ruangin', 'SketYuk!');
                }
            }

            // Package codes and Play product ids stay ruangin_*: users never see them, and Play ids cannot be renamed.
            $this->renameBuiltInLogins();

            DB::table('app_settings')
                ->where('key', 'admin_notification_email')
                ->where('value', 'admin@ruangin.local')
                ->update(['value' => 'admin@sketyuk.local']);
        });
    }

    public function down(): void
    {
        // The old name is not restored.
    }

    private function replace(string $table, string $column, string $from, string $to): void
    {
        foreach (DB::table($table)->whereNotNull($column)->pluck($column, 'id') as $id => $value) {
            if (str_contains($value, $from)) {
                DB::table($table)->where('id', $id)->update([
                    $column => str_replace($from, $to, $value),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function renameBuiltInLogins(): void
    {
        foreach (DB::table('users')->where('email', 'like', '%@ruangin.local')->get(['id', 'name', 'email']) as $user) {
            $email = str_replace('@ruangin.local', '@sketyuk.local', $user->email);
            if (DB::table('users')->where('email', $email)->exists()) {
                continue;
            }
            DB::table('users')->where('id', $user->id)->update([
                'email' => $email,
                'name' => str_replace('Ruangin', 'SketYuk!', $user->name),
                'updated_at' => now(),
            ]);
        }
    }
};
