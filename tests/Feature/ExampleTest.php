<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_sent_to_login_and_the_admin_then_reaches_the_dashboard(): void
    {
        config(['sift.admin.email' => 'admin@example.test']);

        User::factory()->admin()->create([
            'email' => 'admin@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $this->get('/')->assertRedirect('/login');

        $this->followingRedirects()
            ->post('/login', ['email' => 'admin@example.test', 'password' => 'correct-horse-battery'])
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard'));
    }
}
