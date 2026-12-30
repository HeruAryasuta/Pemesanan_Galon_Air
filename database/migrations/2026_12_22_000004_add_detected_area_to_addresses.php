<?php

use App\Support\ServiceZoneMatcher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table): void {
            $table->string('detected_area', 100)->nullable()->after('full_address');
        });

        $matcher = app(ServiceZoneMatcher::class);
        DB::table('addresses')
            ->whereNotNull('service_zone_id')
            ->select(['id', 'full_address'])
            ->orderBy('id')
            ->chunkById(100, function ($addresses) use ($matcher): void {
                foreach ($addresses as $address) {
                    $areaName = $matcher->matchAddressAreaName($address->full_address);
                    if ($areaName !== null) {
                        DB::table('addresses')->where('id', $address->id)
                            ->update(['detected_area' => $areaName]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table): void {
            $table->dropColumn('detected_area');
        });
    }
};
