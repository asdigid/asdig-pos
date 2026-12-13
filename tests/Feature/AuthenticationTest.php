<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_landing_page_is_login_and_admin_requires_authentication(): void
    {
        $this->withoutVite()->get('/')->assertOk()->assertSee('Sign in');
        $this->get('/admin/')->assertRedirect(route('login'));
    }

    public function test_staff_can_sign_in_but_cannot_access_administration(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->withoutVite()->get('/')->assertOk()->assertSee('Register');
        $this->get('/admin/')->assertForbidden();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_admin_signs_in_and_can_open_the_admin_page(): void
    {
        $user = User::factory()->create(['is_admin' => true]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect()->assertHeader('Location', url('/admin').'/');

        $this->get('/')->assertRedirect()->assertHeader('Location', url('/admin').'/');
        $this->withoutVite()->get('/admin/')->assertOk()->assertSee('Administration');
    }

    public function test_invalid_credentials_do_not_authenticate(): void
    {
        $user = User::factory()->create();

        $this->from('/')->post('/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_admin_modules_have_protected_pages_and_mark_the_active_link(): void
    {
        $items = route('admin.inventory.items');

        $this->get($items)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($items)->assertForbidden();

        $this->withoutVite()->actingAs(User::factory()->create(['is_admin' => true]))
            ->get($items)
            ->assertOk()
            ->assertSee('<h1>Items</h1>', false)
            ->assertSee('aria-current="page"', false);

        foreach (app('router')->getRoutes()->getRoutesByName() as $name => $route) {
            if (str_starts_with($name, 'admin.') && in_array('GET', $route->methods(), true) && ! str_contains($route->uri(), '{')) {
                $this->get($route->uri())->assertOk();
            }
        }
    }
}
