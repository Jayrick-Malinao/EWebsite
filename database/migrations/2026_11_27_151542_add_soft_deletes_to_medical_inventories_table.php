<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('medical_inventories', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('medical_inventories')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('Cannot remove inventory soft deletes while archived inventory records exist.');
        }

        Schema::table('medical_inventories', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
