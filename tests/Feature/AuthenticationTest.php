<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_hashed_user_and_authenticates_the_session(): void
    {
        $response = $this->post('/register', [
            'name' => 'Ayu Pratama',
            'email' => 'ayu@example.test',
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'name' => 'Ayu Pratama',
            'email' => 'ayu@example.test',
        ]);

        $user = User::query()->where('email', 'ayu@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('secure-password', $user->password));
    }

    public function test_registration_rejects_duplicate_email_and_invalid_password_confirmation(): void
    {
        User::factory()->create(['email' => 'ayu@example.test']);

        $this->from('/register')->post('/register', [
            'name' => 'Ayu Pratama',
            'email' => 'ayu@example.test',
            'password' => 'secure-password',
            'password_confirmation' => 'different-password',
        ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    public function test_registration_rejects_passwords_shorter_than_eight_characters(): void
    {
        $this->from('/register')->post('/register', [
            'name' => 'Ayu Pratama',
            'email' => 'ayu@example.test',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'ayu@example.test']);
    }

    public function test_login_authenticates_with_email_and_rotates_the_session_id(): void
    {
        $user = User::factory()->create([
            'email' => 'ayu@example.test',
            'password' => 'secure-password',
        ]);

        $this->get('/login')->assertOk();
        $sessionIdBeforeLogin = Session::getId();

        $this->post('/login', [
            'email' => 'ayu@example.test',
            'password' => 'secure-password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionIdBeforeLogin, Session::getId());
    }

    public function test_login_rejects_invalid_credentials_without_authenticating(): void
    {
        User::factory()->create([
            'email' => 'ayu@example.test',
            'password' => 'secure-password',
        ]);

        $this->from('/login')->post('/login', [
            'email' => 'ayu@example.test',
            'password' => 'incorrect-password',
        ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_logout_invalidates_the_authenticated_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['sensitive-state' => 'value'])->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertFalse(Session::has('sensitive-state'));
    }

    public function test_all_application_pages_require_authentication(): void
    {
        $pages = [
            '/dashboard',
            '/tasks',
            '/calendar',
            '/courses',
            '/devices',
            '/reminders',
            '/reminders/history',
        ];

        foreach ($pages as $page) {
            $this->get($page)->assertRedirect(route('login'));
        }
    }

    public function test_authenticated_users_are_redirected_away_from_guest_pages(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/login')->assertRedirect(route('dashboard'));
        $this->get('/register')->assertRedirect(route('dashboard'));
    }

    public function test_authenticated_user_is_shared_safely_with_inertia(): void
    {
        $user = User::factory()->create([
            'name' => 'Ayu Pratama',
            'email' => 'ayu@example.test',
        ]);

        $this->actingAs($user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.id', $user->id)
                ->where('auth.user.name', 'Ayu Pratama')
                ->where('auth.user.email', 'ayu@example.test')
                ->missing('auth.user.password')
            );
    }
}
