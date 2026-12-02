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
            // Queued chat turns (onboarding + adjustment): while set, a
            // turn is queued or running — ONE turn per user at a time,
            // so the window lives on the shared config row, not per
            // chat. Opened by the controllers right before the dispatch
            // and closed by the job's `finally` (success or failure).
            $table
                ->timestamp('chat_pending_since')
                ->nullable()
                ->after('config_completed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agent_configs', function (Blueprint $table) {
            $table->dropColumn('chat_pending_since');
        });
    }
};
