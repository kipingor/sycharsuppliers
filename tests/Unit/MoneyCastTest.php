<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class MoneyCastTest extends TestCase
{
    /**
     * A basic unit test example.
     */
    public function test_set_keeps_cents(): void
    {
        $cast = new \App\Casts\MoneyCast();
        $this->assertSame(123.46, $cast->set(new \App\Models\Billing(), 'total_amount', 123.457, []));
    }
}
