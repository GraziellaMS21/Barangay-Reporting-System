<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaint_intakes', function (Blueprint $table): void {
            $table->json('ai_analysis_metadata')->nullable();
            $table->json('original_particulars')->nullable();
            $table->json('ai_review_decisions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('complaint_intakes', function (Blueprint $table): void {
            $table->dropColumn(['ai_analysis_metadata', 'original_particulars', 'ai_review_decisions']);
        });
    }
};
