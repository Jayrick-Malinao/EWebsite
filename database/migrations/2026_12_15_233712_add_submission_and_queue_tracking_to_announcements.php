<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->uuid('submission_token')->nullable()->unique();
        });

        Schema::table('announcement_sms_deliveries', function (Blueprint $table) {
            $table->uuid('queue_token')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('announcement_sms_deliveries', function (Blueprint $table) {
            $table->dropColumn('queue_token');
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropUnique(['submission_token']);
            $table->dropColumn('submission_token');
        });
    }
};
