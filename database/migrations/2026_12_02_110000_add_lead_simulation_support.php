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
        Schema::table('agent_configs', function (Blueprint $table) {
            $table
                ->string('simulation_conversation_id')
                ->nullable()
                ->after('adjustment_conversation_id');
            $table
                ->timestamp('simulation_pending_since')
                ->nullable()
                ->after('chat_pending_since');
        });

        Schema::create('lead_simulation_signals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('signal');
            $table->string('excerpt')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_simulation_signals');

        Schema::table('agent_configs', function (Blueprint $table) {
            $table->dropColumn(['simulation_conversation_id', 'simulation_pending_since']);
        });
    }
};
