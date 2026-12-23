<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_customer_name_for_auto_fill(): void
    {
        Customer::factory()->create([
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
        ]);

        $this->getJson('/api/customers/lookup?email=asha@example.com')
            ->assertOk()
            ->assertJsonPath('data.name', 'Asha Rao')
            ->assertJsonPath('data.email', 'asha@example.com');
    }

    public function test_returns_422_when_email_is_missing(): void
    {
        $this->getJson('/api/customers/lookup')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_returns_404_when_customer_email_is_unknown(): void
    {
        $this->getJson('/api/customers/lookup?email=missing@example.com')
            ->assertNotFound();
    }
}
