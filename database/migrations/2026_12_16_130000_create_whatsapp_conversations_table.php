<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // users.id is auto-increment; opportunities/whatsapp_numbers are UUIDs.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // One conversation per lead (backs Opportunity::whatsappConversation HasOne).
            $table->foreignUuid('opportunity_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('whatsapp_number_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('queued');
            // Real destination (phone override applied); the webhook resolves
            // the conversation by this key.
            $table->string('target_jid');
            // Transcript id of the agent SDK conversation.
            $table->string('conversation_id')->nullable();
            $table->text('summary')->nullable();
            $table->integer('turn_count')->default(0);
            // Turn lock: set while a turn is being processed.
            $table->timestamp('pending_since')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_conversations');
    }
};
