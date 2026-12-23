<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_homepage_redirects_to_the_dashboard(): void
    {
        $this->get('/')
            ->assertRedirect('/dashboard');
    }

    public function test_guest_authentication_routes_render_their_inertia_pages(): void
    {
        $pages = [
            '/register' => 'Auth/Register',
            '/login' => 'Auth/Login',
        ];

        foreach ($pages as $uri => $component) {
            $this->get($uri)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }

    public function test_authenticated_routes_render_their_inertia_pages(): void
    {
        $pages = [
            '/dashboard' => 'Dashboard',
            '/tasks' => 'Tasks/Index',
            '/calendar' => 'Calendar',
            '/courses' => 'Courses',
            '/devices' => 'Devices',
            '/reminders' => 'Reminders/Settings',
            '/reminders/history' => 'Reminders/History',
        ];
        $user = User::factory()->create();

        foreach ($pages as $uri => $component) {
            $this->actingAs($user)->get($uri)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }

    public function test_the_api_health_endpoint_returns_json(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'service' => 'ingatin-api',
            ]);
    }
}
