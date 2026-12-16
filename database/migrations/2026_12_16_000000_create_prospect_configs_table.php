<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospect_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // One reusable prospecting configuration per user: the city and
            // niches the prospecting agent searches, plus the scraper params.
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('city');
            $table->json('keywords');
            $table->json('params')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospect_configs');
    }
};
