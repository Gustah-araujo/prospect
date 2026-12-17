<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_scheduled_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('opportunity_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('whatsapp_conversation_id')->nullable()->constrained()->nullOnDelete();
            // follow_up (same contact) | new_contact (another contact).
            $table->string('kind')->default('follow_up');
            // The instruction the agent turn follows when the schedule fires.
            $table->text('prompt');
            $table->timestamp('run_at');
            // scheduled | sent | cancelled | failed
            $table->string('status')->default('scheduled');
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'run_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_scheduled_messages');
    }
};
