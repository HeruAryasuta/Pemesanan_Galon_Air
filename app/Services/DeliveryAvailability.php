<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class DeliveryAvailability
{
    public function isOnHoliday(): bool
    {
        return DB::table('app_settings')
            ->where('key', 'delivery_holiday')
            ->value('value') === '1';
    }

    public function setHoliday(bool $isOnHoliday): void
    {
        $updated = DB::table('app_settings')
            ->where('key', 'delivery_holiday')
            ->update([
                'value' => $isOnHoliday ? '1' : '0',
                'updated_at' => now(),
            ]);

        if ($updated === 0 && ! DB::table('app_settings')->where('key', 'delivery_holiday')->exists()) {
            DB::table('app_settings')->insert([
                'key' => 'delivery_holiday',
                'value' => $isOnHoliday ? '1' : '0',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
