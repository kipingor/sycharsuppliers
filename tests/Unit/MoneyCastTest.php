<?php

namespace Tests\Unit;

use App\Casts\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;

class MoneyCastTest extends TestCase
{
    /**
     * A basic unit test example.
     */
    public function test_set_keeps_cents(): void
    {
        $cast = new MoneyCast;
        $model = new class extends Model {};

        $this->assertSame(123.46, $cast->set($model, 'total_amount', 123.457, []));
    }
}
