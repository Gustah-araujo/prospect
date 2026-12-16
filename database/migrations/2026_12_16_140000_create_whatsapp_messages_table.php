<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('whatsapp_conversation_id')->constrained()->cascadeOnDelete();
            // Dedup key from Evolution: webhook retries must not duplicate a message.
            $table->string('message_key')->unique();
            $table->boolean('from_me')->default(false);
            $table->text('body');
            $table->string('media_type')->nullable();
            // Delivery status of outbound messages (sent/delivered/read).
            $table->string('status')->nullable();
            $table->timestamp('message_timestamp');
            $table->timestamps();
            $table->index(['whatsapp_conversation_id', 'message_timestamp']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
