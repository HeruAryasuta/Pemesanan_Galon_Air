<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('routes', function (Blueprint $table): void {
            $table->foreignId('service_zone_id')->nullable()->after('courier_id')->constrained()->nullOnDelete();
            $table->boolean('is_cross_zone')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('routes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('service_zone_id');
            $table->dropColumn('is_cross_zone');
        });
    }
};
