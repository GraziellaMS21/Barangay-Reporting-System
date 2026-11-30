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
        Schema::table('referrals', function (Blueprint $table) {
            $table->string('mode', 20)->default('manual')->after('status');
            $table->foreignId('agency_id')->nullable()->after('office_id')->constrained('offices')->nullOnDelete();
            $table->string('agency_name')->nullable()->after('agency_id');
            $table->foreignId('handler_user_id')->nullable()->after('follow_up_owner_id')->constrained('users')->nullOnDelete();
            $table->datetime('acknowledged_at')->nullable()->after('sent_at');
            $table->text('returned_reason')->nullable()->after('outcome');
            $table->date('expected_completion_date')->nullable()->after('follow_up_at');
            $table->text('on_hold_reason')->nullable()->after('returned_reason');
            $table->json('letter_versions')->nullable()->after('referral_text');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('handler_user_id');
            $table->dropConstrainedForeignId('agency_id');
            $table->dropColumn([
                'mode',
                'agency_name',
                'acknowledged_at',
                'returned_reason',
                'expected_completion_date',
                'on_hold_reason',
                'letter_versions',
            ]);
        });
    }
};
