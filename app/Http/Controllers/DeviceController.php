<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDeviceRequest;
use App\Http\Requests\UpdateDeviceRequest;
use App\Models\Device;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DeviceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('viewAny', Device::class);

        return Inertia::render('Devices', [
            'devices' => $user->devices()
                ->orderByDesc('created_at')
                ->get(['id', 'name', 'device_identifier', 'type', 'last_seen_at', 'last_ip_address', 'revoked_at'])
                ->map(fn (Device $device): array => [
                    'id' => $device->id,
                    'name' => $device->name,
                    'device_identifier' => $device->device_identifier,
                    'type' => $device->type,
                    'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                    'last_ip_address' => $device->last_ip_address,
                    'revoked_at' => $device->revoked_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(StoreDeviceRequest $request): RedirectResponse
    {
        Gate::authorize('create', Device::class);

        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        $user->devices()->create([
            'name' => $data['name'],
            'type' => $data['type'] ?? null,
            'device_identifier' => (string) Str::uuid(),
            'credential_hash' => hash('sha256', random_bytes(32)),
        ]);

        return to_route('devices.index')->with('success', 'Perangkat berhasil didaftarkan. Identitas perangkat tersedia di halaman ini; komunikasi perangkat belum aktif.');
    }

    public function update(UpdateDeviceRequest $request, string $device): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $device = $user->devices()->findOrFail($device);
        Gate::authorize('update', $device);

        $device->update($request->validated());

        return to_route('devices.index')->with('success', 'Informasi perangkat berhasil diperbarui.');
    }

    public function updateStatus(Request $request, string $device): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $device = $user->devices()->findOrFail($device);
        Gate::authorize('update', $device);

        $isRevoked = $device->revoked_at !== null;
        $device->update($isRevoked
            ? ['revoked_at' => null]
            : [
                'revoked_at' => now('UTC'),
                'credential_hash' => hash('sha256', random_bytes(32)),
                'activated_at' => null,
                'activation_expires_at' => null,
            ]);

        return to_route('devices.index')->with(
            'success',
            $isRevoked
                ? 'Perangkat diaktifkan kembali. Buat kode aktivasi baru di server sebelum perangkat terhubung.'
                : 'Perangkat dinonaktifkan dan credential lama telah dicabut.',
        );
    }
}
