<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * R1a follow-up: the audit migration originally declared
     * cancelled_by_user_id with nullOnDelete, which silently destroys the
     * cancellation audit trail when a user is deleted. For databases where that
     * migration already ran, drop the FK and re-add it with restrictOnDelete so
     * user deletion fails instead of wiping the trail.
     */
    public function up(): void
    {
        Schema::table('attentions', function (Blueprint $table) {
            $table->dropForeign(['cancelled_by_user_id']);
            $table->foreign('cancelled_by_user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    /**
     * Reverse to the previous behavior. This migration only touches the FK
     * (no enum or audit-column work), so the R1b fail-fast ordering concern
     * of the audit migration does not apply here.
     */
    public function down(): void
    {
        Schema::table('attentions', function (Blueprint $table) {
            $table->dropForeign(['cancelled_by_user_id']);
            $table->foreign('cancelled_by_user_id')->references('id')->on('users')->nullOnDelete();
        });
    }
};
