<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ftth_cable_fiber_boxes', function (Blueprint $table) {
            $table->string('identification_input')->after('info')->nullable();
            $table->string('identification_output')->after('identification_input')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ftth_cable_fiber_boxes', function (Blueprint $table) {
            $table->dropColumn(['identification_input', 'identification_output']);
        });
    }
};
