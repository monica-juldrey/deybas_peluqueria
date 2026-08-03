<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nullable on purpose: NULL means "no explicit choice yet" and the
            // model falls back to a deterministic palette colour, so employees
            // are already distinguishable in the calendar before an admin picks
            // anything. Storing a default here instead would give every existing
            // employee the same colour — the opposite of the requirement.
            $table->string('color', 7)->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }
};
