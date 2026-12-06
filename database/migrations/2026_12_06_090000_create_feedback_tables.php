<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * "Masukan & Lapor Bug": a public board in the mobile app.
 *   feedback           one idea / bug report; status new → reviewing → in_progress → done
 *   feedback_votes     one upvote per user per item (upvotes_count is its counter cache)
 *   feedback_comments  user comments and admin replies (is_staff); comments_count counts visible ones
 * Admins may hide an item or a comment (spam, abuse) instead of deleting it.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['module.feedback.index', 'module.feedback.edit', 'module.feedback.delete'];

    public function up(): void
    {
        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 32)->index();
            $table->string('reporter_role', 32)->nullable();
            $table->string('title', 120);
            $table->text('description');
            $table->string('status', 20)->default('new');
            $table->boolean('is_hidden')->default(false);
            $table->unsignedInteger('upvotes_count')->default(0)->index();
            $table->unsignedInteger('comments_count')->default(0);
            $table->string('app_version', 32)->nullable();
            $table->string('platform', 32)->nullable();
            $table->string('device_model', 120)->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_hidden', 'status']);
        });

        Schema::create('feedback_votes', function (Blueprint $table) {
            $table->foreignId('feedback_id')->constrained('feedback')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->primary(['feedback_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('feedback_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_id')->constrained('feedback')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_staff')->default(false);
            $table->text('body');
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['feedback_id', 'created_at']);
        });

        // Same split as RoleAndAdminSeeder, for databases seeded before this module existed.
        $grants = [
            'super-admin' => self::PERMISSIONS,
            'admin' => self::PERMISSIONS,
            'product-manager' => ['module.feedback.index', 'module.feedback.edit'],
            'customer-support' => ['module.feedback.index', 'module.feedback.edit'],
            'marketing' => ['module.feedback.index'],
            'analyst-viewer' => ['module.feedback.index'],
        ];
        foreach (DB::table('roles')->whereIn('slug', array_keys($grants))->get(['id', 'slug', 'permissions']) as $role) {
            $permissions = json_decode($role->permissions ?? '[]', true) ?: [];
            DB::table('roles')->where('id', $role->id)
                ->update(['permissions' => json_encode(array_values(array_unique([...$permissions, ...$grants[$role->slug]])))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_comments');
        Schema::dropIfExists('feedback_votes');
        Schema::dropIfExists('feedback');

        foreach (DB::table('roles')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_diff(json_decode($role->permissions ?? '[]', true) ?: [], self::PERMISSIONS));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
