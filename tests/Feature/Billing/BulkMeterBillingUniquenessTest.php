<?php

namespace Tests\Feature\Billing;

use App\Models\Account;
use App\Models\Billing;
use App\Models\Meter;
use App\Services\Billing\BulkMeterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkMeterBillingUniquenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_generation_rejects_an_existing_active_account_period_bill(): void
    {
        config(['billing.bulk_meters.generate_summary_bill' => true]);
        $bulkAccount = Account::factory()->create();
        $bulkMeter = Meter::factory()->for($bulkAccount)->create([
            'meter_type' => 'bulk',
        ]);
        $subAccount = Account::factory()->create();
        Meter::factory()->for($subAccount)->create([
            'meter_type' => 'individual',
            'parent_meter_id' => $bulkMeter->id,
        ]);
        $service = app(BulkMeterService::class);

        $service->generateBulkMeterBill($bulkMeter, '2025-01');

        $this->assertSame(2, Billing::count());
        $this->assertEquals(0.0, (float) Billing::min('amount_due'));

        try {
            $service->generateBulkMeterBill($bulkMeter, '2025-01');
            $this->fail('Existing active bills for the account-periods should be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('Bill already exists', $exception->getMessage());
        }

        $this->assertSame(2, Billing::whereNotIn('status', ['voided'])->count());
    }
}
