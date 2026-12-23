<?php

namespace App\Console\Commands;

use App\Models\Device;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('device:provision {identifier}')]
#[Description('Issue a one-time activation code for a registered device')]
class ProvisionDevice extends Command
{
    public function handle(): int
    {
        $device = Device::query()
            ->where('device_identifier', $this->argument('identifier'))
            ->first();

        if ($device === null) {
            $this->error('No device matches that identifier.');

            return self::FAILURE;
        }

        if ($device->revoked_at !== null) {
            $this->error('Reactivate the device in the website before provisioning it.');

            return self::FAILURE;
        }

        $activationCode = bin2hex(random_bytes(32));

        $device->update([
            'credential_hash' => hash('sha256', $activationCode),
            'activated_at' => null,
            'activation_expires_at' => now('UTC')->addMinutes(10),
        ]);

        $this->line("Device identifier: {$device->device_identifier}");
        $this->line('Activation code (shown once; valid for 10 minutes): '.$activationCode);

        return self::SUCCESS;
    }
}
