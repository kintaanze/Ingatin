<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateReminderSettingsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ReminderSettingsController extends Controller
{
    public function update(UpdateReminderSettingsRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $settings = $user->reminderSettings()->firstOrNew();
        $settings->user_id = $user->id;

        Gate::authorize('update', $settings);

        $settings->fill($request->validated());
        $settings->save();

        return to_route('reminders.settings')->with('success', 'Pengaturan pengingat berhasil disimpan.');
    }
}
