<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActivateDeviceRequest;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DeviceActivationController extends Controller
{
    public function store(ActivateDeviceRequest $request): JsonResponse
    {
        $data = $request->validated();

        $activation = DB::transaction(function () use ($data): ?array {
            $device = Device::query()
                ->where('device_identifier', $data['device_identifier'])
                ->lockForUpdate()
                ->first();

            if (
                $device === null
                || $device->revoked_at !== null
                || $device->activated_at !== null
                || $device->activation_expires_at === null
                || $device->activation_expires_at->isPast()
                || ! hash_equals($device->credential_hash, hash('sha256', $data['activation_code']))
            ) {
                return null;
            }

            $accessToken = bin2hex(random_bytes(32));
            $activatedAt = now('UTC');

            $device->update([
                'credential_hash' => hash('sha256', $accessToken),
                'activated_at' => $activatedAt,
                'activation_expires_at' => null,
            ]);

            return [
                'device' => $device,
                'access_token' => $accessToken,
            ];
        });

        if ($activation === null) {
            return response()->json(['message' => 'Device activation failed.'], 401);
        }

        /** @var Device $device */
        $device = $activation['device'];

        return response()->json([
            'data' => [
                'device_identifier' => $device->device_identifier,
                'name' => $device->name,
                'activated_at' => $device->activated_at?->toIso8601String(),
            ],
            'token_type' => 'Bearer',
            'access_token' => $activation['access_token'],
        ], 201);
    }
}
