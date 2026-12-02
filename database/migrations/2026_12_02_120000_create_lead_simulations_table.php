<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Move the single v1 simulation pointer from AgentConfig to independent
     * simulation rows, preserving existing transcripts and signal ownership.
     */
    public function up(): void
    {
        Schema::create('lead_simulations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('persona')->nullable();
            $table->string('conversation_id')->nullable();
            $table->timestamp('pending_since')->nullable();
            $table->timestamps();
        });

        Schema::table('lead_simulation_signals', function (Blueprint $table) {
            $table->foreignUuid('simulation_id')
                ->nullable()
                ->after('user_id')
                ->constrained('lead_simulations')
                ->cascadeOnDelete();
        });

        if (Schema::hasColumn('agent_configs', 'simulation_conversation_id')) {
            $configs = DB::table('agent_configs')
                ->whereNotNull('simulation_conversation_id')
                ->orderBy('id')
                ->get();

            foreach ($configs as $config) {
                $simulationId = (string) Str::uuid();
                $timestamp = now();

                DB::table('lead_simulations')->insert([
                    'id' => $simulationId,
                    'user_id' => $config->user_id,
                    'persona' => null,
                    'conversation_id' => $config->simulation_conversation_id,
                    'pending_since' => $config->simulation_pending_since ?? null,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                DB::table('lead_simulation_signals')
                    ->where('user_id', $config->user_id)
                    ->update(['simulation_id' => $simulationId]);
            }
        }

        $legacyColumns = array_values(array_filter([
            Schema::hasColumn('agent_configs', 'simulation_conversation_id')
                ? 'simulation_conversation_id'
                : null,
            Schema::hasColumn('agent_configs', 'simulation_pending_since')
                ? 'simulation_pending_since'
                : null,
        ]));

        if ($legacyColumns !== []) {
            Schema::table('agent_configs', function (Blueprint $table) use ($legacyColumns) {
                $table->dropColumn($legacyColumns);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('agent_configs', 'simulation_conversation_id')) {
            Schema::table('agent_configs', function (Blueprint $table) {
                $table->string('simulation_conversation_id')->nullable();
            });
        }

        if (! Schema::hasColumn('agent_configs', 'simulation_pending_since')) {
            Schema::table('agent_configs', function (Blueprint $table) {
                $table->timestamp('simulation_pending_since')->nullable();
            });
        }

        foreach (DB::table('lead_simulations')->orderBy('created_at')->get() as $simulation) {
            DB::table('agent_configs')->where('user_id', $simulation->user_id)->update([
                'simulation_conversation_id' => $simulation->conversation_id,
                'simulation_pending_since' => $simulation->pending_since,
            ]);
        }

        if (Schema::hasColumn('lead_simulation_signals', 'simulation_id')) {
            Schema::table('lead_simulation_signals', function (Blueprint $table) {
                $table->dropConstrainedForeignId('simulation_id');
            });
        }

        Schema::dropIfExists('lead_simulations');
    }
};
