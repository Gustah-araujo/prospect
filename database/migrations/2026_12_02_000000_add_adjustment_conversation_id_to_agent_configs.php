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
            // CONF-04: same semantics as onboarding_conversation_id, but
            // for the ADJUSTMENT chat — each surface keeps its own
            // transcript (adjusting never re-opens the onboarding one).
            $table
                ->string('adjustment_conversation_id')
                ->nullable()
                ->after('onboarding_conversation_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agent_configs', function (Blueprint $table) {
            $table->dropColumn('adjustment_conversation_id');
        });
    }
};
