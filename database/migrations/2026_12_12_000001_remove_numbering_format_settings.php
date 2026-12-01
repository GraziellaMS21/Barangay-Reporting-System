<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $keys = DB::table('settings')
            ->where('key', 'like', 'numbering.%.format')
            ->pluck('key');

        DB::table('settings')
            ->where('key', 'like', 'numbering.%.format')
            ->delete();

        foreach ($keys as $key) {
            Cache::forget("setting.{$key}");
        }
    }

    public function down(): void
    {
        // Fixed numbering formats are now constants in NumberingService.
    }
};
