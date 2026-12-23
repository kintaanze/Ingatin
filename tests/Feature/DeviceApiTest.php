<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeviceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_activation_issues_a_one_time_token_that_is_never_serialized_to_the_website(): void
    {
        $this->travelTo('2026-12-10 12:00:00 UTC');
        $user = User::factory()->create();
        $activationCode = bin2hex(random_bytes(32));
        $device = $user->devices()->create([
            'name' => 'Moci',
            'device_identifier' => (string) Str::uuid(),
            'credential_hash' => hash('sha256', $activationCode),
            'activation_expires_at' => now('UTC')->addMinutes(10),
        ]);

        $response = $this->postJson('/api/v1/devices/activate', [
            'device_identifier' => $device->device_identifier,
            'activation_code' => $activationCode,
        ])->assertCreated();

        $accessToken = $response->json('access_token');
        $this->assertIsString($accessToken);
        $this->assertSame(64, \strlen($accessToken));
        $this->assertSame(hash('sha256', $accessToken), $device->fresh()->credential_hash);
        $this->assertNotNull($device->fresh()->activated_at);
        $this->assertNull($device->fresh()->activation_expires_at);

        $this->postJson('/api/v1/devices/activate', [
            'device_identifier' => $device->device_identifier,
            'activation_code' => $activationCode,
        ])->assertUnauthorized();

        $this->actingAs($user)->get('/devices')
            ->assertOk()
            ->assertDontSee($accessToken)
            ->assertDontSee($device->fresh()->credential_hash);
        $this->assertArrayNotHasKey('credential_hash', $device->fresh()->toArray());
    }

    public function test_expired_or_invalid_activation_codes_are_rejected_without_issuing_a_token(): void
    {
        $this->travelTo('2026-12-10 12:00:00 UTC');
        $user = User::factory()->create();
        $activationCode = bin2hex(random_bytes(32));
        $device = $user->devices()->create([
            'name' => 'Moci',
            'device_identifier' => (string) Str::uuid(),
            'credential_hash' => hash('sha256', $activationCode),
            'activation_expires_at' => now('UTC')->subSecond(),
        ]);

        $this->postJson('/api/v1/devices/activate', [
            'device_identifier' => $device->device_identifier,
            'activation_code' => $activationCode,
        ])->assertUnauthorized()
            ->assertJsonMissingPath('access_token');

        $this->assertNull($device->fresh()->activated_at);
        $this->assertSame(hash('sha256', $activationCode), $device->fresh()->credential_hash);
    }

    public function test_authentication_requires_a_valid_unrevoked_device_token(): void
    {
        $user = User::factory()->create();
        [$device, , $headers] = $this->createActivatedDevice($user);

        $this->postJson('/api/v1/device/authenticate')->assertUnauthorized();
        $this->postJson('/api/v1/device/authenticate', [], [
            'X-Device-Identifier' => $device->device_identifier,
            'Authorization' => 'Bearer invalid-token',
        ])->assertUnauthorized();
        $this->assertNull($device->fresh()->last_seen_at);

        $device->update(['revoked_at' => now('UTC')]);
        $this->postJson('/api/v1/device/authenticate', [], $headers)->assertUnauthorized();
    }

    public function test_authenticated_requests_update_real_device_communication_time(): void
    {
        $this->travelTo('2026-12-10 12:34:56 UTC');
        $user = User::factory()->create();
        [$device, , $headers] = $this->createActivatedDevice($user);

        $this->postJson('/api/v1/device/heartbeat', [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'online')
            ->assertJsonPath('data.last_seen_at', '2026-12-10T12:34:56+00:00')
            ->assertJsonPath('data.server_time_utc', '2026-12-10T12:34:56+00:00');

        $this->assertSame('2026-12-10 12:34:56', $device->fresh()->last_seen_at->format('Y-m-d H:i:s'));
        $this->assertNotEmpty($device->fresh()->last_ip_address);
    }

    public function test_device_only_receives_its_owners_processed_device_reminders_once(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        [$device, , $headers] = $this->createActivatedDevice($owner);
        $eligibleReminder = $this->createProcessedReminder($owner);
        $this->createProcessedReminder($owner, 'app');
        $this->createProcessedReminder($owner, 'device', 'pending');
        $foreignReminder = $this->createProcessedReminder($otherUser);

        $firstResponse = $this->getJson('/api/v1/device/reminders', $headers)
            ->assertOk()
            ->assertJsonPath('timezone', 'UTC')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reminder_id', $eligibleReminder->id)
            ->assertJsonPath('data.0.task.title', 'Exam preparation');
        $deliveryId = $firstResponse->json('data.0.delivery_id');

        $this->getJson('/api/v1/device/reminders', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.delivery_id', $deliveryId);

        $this->assertDatabaseCount('device_reminder_deliveries', 1);
        $this->assertDatabaseHas('device_reminder_deliveries', [
            'id' => $deliveryId,
            'device_id' => $device->id,
            'reminder_id' => $eligibleReminder->id,
            'status' => 'available',
        ]);
        $this->assertDatabaseMissing('device_reminder_deliveries', ['reminder_id' => $foreignReminder->id]);
        $this->assertDatabaseHas('reminders', ['id' => $eligibleReminder->id, 'sent_at' => null]);
        $this->assertDatabaseCount('reminder_logs', 1);
    }

    public function test_foreign_reminders_are_hidden_and_cannot_be_acknowledged(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        [, , $headers] = $this->createActivatedDevice($owner);
        $foreignReminder = $this->createProcessedReminder($otherUser);

        $this->getJson('/api/v1/device/reminders', $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->putJson("/api/v1/device/reminders/{$foreignReminder->id}/accepted", [], $headers)
            ->assertNotFound();

        $this->assertDatabaseCount('device_reminder_deliveries', 0);
    }

    public function test_acceptance_and_playback_are_separate_idempotent_states(): void
    {
        $user = User::factory()->create();
        [$device, , $headers] = $this->createActivatedDevice($user);
        $reminder = $this->createProcessedReminder($user);
        $this->getJson('/api/v1/device/reminders', $headers)->assertOk();

        $this->putJson("/api/v1/device/reminders/{$reminder->id}/accepted", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/accepted", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/playback", [
            'status' => 'played',
        ], $headers)->assertOk()
            ->assertJsonPath('data.status', 'played');
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/playback", [
            'status' => 'played',
        ], $headers)->assertOk()
            ->assertJsonPath('data.status', 'played');

        $this->assertDatabaseHas('device_reminder_deliveries', [
            'device_id' => $device->id,
            'reminder_id' => $reminder->id,
            'status' => 'played',
        ]);
        $this->assertDatabaseHas('reminders', ['id' => $reminder->id, 'sent_at' => null]);
        $this->assertDatabaseCount('reminder_logs', 3);
        $this->assertDatabaseHas('reminder_logs', [
            'device_id' => $device->id,
            'reminder_id' => $reminder->id,
            'status' => 'accepted',
        ]);
        $this->assertDatabaseHas('reminder_logs', [
            'device_id' => $device->id,
            'reminder_id' => $reminder->id,
            'status' => 'played',
        ]);
    }

    public function test_failed_playback_is_logged_and_retried_with_bounded_backoff(): void
    {
        $this->travelTo('2026-12-10 12:00:00 UTC');
        $user = User::factory()->create();
        [, , $headers] = $this->createActivatedDevice($user);
        $reminder = $this->createProcessedReminder($user);
        $this->getJson('/api/v1/device/reminders', $headers)->assertOk();

        $this->putJson("/api/v1/device/reminders/{$reminder->id}/playback", [
            'status' => 'played',
        ], $headers)->assertConflict();
        $this->assertDatabaseCount('reminder_logs', 1);

        $this->putJson("/api/v1/device/reminders/{$reminder->id}/accepted", [], $headers)->assertOk();
        $failure = [
            'status' => 'failed',
            'error_code' => 'AUDIO_UNAVAILABLE',
            'message' => 'Audio output could not be opened.',
        ];
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/playback", $failure, $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'failed');
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/playback", $failure, $headers)->assertOk();

        $this->assertDatabaseCount('reminder_logs', 3);
        $this->getJson('/api/v1/device/reminders', $headers)->assertOk()->assertJsonCount(0, 'data');

        $this->travelTo('2026-12-10 12:01:00 UTC');
        $retryResponse = $this->getJson('/api/v1/device/reminders', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attempt', 2);
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/accepted", [], $headers)->assertOk();
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/playback", $failure, $headers)->assertOk();

        $this->travelTo('2026-12-10 12:06:00 UTC');
        $this->getJson('/api/v1/device/reminders', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attempt', 3);
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/accepted", [], $headers)->assertOk();
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/playback", $failure, $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'failed');

        $this->travelTo('2026-12-10 12:30:00 UTC');
        $this->getJson('/api/v1/device/reminders', $headers)->assertOk()->assertJsonCount(0, 'data');

        $this->assertSame(2, $retryResponse->json('data.0.attempt'));
        $this->assertDatabaseHas('device_reminder_deliveries', [
            'reminder_id' => $reminder->id,
            'status' => 'failed',
            'attempt_count' => 3,
            'next_attempt_at' => null,
        ]);
        $this->assertDatabaseCount('reminder_logs', 9);
    }

    public function test_accepted_delivery_without_playback_report_is_retried_then_expires(): void
    {
        $this->travelTo('2026-12-10 12:00:00 UTC');
        $user = User::factory()->create();
        [, , $headers] = $this->createActivatedDevice($user);
        $reminder = $this->createProcessedReminder($user);

        $this->getJson('/api/v1/device/reminders', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.attempt', 1);
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/accepted", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->travelTo('2026-12-10 12:02:00 UTC');
        $this->getJson('/api/v1/device/reminders', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attempt', 2);
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/accepted", [], $headers)->assertOk();

        $this->travelTo('2026-12-10 12:04:00 UTC');
        $this->getJson('/api/v1/device/reminders', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attempt', 3);
        $this->putJson("/api/v1/device/reminders/{$reminder->id}/accepted", [], $headers)->assertOk();

        $this->travelTo('2026-12-10 12:06:00 UTC');
        $this->getJson('/api/v1/device/reminders', $headers)->assertOk()->assertJsonCount(0, 'data');

        $this->assertDatabaseHas('device_reminder_deliveries', [
            'reminder_id' => $reminder->id,
            'status' => 'expired',
            'attempt_count' => 3,
            'next_attempt_at' => null,
        ]);
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => $reminder->id,
            'status' => 'delivery_timeout',
        ]);
        $this->assertDatabaseCount('reminder_logs', 7);
        $this->assertDatabaseHas('reminders', ['id' => $reminder->id, 'sent_at' => null]);
    }

    public function test_device_errors_are_validated_and_recorded_for_the_authenticated_owner(): void
    {
        $user = User::factory()->create();
        [$device, , $headers] = $this->createActivatedDevice($user);

        $this->postJson('/api/v1/device/errors', [], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key', 'error_code', 'message']);
        $this->assertDatabaseCount('reminder_logs', 0);

        $errorHeaders = [
            ...$headers,
            'Idempotency-Key' => (string) Str::uuid(),
        ];
        $errorPayload = [
            'error_code' => 'WIFI_DISCONNECTED',
            'message' => 'Network connection was lost.',
            'severity' => 'warning',
            'occurred_at' => '2026-12-10T12:00:00+07:00',
        ];
        $this->postJson('/api/v1/device/errors', $errorPayload, $errorHeaders)
            ->assertCreated()
            ->assertJsonPath('data.status', 'device_error')
            ->assertJsonPath('data.duplicate', false);
        $this->postJson('/api/v1/device/errors', $errorPayload, $errorHeaders)
            ->assertOk()
            ->assertJsonPath('data.duplicate', true);
        $this->postJson('/api/v1/device/errors', [
            ...$errorPayload,
            'message' => 'Changed payload.',
        ], $errorHeaders)->assertConflict();

        $this->assertDatabaseHas('reminder_logs', [
            'user_id' => $user->id,
            'device_id' => $device->id,
            'status' => 'device_error',
            'message' => 'Network connection was lost.',
            'idempotency_key' => $errorHeaders['Idempotency-Key'],
        ]);
        $this->assertDatabaseCount('reminder_logs', 1);
    }

    public function test_credentials_can_be_rotated_and_revoked(): void
    {
        $user = User::factory()->create();
        [$device, $oldToken, $headers] = $this->createActivatedDevice($user);

        $rotation = $this->postJson('/api/v1/device/credentials/rotate', [], $headers)
            ->assertOk();
        $newToken = $rotation->json('access_token');
        $this->assertNotSame($oldToken, $newToken);
        $this->assertSame(hash('sha256', $newToken), $device->fresh()->credential_hash);
        $this->postJson('/api/v1/device/authenticate', [], $headers)->assertUnauthorized();

        $newHeaders = $this->deviceHeaders($device, $newToken);
        $this->postJson('/api/v1/device/authenticate', [], $newHeaders)->assertOk();
        $this->postJson('/api/v1/device/credentials/revoke', [], $newHeaders)
            ->assertOk()
            ->assertJsonPath('data.revoked', true);
        $this->postJson('/api/v1/device/authenticate', [], $newHeaders)->assertUnauthorized();

        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertNull($device->fresh()->activated_at);
    }

    public function test_web_deactivation_revokes_tokens_and_reactivation_requires_new_provisioning(): void
    {
        $user = User::factory()->create();
        [$device, $token, $headers] = $this->createActivatedDevice($user);
        $originalHash = $device->credential_hash;

        $this->actingAs($user)->patch("/devices/{$device->id}/status")->assertRedirect('/devices');
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertNull($device->fresh()->activated_at);
        $this->assertNotSame($originalHash, $device->fresh()->credential_hash);
        $this->postJson('/api/v1/device/authenticate', [], $headers)->assertUnauthorized();

        $this->actingAs($user)->patch("/devices/{$device->id}/status")->assertRedirect('/devices');
        $this->assertNull($device->fresh()->revoked_at);
        $this->assertNull($device->fresh()->activated_at);
        $this->postJson('/api/v1/device/authenticate', [], $headers)->assertUnauthorized();
        $this->assertSame(64, \strlen($token));
    }

    public function test_artisan_provisioning_code_activates_a_website_registered_device(): void
    {
        $user = User::factory()->create();
        $device = $user->devices()->create([
            'name' => 'Moci',
            'device_identifier' => (string) Str::uuid(),
            'credential_hash' => hash('sha256', random_bytes(32)),
        ]);

        Artisan::call('device:provision', ['identifier' => $device->device_identifier]);
        preg_match('/Activation code.*: ([a-f0-9]{64})/', Artisan::output(), $matches);

        $this->assertArrayHasKey(1, $matches);
        $activationCode = $matches[1];
        $this->assertSame(hash('sha256', $activationCode), $device->fresh()->credential_hash);
        $this->assertNotNull($device->fresh()->activation_expires_at);

        $this->postJson('/api/v1/devices/activate', [
            'device_identifier' => $device->device_identifier,
            'activation_code' => $activationCode,
        ])->assertCreated()
            ->assertJsonPath('data.device_identifier', $device->device_identifier);
    }

    public function test_activation_endpoint_is_rate_limited_per_client_ip(): void
    {
        RateLimiter::clear('device-activation:127.0.0.1');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/devices/activate', [
                'device_identifier' => (string) Str::uuid(),
                'activation_code' => bin2hex(random_bytes(32)),
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/devices/activate', [
            'device_identifier' => (string) Str::uuid(),
            'activation_code' => bin2hex(random_bytes(32)),
        ])->assertTooManyRequests();
    }

    /**
     * @return array{Device, string, array<string, string>}
     */
    private function createActivatedDevice(User $user): array
    {
        $token = bin2hex(random_bytes(32));
        $device = $user->devices()->create([
            'name' => 'Moci',
            'device_identifier' => (string) Str::uuid(),
            'credential_hash' => hash('sha256', $token),
            'activated_at' => now('UTC'),
        ]);

        return [$device, $token, $this->deviceHeaders($device, $token)];
    }

    /**
     * @return array<string, string>
     */
    private function deviceHeaders(Device $device, string $token): array
    {
        return [
            'Accept' => 'application/json',
            'X-Device-Identifier' => $device->device_identifier,
            'Authorization' => 'Bearer '.$token,
        ];
    }

    private function createProcessedReminder(
        User $user,
        string $channel = 'device',
        string $status = 'processed',
    ): Reminder {
        $user->reminderSettings()->updateOrCreate([], [
            'enabled' => true,
            'device_channel_enabled' => true,
            'timezone' => 'Asia/Jakarta',
        ]);
        $task = $user->tasks()->create([
            'title' => 'Exam preparation',
            'due_date' => '2026-12-20',
            'due_time' => '09:30:00',
        ]);

        return $user->reminders()->create([
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10 10:00:00',
            'channel' => $channel,
            'status' => $status,
            'enabled' => true,
            'processed_at' => $status === 'processed' ? now('UTC') : null,
        ]);
    }
}
