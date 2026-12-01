<?php

namespace Tests\Feature\Tariff;

use App\Models\Meter;
use App\Models\Tariff;
use App\Services\Tariff\TariffResolver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\TestCase;

class TariffResolverCacheTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_caches_tariffs_and_rejects_unlisted_classes(): void
    {
        config(['cache.default' => 'database']);

        $cache = Cache::store('database');
        $cache->put('unlisted-object', new stdClass, now()->addMinute());

        $this->assertNotInstanceOf(stdClass::class, $cache->get('unlisted-object'));

        $meter = Meter::factory()->create();
        $tariff = Tariff::create([
            'name' => 'Standard water',
            'code' => 'STANDARD-WATER',
            'type' => 'flat',
            'meter_type' => 'individual',
            'status' => 'active',
            'effective_from' => '2025-01-01',
        ]);
        $date = Carbon::parse('2026-01-01');
        $resolver = app(TariffResolver::class);

        $resolver->getTariffForMeter($meter, $date);
        $tariff->delete();

        $cachedTariff = $resolver->getTariffForMeter($meter, $date);

        $this->assertInstanceOf(Tariff::class, $cachedTariff);
        $this->assertSame($tariff->id, $cachedTariff->id);
        $this->assertSame('Standard water', $cachedTariff->name);
    }
}
