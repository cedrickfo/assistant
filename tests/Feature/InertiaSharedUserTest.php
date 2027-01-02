<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class InertiaSharedUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_name_and_email_are_shared_for_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (['chat', 'profile.edit'] as $route) {
            $this->get(route($route))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->has('auth.user', 2)
                ->where('auth.user.name', $user->name)
                ->where('auth.user.email', $user->email));
        }
    }

    public function test_guests_receive_a_null_user_on_public_pages(): void
    {
        foreach (['home', 'login'] as $route) {
            $this->get(route($route))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.user', null));
        }
    }
}
