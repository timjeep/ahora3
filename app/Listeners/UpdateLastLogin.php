<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Log;

class UpdateLastLogin
{
    /**
     * Handle the event.
     */
    public function handle(Login $event): void
    {
        try {
            $user = $event->user;

            // Update lastlogin_at without triggering updated_at
            $user->timestamps = false;
            $user->lastlogin_at = now();
            $user->save();

            Log::info('User login tracked', [
                'user_id' => $user->id,
                'email' => $user->email,
                'login_at' => $user->lastlogin_at,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update lastlogin_at', [
                'user_id' => $event->user->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
