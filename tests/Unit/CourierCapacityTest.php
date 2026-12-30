<?php

namespace Tests\Unit;

use App\Support\CourierCapacity;
use PHPUnit\Framework\TestCase;

class CourierCapacityTest extends TestCase
{
    public function test_capacity_status_uses_green_yellow_and_red_thresholds(): void
    {
        $capacity = new CourierCapacity;

        $this->assertSame('hijau', $capacity->capacityStatus(89.99, 100)['status']);
        $this->assertSame('kuning', $capacity->capacityStatus(90, 100)['status']);
        $this->assertSame('kuning', $capacity->capacityStatus(100, 100)['status']);
        $this->assertSame('merah', $capacity->capacityStatus(100.01, 100)['status']);
    }
}
