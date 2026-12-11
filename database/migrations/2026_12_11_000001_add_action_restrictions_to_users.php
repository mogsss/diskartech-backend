<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'action_blocked_at')) $table->timestamp('action_blocked_at')->nullable()->index();
            if (!Schema::hasColumn('users', 'action_blocked_by')) $table->unsignedBigInteger('action_blocked_by')->nullable()->index();
            if (!Schema::hasColumn('users', 'action_block_reason')) $table->text('action_block_reason')->nullable();
        });

        if (!Schema::hasTable('admin_user_action_restrictions')) {
            Schema::create('admin_user_action_restrictions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('restriction_action', 16);
                $table->text('reason');
                $table->timestamp('created_at');
                $table->index(['user_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_user_action_restrictions');
        Schema::table('users', function (Blueprint $table) {
            $columns = array_values(array_filter(['action_blocked_at', 'action_blocked_by', 'action_block_reason'], fn ($column) => Schema::hasColumn('users', $column)));
            if ($columns) $table->dropColumn($columns);
        });
    }
};
