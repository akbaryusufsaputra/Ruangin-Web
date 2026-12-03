<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('package_expiry_reminded_at')
                ->nullable()
                ->after('package_expires_at');
        });

        Schema::create('upgrade_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('current_package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->foreignId('requested_package_id')->constrained('packages')->restrictOnDelete();
            $table->string('status', 30)->default('pending')->index(); // pending | approved | rejected
            $table->text('user_note')->nullable();
            $table->text('admin_note')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upgrade_requests');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('package_expiry_reminded_at');
        });
    }
};
