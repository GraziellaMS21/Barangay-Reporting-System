<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('status_logs', function (Blueprint $table): void {
            $table->text('internal_note')->nullable();
            $table->foreignId('notify_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('status_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('on_behalf_of_id');
            $table->dropConstrainedForeignId('notify_user_id');
            $table->dropColumn('internal_note');
        });
    }
};
