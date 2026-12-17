<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A lead can talk to more than one contact (the original, a gatekeeper, the
     * decision maker a referral pointed to): the conversation becomes per
     * contact, so the unique `opportunity_id` is dropped in favour of a
     * `(opportunity_id, contact_id)` pair.
     */
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            // MariaDB won't drop an index a foreign key depends on: drop the
            // FK first, then the unique, then re-add the FK over a plain index.
            $table->dropForeign(['opportunity_id']);
            $table->dropUnique('whatsapp_conversations_opportunity_id_unique');
            $table->foreignUuid('contact_id')->nullable();
            $table->index(['opportunity_id', 'contact_id']);
            $table->foreign('contact_id')->references('id')->on('contacts')->nullOnDelete();
        });

        // Backfill: each existing conversation belongs to the opportunity's
        // primary contact.
        DB::statement(
            'UPDATE whatsapp_conversations SET contact_id = '
            .'(SELECT o.contact_id FROM opportunities o WHERE o.id = whatsapp_conversations.opportunity_id)',
        );

        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            $table->foreign('opportunity_id')->references('id')->on('opportunities')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            $table->dropForeign(['opportunity_id']);
            $table->dropForeign(['contact_id']);
            $table->dropIndex(['opportunity_id', 'contact_id']);
            $table->dropColumn('contact_id');
            $table->unique('opportunity_id');
            $table->foreign('opportunity_id')->references('id')->on('opportunities')->cascadeOnDelete();
        });
    }
};
