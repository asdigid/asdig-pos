<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_search_edit_archive_and_restore_a_customer(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['is_admin' => true]));

        $profile = [
            'name' => 'Adi Pratama',
            'email' => 'adi@example.com',
            'phone' => '+62 812 3456',
            'company' => 'Kopi Utama',
            'address' => 'Jakarta',
            'notes' => 'Prefers email.',
        ];
        $this->post(route('admin.customers.customers.store'), $profile)->assertSessionHasNoErrors();
        $customer = Customer::where('email', $profile['email'])->sole();
        $show = route('admin.customers.customers.show', $customer);
        $list = route('admin.customers.customers');

        $this->get($show)->assertOk()->assertSee('Prefers email.');
        $this->get(route('admin.customers.customers.edit', $customer))->assertOk()->assertSee('Kopi Utama');
        $this->get($list.'?q=812')->assertOk()->assertSee('Adi Pratama');
        $this->get($list.'?q=missing')->assertOk()->assertDontSee('Adi Pratama');
        $this->put(route('admin.customers.customers.update', $customer), [...$profile, 'email' => ''])
            ->assertRedirect($show);
        $this->assertNull($customer->refresh()->email);

        $this->delete(route('admin.customers.customers.archive', $customer))->assertRedirect($list);
        $this->assertSoftDeleted($customer);
        $this->get($list)->assertOk()->assertDontSee('Adi Pratama');
        $this->get($list.'?status=archived')->assertOk()->assertSee('Adi Pratama');
        $this->get($show)->assertOk()->assertSee('Restore customer');
        $this->get(route('admin.customers.customers.edit', $customer))->assertNotFound();
        $this->patch(route('admin.customers.customers.restore', $customer))->assertRedirect($show);
        $this->assertNotSoftDeleted($customer);
    }

    public function test_customer_routes_require_admin_access_and_validate_profiles(): void
    {
        $endpoint = route('admin.customers.customers.store');

        $this->get(route('admin.customers.customers'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->post($endpoint, ['name' => 'New customer'])->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post($endpoint, ['email' => 'invalid'])
            ->assertSessionHasErrors(['name', 'email']);
        $this->assertDatabaseCount('customers', 0);
    }
}
