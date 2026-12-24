<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** "Lomba Desain Rumah": one entry per tester, plus the panel menu for the roles that manage content. */
return new class extends Migration
{
    private const PERMISSIONS = ['module.contest.index', 'module.contest.edit'];

    private const ROLES = ['super-admin', 'admin', 'product-manager'];

    public function up(): void
    {
        Schema::create('contest_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('files')->nullable();   // slot => {path, name, size, sha, uploaded_at}
            $table->json('result')->nullable();  // ContestScorer::score()
            $table->decimal('auto_score', 5, 1)->default(0);
            $table->decimal('adjustment', 5, 1)->default(0);
            $table->string('judge_note', 500)->nullable();
            $table->boolean('is_valid')->default(false);
            $table->boolean('is_disqualified')->default(false);
            $table->timestamp('last_upload_at')->nullable();
            $table->unsignedInteger('final_rank')->nullable();
            $table->string('prize_status', 40)->nullable(); // granted | already_lifetime | needs_manual
            $table->timestamps();
        });
        $this->each(fn (array $perms) => array_values(array_unique([...$perms, ...self::PERMISSIONS])));
    }

    public function down(): void
    {
        Schema::dropIfExists('contest_entries');
        $this->each(fn (array $perms) => array_values(array_diff($perms, self::PERMISSIONS)));
    }

    private function each(callable $change): void
    {
        foreach (DB::table('roles')->whereIn('slug', self::ROLES)->get(['id', 'permissions']) as $role) {
            $perms = json_decode((string) $role->permissions, true) ?: [];
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($change($perms))]);
        }
    }
};
