<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunity_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('opportunity_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('contact_id')->constrained()->cascadeOnDelete();
            // primary (the original), gatekeeper, decision_maker, referral
            $table->string('role')->default('primary');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->unique(['opportunity_id', 'contact_id']);
            $table->index(['opportunity_id', 'is_primary']);
        });

        // Backfill: the opportunity's original contact becomes the primary.
        DB::table('opportunities')->orderBy('id')->each(function ($opportunity): void {
            DB::table('opportunity_contacts')->insert([
                'id' => (string) Str::uuid(),
                'opportunity_id' => $opportunity->id,
                'contact_id' => $opportunity->contact_id,
                'role' => 'primary',
                'is_primary' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_contacts');
    }
};
