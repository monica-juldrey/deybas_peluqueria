<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the soft-cancellation audit trail to attentions:
     * the 'cancelled' enum value plus cancelled_reason / cancelled_by_user_id /
     * cancelled_at, and the (status, scheduled_date) index used by conflict,
     * eligibility and billing queries.
     */
    public function up(): void
    {
        Schema::table('attentions', function (Blueprint $table) {
            $table->enum('status', ['reserved', 'in_progress', 'closed', 'paid', 'cancelled'])->default('reserved')->change();
            $table->string('cancelled_reason', 1000)->nullable()->after('notes');
            $table->foreignId('cancelled_by_user_id')->nullable()->after('cancelled_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by_user_id');
            $table->index(['status', 'scheduled_date']);
        });
    }

    /**
     * Reverse the migration.
     * NOTE: reverting the enum to 4 values fails at the DB level if any row is
     * already 'cancelled' — documented in the design; cancellation is a
     * soft-delete, so a production rollback should keep the enum value.
     */
    public function down(): void
    {
        Schema::table('attentions', function (Blueprint $table) {
            $table->dropIndex(['status', 'scheduled_date']);
            $table->dropForeign(['cancelled_by_user_id']);
            $table->dropColumn(['cancelled_reason', 'cancelled_by_user_id', 'cancelled_at']);
            $table->enum('status', ['reserved', 'in_progress', 'closed', 'paid'])->default('reserved')->change();
        });
    }
};
