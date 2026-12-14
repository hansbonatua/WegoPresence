<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Snapshot the working-day length and the quota taken per bucket, so
     * the balance can be returned exactly when a request is cancelled.
     */
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->unsignedSmallInteger('working_days')->default(0)->after('end_date');
            $table->unsignedSmallInteger('carry_over_used')->default(0)->after('working_days');
            $table->unsignedSmallInteger('annual_used')->default(0)->after('carry_over_used');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropColumn(['working_days', 'carry_over_used', 'annual_used']);
        });
    }
};
