<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * client_uuid: the app resends a comment until it gets an answer (signal lost after the
 *              server saved it), so the same (user, client_uuid) must create one comment.
 *              Older apps send none; NULLs never collide in the unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback_comments', function (Blueprint $table) {
            $table->string('client_uuid', 64)->nullable()->after('user_id');
            $table->unique(['user_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        // MySQL lets the user_id foreign key lean on the unique index and drops the key's own
        // index; give it one back before the unique index goes, unless one is already there.
        $unique = 'feedback_comments_user_id_client_uuid_unique';
        $keyHasIndex = collect(Schema::getIndexes('feedback_comments'))
            ->contains(fn (array $i) => $i['name'] !== $unique && ($i['columns'][0] ?? null) === 'user_id');

        Schema::table('feedback_comments', function (Blueprint $table) use ($keyHasIndex) {
            if (! $keyHasIndex) {
                $table->index('user_id');
            }
            $table->dropUnique(['user_id', 'client_uuid']);
            $table->dropColumn('client_uuid');
        });
    }
};
