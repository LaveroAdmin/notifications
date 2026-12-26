<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        if (!$schema->hasTable('notification_logs')) {
            return;
        }

        $schema->table('notification_logs', function (Blueprint $table) {
            try {
                $table->index(['channel_id', 'created_at'], 'notification_logs_channel_created_at_idx');
            } catch (\Throwable) {
                // Index already exists.
            }
        });
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        if (!$schema->hasTable('notification_logs')) {
            return;
        }

        $schema->table('notification_logs', function (Blueprint $table) {
            try {
                $table->dropIndex('notification_logs_channel_created_at_idx');
            } catch (\Throwable) {
            }
        });
    }
};
