<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messenger aux tables — the enterprise schema migration (000002) shipped
 * before the messenger module was ported; these two tables complete the
 * messaging model (blocking + per-user privacy).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 300)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');
        });

        Schema::create('user_privacy', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('message_from', 20)->default('everyone');
            $table->string('add_to_groups', 20)->default('everyone');
            $table->boolean('see_online')->default(true);
            $table->boolean('see_last_seen')->default(true);
            $table->boolean('see_profile')->default(true);
            $table->timestamp('created_at')->useCurrent();

            $table->unique('user_id');
        });

        // Expenses may be charged against a budget (the enterprise schema
        // migration shipped before this column existed).
        if (! Schema::hasColumn('expenses', 'budget_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->foreignId('budget_id')->nullable()->after('vendor_id')->constrained('budgets')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('expenses', 'budget_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->dropConstrainedForeignId('budget_id');
            });
        }
        Schema::dropIfExists('user_privacy');
        Schema::dropIfExists('blocked_users');
    }
};
