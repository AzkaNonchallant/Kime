<?php

namespace App\Policies;

use App\Models\AppNotification;
use App\Models\User;

class AppNotificationPolicy
{
    public function view(User $user, AppNotification $notification): bool
    {
        return $notification->user_id === $user->id;
    }

    public function delete(User $user, AppNotification $notification): bool
    {
        return $notification->user_id === $user->id;
    }
}
