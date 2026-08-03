<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_blocks', function (Blueprint $table) {
            $table->id();

            // Operational data, not financial history: unlike employee_payments
            // and employee_loans (RESTRICT), a block has no accounting value once
            // the employee is gone, so it cascades. The normal way to retire a
            // block is the soft deactivation below, not deletion.
            $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();

            $table->date('date_from');
            $table->date('date_to');

            // NULL start/end means the block covers the WHOLE day, every day in
            // the range. A time window on a multi-day block applies per day.
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();

            $table->string('reason', 255);
            $table->boolean('is_active')->default(true);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Conflict lookups always filter by employee and skip deactivated
            // rows, then narrow by date range.
            $table->index(['employee_id', 'is_active']);
            $table->index(['date_from', 'date_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_blocks');
    }
};
