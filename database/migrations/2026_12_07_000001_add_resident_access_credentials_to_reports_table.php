<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->string('resident_access_token_hash', 64)->nullable()->unique();
            $table->text('resident_access_token')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropUnique(['resident_access_token_hash']);
            $table->dropColumn(['resident_access_token_hash', 'resident_access_token']);
        });
    }
};
