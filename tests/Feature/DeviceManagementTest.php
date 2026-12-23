<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DeviceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_edit_and_toggle_their_device(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post('/devices', [
            'name' => 'Study Desk',
            'type' => 'Generic device',
        ])->assertRedirect('/devices');

        $device = $user->devices()->firstOrFail();
        $this->assertNotEmpty($device->device_identifier);
        $this->assertNotNull($device->credential_hash);
        $this->assertNull($device->last_seen_at);
        $this->assertNull($device->revoked_at);

        $response = $this->get('/devices')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Devices')
                ->has('devices', 1)
                ->where('devices.0.name', 'Study Desk')
                ->where('devices.0.device_identifier', $device->device_identifier));

        $response->assertDontSee($device->credential_hash);
        $this->assertArrayNotHasKey('credential_hash', $device->toArray());

        $this->put("/devices/{$device->id}", [
            'name' => 'Desk Reminder',
            'type' => 'generic',
        ])->assertRedirect('/devices');
        $this->assertDatabaseHas('devices', [
            'id' => $device->id,
            'name' => 'Desk Reminder',
            'type' => 'generic',
        ]);

        $this->patch("/devices/{$device->id}/status")->assertRedirect('/devices');
        $this->assertNotNull($device->fresh()->revoked_at);

        $this->patch("/devices/{$device->id}/status")->assertRedirect('/devices');
        $this->assertNull($device->fresh()->revoked_at);
    }

    public function test_device_identity_is_unique_and_owned_devices_are_isolated(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->actingAs($owner);

        $this->post('/devices', ['name' => 'First device'])->assertRedirect('/devices');
        $this->post('/devices', ['name' => 'Second device'])->assertRedirect('/devices');
        $first = $owner->devices()->firstOrFail();
        $second = $owner->devices()->latest('id')->firstOrFail();
        $this->assertNotSame($first->device_identifier, $second->device_identifier);

        $foreignDevice = $otherUser->devices()->create([
            'name' => 'Private device',
            'device_identifier' => '11111111-1111-4111-8111-111111111111',
            'credential_hash' => hash('sha256', random_bytes(32)),
        ]);

        $this->put("/devices/{$foreignDevice->id}", [
            'name' => 'Changed by another user',
        ])->assertNotFound();
        $this->patch("/devices/{$foreignDevice->id}/status")->assertNotFound();

        $this->get('/devices')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Devices')
                ->has('devices', 2));
    }

    public function test_device_registration_requires_a_name(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/devices')->post('/devices', [
            'name' => '',
        ])->assertRedirect('/devices')
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('devices', 0);
    }

    public function test_device_routes_redirect_guests_to_login(): void
    {
        $this->get('/devices')->assertRedirect('/login');
        $this->post('/devices', ['name' => 'Device'])->assertRedirect('/login');
    }
}
