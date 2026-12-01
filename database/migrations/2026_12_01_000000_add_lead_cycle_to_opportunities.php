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
        Schema::table('opportunities', function (Blueprint $table) {
            $table->string('lead_status')->nullable();
            $table->boolean('is_potential')->default(false);
            $table->index(['user_id', 'lead_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'lead_status']);
            $table->dropColumn(['lead_status', 'is_potential']);
        });
    }
};
