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
        Schema::create('lead_simulation_skill_loads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('simulation_id')
                ->constrained('lead_simulations')
                ->cascadeOnDelete();
            $table->string('slug');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_simulation_skill_loads');
    }
};
