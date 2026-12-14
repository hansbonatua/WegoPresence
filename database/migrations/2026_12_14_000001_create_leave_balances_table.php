<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Leave quota per user and year. `carry_over_days` is the balance
     * carried from the previous year, `annual_quota_days` the yearly
     * entitlement, and the two `*_remaining` columns hold the live
     * balance used by the FIFO deduction.
     */
    public function up(): void
    {
        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->smallInteger('year');
            $table->unsignedSmallInteger('carry_over_days')->default(0);
            $table->unsignedSmallInteger('annual_quota_days')->default(0);
            $table->unsignedSmallInteger('carry_over_remaining')->default(0);
            $table->unsignedSmallInteger('annual_remaining')->default(0);
            $table->timestamp('carry_over_expired_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_balances');
    }
};
