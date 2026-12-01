<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->string('description_provenance', 32)->nullable()->after('staff_description');
            $table->foreignId('description_decided_by')->nullable()->after('description_provenance')->constrained('users')->nullOnDelete();
            $table->timestamp('description_decided_at')->nullable()->after('description_decided_by');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('description_decided_by');
            $table->dropColumn(['description_provenance', 'description_decided_at']);
        });
    }
};
