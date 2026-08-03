<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_payments', function (Blueprint $table) {
            $table->id();

            // Financial history: RESTRICT. A cascade here would also null the
            // service stamps below, making already-paid services eligible again —
            // a retroactive double payment triggered by deleting an employee.
            $table->foreignId('employee_id')->constrained('users')->restrictOnDelete();

            $table->date('date_from');
            $table->date('date_to');

            $table->decimal('total_invoiced', 10, 2);
            // Snapshot of the rate actually applied, not a live reference: the
            // per-service commission_rate may change later and this row must keep
            // showing what was really paid.
            $table->decimal('percentage', 5, 2);
            $table->decimal('commission_amount', 10, 2);
            // Total deducted this run. The per-loan breakdown lives in the bridge
            // table below; this column must always equal the sum of those rows.
            $table->decimal('loan_deduction', 10, 2)->default(0);
            $table->decimal('net_paid', 10, 2);

            $table->timestamp('paid_at')->nullable();
            $table->string('notes', 500)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // One settlement per employee and period: the last line of defence
            // against a double-click creating two payments for the same quincena.
            $table->unique(['employee_id', 'date_from', 'date_to']);
        });

        // One payment can pay down several loans (oldest first), so the
        // allocation is a relation, not a column on the payment.
        Schema::create('employee_payment_loan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_payment_id')->constrained()->cascadeOnDelete();
            // A loan that has ever been paid down cannot be deleted — that would
            // erase the deduction history and resurrect the debt.
            $table->foreignId('employee_loan_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamps();

            // A single payment must not allocate to the same loan twice. Named
            // explicitly: the generated name exceeds the 64-character identifier
            // limit in MySQL/MariaDB.
            $table->unique(['employee_payment_id', 'employee_loan_id'], 'epl_payment_loan_unique');
            $table->index(['employee_loan_id']);
        });

        Schema::table('attention_services', function (Blueprint $table) {
            // The stamp that marks a service as settled. RESTRICT, not
            // nullOnDelete: clearing stamps by deleting a payment row would make
            // paid services eligible again.
            $table->foreignId('employee_payment_id')->nullable()->after('employee_id')
                ->constrained('employee_payments')->restrictOnDelete();

            // NOT unique. A unique index on a nullable column permits many NULLs
            // but only ONE row per non-NULL value, which would cap a settlement at
            // a single service and break every multi-service quincena. Double-pay
            // protection is the guarded UPDATE plus the eligible-set exclusion,
            // inside a transaction.
            $table->index(['employee_payment_id']);
        });
    }

    public function down(): void
    {
        Schema::table('attention_services', function (Blueprint $table) {
            $table->dropForeign(['employee_payment_id']);
            $table->dropIndex(['employee_payment_id']);
            $table->dropColumn('employee_payment_id');
        });

        Schema::dropIfExists('employee_payment_loan');
        Schema::dropIfExists('employee_payments');
    }
};
