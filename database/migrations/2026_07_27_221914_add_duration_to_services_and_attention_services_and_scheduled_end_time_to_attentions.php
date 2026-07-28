<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->integer('duration_minutes')->default(60)->after('base_price');
        });

        Schema::table('attention_services', function (Blueprint $table) {
            $table->integer('duration_minutes')->nullable()->after('commission_amount');
        });

        Schema::table('attentions', function (Blueprint $table) {
            $table->time('scheduled_end_time')->nullable()->after('scheduled_time');
        });
    }

    public function down(): void
    {
        Schema::table('attentions', function (Blueprint $table) {
            $table->dropColumn('scheduled_end_time');
        });

        Schema::table('attention_services', function (Blueprint $table) {
            $table->dropColumn('duration_minutes');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('duration_minutes');
        });
    }
};
