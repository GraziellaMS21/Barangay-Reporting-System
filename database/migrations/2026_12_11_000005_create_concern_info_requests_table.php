<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('concern_info_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_id')->constrained('reports')->cascadeOnDelete();
            $table->string('form_type', 24); // blotter | complaint
            $table->string('token_hash', 64)->unique();
            $table->string('status', 24)->default('pending'); // pending | submitted | converted | expired | cancelled
            $table->timestamp('expires_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->json('submitted_data')->nullable();
            $table->json('attachments')->nullable();
            $table->foreignId('converted_blotter_id')->nullable()->constrained('blotters')->nullOnDelete();
            $table->foreignId('converted_complaint_id')->nullable()->constrained('complaint_intakes')->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();

            $table->index(['report_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('concern_info_requests');
    }
};
