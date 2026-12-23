<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $identifier = $request->header('X-Device-Identifier');
        $token = $request->bearerToken();

        if (! is_string($identifier) || ! is_string($token)) {
            return response()->json(['message' => 'Device authentication failed.'], 401);
        }

        $device = Device::query()
            ->where('device_identifier', $identifier)
            ->whereNull('revoked_at')
            ->whereNotNull('activated_at')
            ->first();

        if ($device === null || ! hash_equals($device->credential_hash, hash('sha256', $token))) {
            return response()->json(['message' => 'Device authentication failed.'], 401);
        }

        $device->forceFill([
            'last_seen_at' => now('UTC'),
            'last_ip_address' => $request->ip(),
        ])->save();

        $request->attributes->set('authenticated_device', $device);

        return $next($request);
    }
}
