<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setup_steps', function (Blueprint $table): void {
            $table->id();
            $table->string('step_key')->unique();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('skipped_at')->nullable();
            $table->foreignId('skipped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Existing install backfill: derive confirmation ONLY where unambiguous; backfill nothing on fresh installs.
        if (DB::table('users')->count() === 0) {
            return;
        }

        $now = now();
        $records = [];

        $calConfirmed = DB::table('settings')
            ->where('key', 'calendar.holidays')
            ->where('is_confirmed', true)
            ->exists();
        if ($calConfirmed) {
            $records[] = ['step_key' => 'calendar', 'confirmed_at' => $now, 'created_at' => $now, 'updated_at' => $now];
        }

        $sigTotal = DB::table('signatory_assignments')->count();
        $sigPending = DB::table('signatory_assignments')->where('is_confirmed', false)->count();
        if ($sigTotal > 0 && $sigPending === 0) {
            $records[] = ['step_key' => 'signatories', 'confirmed_at' => $now, 'created_at' => $now, 'updated_at' => $now];
        }

        $kpPending = DB::table('case_types')->where('is_confirmed', false)->count()
            + DB::table('escalation_destinations')->where('is_confirmed', false)->count()
            + DB::table('report_templates')->where('is_confirmed', false)->count();
        $kpTotal = DB::table('case_types')->count();
        if ($kpTotal > 0 && $kpPending === 0) {
            $records[] = ['step_key' => 'kp', 'confirmed_at' => $now, 'created_at' => $now, 'updated_at' => $now];
        }

        if ($records !== []) {
            DB::table('setup_steps')->insert($records);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_steps');
    }
};
