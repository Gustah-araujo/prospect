<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_simulations', function (Blueprint $table) {
            $table->string('nicho')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('lead_simulations', function (Blueprint $table) {
            $table->dropColumn('nicho');
        });
    }
};
