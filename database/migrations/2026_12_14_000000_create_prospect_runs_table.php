<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospect_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('city');
            $table->json('keywords');
            $table->json('params')->nullable();
            $table->string('status')->default('running')->index();
            $table->string('lat')->nullable();
            $table->string('lon')->nullable();
            $table->string('scraper_job_id')->nullable()->index();
            $table->string('conversation_id')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospect_runs');
    }
};
