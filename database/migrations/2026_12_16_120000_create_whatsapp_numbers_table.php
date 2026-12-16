<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_numbers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Vários números por usuário: a Evolution ganha uma instância por
            // número (o QR code vincula o aparelho do usuário).
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            // Nome único da instância na Evolution (também é a pasta de creds).
            $table->string('instance_name')->unique();
            $table->string('integration')->default('baileys');
            $table->string('status')->default('pending');
            // Número real descoberto após o pareamento (Evolution fetchInstances).
            $table->string('remote_number')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_numbers');
    }
};
