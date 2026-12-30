<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('vehicle_type', 80);
            $table->unsignedInteger('capacity');
            $table->string('registration_number', 20)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['vehicle_type', 'is_active']);
        });

        Schema::table('couriers', function (Blueprint $table): void {
            $table->foreignId('vehicle_id')->nullable()->unique()->constrained()->nullOnDelete();
        });

        $fleet = [
            ['code' => 'ELF-01', 'vehicle_type' => 'Elf', 'capacity' => 200],
            ['code' => 'ELF-02', 'vehicle_type' => 'Elf', 'capacity' => 200],
            ['code' => 'ELF-03', 'vehicle_type' => 'Elf', 'capacity' => 200],
            ['code' => 'ELF-04', 'vehicle_type' => 'Elf', 'capacity' => 200],
            ['code' => 'ELF-05', 'vehicle_type' => 'Elf', 'capacity' => 200],
            ['code' => 'DOUBLE-01', 'vehicle_type' => 'Ban Double (Truk Double)', 'capacity' => 400],
            ['code' => 'DOUBLE-02', 'vehicle_type' => 'Ban Double (Truk Double)', 'capacity' => 400],
            ['code' => 'GRANMAX-01', 'vehicle_type' => 'Gran Max', 'capacity' => 150],
            ['code' => 'L300-01', 'vehicle_type' => 'L300 (Pikap)', 'capacity' => 150],
        ];

        foreach ($fleet as $vehicle) {
            DB::table('vehicles')->insert([
                ...$vehicle,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('couriers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('vehicle_id');
        });
        Schema::dropIfExists('vehicles');
    }
};
