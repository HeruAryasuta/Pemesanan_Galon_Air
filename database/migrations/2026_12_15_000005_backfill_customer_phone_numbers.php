<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $usedPhoneNumbers = DB::table('users')
            ->whereNotNull('phone')
            ->pluck('phone')
            ->flip();
        $customerIds = DB::table('users')
            ->where('role', 'customer')
            ->where(fn ($query) => $query->whereNull('phone')->orWhere('phone', ''))
            ->orderBy('id')
            ->pluck('id');

        foreach ($customerIds as $customerId) {
            do {
                $phone = '080'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
            } while ($usedPhoneNumbers->has($phone));

            DB::table('users')->where('id', $customerId)->update(['phone' => $phone]);
            $usedPhoneNumbers->put($phone, true);
        }
    }

    public function down(): void
    {
    }
};
