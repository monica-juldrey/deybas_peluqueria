<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();

            // Financial history: RESTRICT, never cascade. Deleting an employee
            // must not silently erase money that was lent to them.
            $table->foreignId('employee_id')->constrained('users')->restrictOnDelete();

            $table->decimal('amount', 10, 2);
            $table->date('loan_date');
            $table->string('description', 255)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_loans');
    }
};
