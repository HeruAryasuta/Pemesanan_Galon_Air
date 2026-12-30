<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table): void {
            $table->string('house_number', 50)->nullable();
            $table->string('recipient_name')->nullable();
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('order_house_number', 50)->nullable();
            $table->string('order_recipient_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['order_house_number', 'order_recipient_name']);
        });

        Schema::table('addresses', function (Blueprint $table): void {
            $table->dropColumn(['house_number', 'recipient_name']);
        });
    }
};
