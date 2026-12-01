<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('label');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('default_preset')->nullable();
            $table->timestamps();
        });

        $now = now();
        $defaults = [
            ['key' => 'punong_barangay', 'label' => 'Punong Barangay', 'is_system' => true, 'is_active' => true, 'sort_order' => 1, 'default_preset' => 'staff_full'],
            ['key' => 'barangay_secretary', 'label' => 'Barangay Secretary', 'is_system' => true, 'is_active' => true, 'sort_order' => 2, 'default_preset' => 'staff_full'],
            ['key' => 'lupon_member', 'label' => 'Lupon Member', 'is_system' => true, 'is_active' => true, 'sort_order' => 3, 'default_preset' => 'case_encoder'],
            ['key' => 'barangay_tanod', 'label' => 'Barangay Tanod', 'is_system' => true, 'is_active' => true, 'sort_order' => 4, 'default_preset' => 'intake_desk_officer'],
            ['key' => 'kagawad_peace_order', 'label' => 'Kagawad (Peace & Order)', 'is_system' => true, 'is_active' => true, 'sort_order' => 5, 'default_preset' => 'case_reviewer'],
        ];

        foreach ($defaults as $row) {
            DB::table('positions')->insert(array_merge($row, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('positions');
    }
};
