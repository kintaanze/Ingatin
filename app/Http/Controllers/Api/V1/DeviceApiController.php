<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportDeviceErrorRequest;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceApiController extends Controller
{
    public function authenticate(Request $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        return response()->json([
            'authenticated' => true,
            'data' => [
                'device_identifier' => $device->device_identifier,
                'name' => $device->name,
                'activated_at' => $device->activated_at?->toIso8601String(),
            ],
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        return response()->json([
            'data' => [
                'status' => 'online',
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'server_time_utc' => now('UTC')->toIso8601String(),
            ],
        ]);
    }

    public function rotateCredential(Request $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);
        $accessToken = bin2hex(random_bytes(32));

        $device->update([
            'credential_hash' => hash('sha256', $accessToken),
        ]);

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $accessToken,
            'rotated_at' => now('UTC')->toIso8601String(),
        ]);
    }

    public function revokeCredential(Request $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        $device->update([
            'credential_hash' => hash('sha256', random_bytes(32)),
            'activated_at' => null,
            'activation_expires_at' => null,
            'revoked_at' => now('UTC'),
        ]);

        return response()->json([
            'data' => [
                'revoked' => true,
                'revoked_at' => $device->revoked_at?->toIso8601String(),
            ],
        ]);
    }

    public function reportError(ReportDeviceErrorRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);
        $data = $request->validated();
        $requestFingerprint = hash('sha256', json_encode([
            'error_code' => $data['error_code'],
            'message' => $data['message'],
            'severity' => $data['severity'] ?? 'error',
            'occurred_at' => $data['occurred_at'] ?? null,
        ], JSON_THROW_ON_ERROR));

        $result = DB::transaction(function () use ($data, $device, $requestFingerprint): array {
            Device::query()->whereKey($device->id)->lockForUpdate()->firstOrFail();

            $existingLog = $device->user->reminderLogs()
                ->where('device_id', $device->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existingLog !== null) {
                $isSameRequest = hash_equals(
                    $existingLog->metadata['request_fingerprint'] ?? '',
                    $requestFingerprint,
                );

                return [
                    'log' => $existingLog,
                    'duplicate' => $isSameRequest,
                    'conflict' => ! $isSameRequest,
                ];
            }

            $log = $device->user->reminderLogs()->create([
                'device_id' => $device->id,
                'idempotency_key' => $data['idempotency_key'],
                'channel' => 'device',
                'status' => 'device_error',
                'attempted_at' => now('UTC'),
                'message' => $data['message'],
                'metadata' => [
                    'error_code' => $data['error_code'],
                    'severity' => $data['severity'] ?? 'error',
                    'device_occurred_at' => $data['occurred_at'] ?? null,
                    'request_fingerprint' => $requestFingerprint,
                ],
            ]);

            return ['log' => $log, 'duplicate' => false, 'conflict' => false];
        });

        if ($result['conflict']) {
            return response()->json(['message' => 'Idempotency-Key was already used for a different error.'], 409);
        }

        $log = $result['log'];

        return response()->json([
            'data' => [
                'log_id' => $log->id,
                'status' => $log->status,
                'recorded_at' => $log->attempted_at->toIso8601String(),
                'duplicate' => $result['duplicate'],
            ],
        ], $result['duplicate'] ? 200 : 201);
    }

    private function authenticatedDevice(Request $request): Device
    {
        $device = $request->attributes->get('authenticated_device');

        abort_unless($device instanceof Device, 401);

        return $device;
    }
}
