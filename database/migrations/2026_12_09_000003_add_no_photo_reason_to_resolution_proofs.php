<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resolution_proofs', function (Blueprint $table): void {
            $table->text('no_photo_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('resolution_proofs', function (Blueprint $table): void {
            $table->dropColumn('no_photo_reason');
        });
    }
};
