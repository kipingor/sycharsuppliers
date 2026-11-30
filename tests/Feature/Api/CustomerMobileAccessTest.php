<?php

namespace Tests\Feature\Api;

use App\Models\Resident;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerMobileAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_resident_tokens_are_limited_to_customer_mobile_routes(): void
    {
        $resident = Resident::factory()->create();
        Sanctum::actingAs($resident, ['customer']);

        $this->getJson('/api/v1/customer/me')
            ->assertOk()
            ->assertJsonPath('customer.id', $resident->id);

        $this->getJson('/api/v1/dashboard/summary')->assertForbidden();
    }
}
