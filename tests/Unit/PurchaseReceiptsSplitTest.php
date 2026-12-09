<?php

namespace Tests\Unit;

use App\Support\PurchaseReceipts;
use Tests\TestCase;

class PurchaseReceiptsSplitTest extends TestCase
{
    public function test_the_split_never_strands_pieces_when_the_last_allocation_is_full(): void
    {
        $allocations = collect([
            (object) ['qty' => 1],
            (object) ['qty' => 1],
            (object) ['qty' => 98],
        ]);

        $shares = PurchaseReceipts::split($allocations, 100, 99);

        $this->assertSame(99, array_sum($shares));
        $this->assertSame([1, 0, 98], array_values($shares));
    }

    public function test_the_split_still_absorbs_the_remainder_on_the_last_allocation(): void
    {
        $allocations = collect([
            (object) ['qty' => 10],
            (object) ['qty' => 10],
            (object) ['qty' => 10],
        ]);

        $shares = PurchaseReceipts::split($allocations, 30, 10);

        $this->assertSame(10, array_sum($shares));
        $this->assertSame([3, 3, 4], array_values($shares));
    }
}
