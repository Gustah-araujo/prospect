<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_enrichment_runs', function (Blueprint $table) {
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('reasoning_tokens')->default(0);
            $table->unsignedInteger('turn_count')->default(0);
            $table->decimal('cost_usd', 12, 8)->default(0);
            $table->timestamp('last_turn_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lead_enrichment_runs', function (Blueprint $table) {
            $table->dropColumn([
                'tokens_in',
                'tokens_out',
                'cache_read_tokens',
                'cache_write_tokens',
                'reasoning_tokens',
                'turn_count',
                'cost_usd',
                'last_turn_at',
            ]);
        });
    }
};
