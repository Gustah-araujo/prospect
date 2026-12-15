<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_enrichment_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // users.id is auto-increment; opportunities/contacts are UUIDs.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('opportunity_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['opportunity_id', 'status']);
            $table->string('status')->default('running')->index();
            $table->unsignedTinyInteger('attempts')->default(1);
            $table->json('findings')->nullable();
            $table->string('conversation_id')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_enrichment_runs');
    }
};
