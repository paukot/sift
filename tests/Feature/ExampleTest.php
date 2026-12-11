<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_sent_to_login_and_the_owner_then_reaches_the_dashboard(): void
    {
        config(['sift.owner.email' => 'owner@example.test']);

        User::factory()->owner()->create([
            'email' => 'owner@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $this->get('/')->assertRedirect('/login');

        $this->followingRedirects()
            ->post('/login', ['email' => 'owner@example.test', 'password' => 'correct-horse-battery'])
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard'));
    }
}
