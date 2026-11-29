<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('boundary_datasets', function (Blueprint $table) {
            $table->id();
            $table->string('version', 64)->unique();
            $table->string('source_filename');
            $table->string('source_authority', 150);
            $table->date('received_date');
            $table->string('crs', 32)->default('EPSG:4326');
            $table->unsignedInteger('feature_count')->default(0);
            $table->json('features_summary')->nullable();
            $table->longText('raw_geojson')->nullable();
            $table->json('validation_report')->nullable();
            $table->string('status', 32)->default('pending_review')->index();
            $table->boolean('is_active')->default(false)->index();
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('boundary_datasets');
    }
};
