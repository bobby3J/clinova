<?php

namespace App\Domain\Admin\Actions;

use App\Domain\Shared\Enums\Track;
use App\Domain\Shared\Events\AdminActionPerformed;
use App\Domain\Users\Models\User;
use App\Support\Actions\Action;

class UpdateUserTrackAction extends Action
{
    public function handle(User $admin, User $target, ?string $track, ?string $level): User
    {
        $target->update(['track' => $track, 'level' => $level]);

        $description = $track
            ? "Set {$target->name}'s track to ".Track::from($track)->label().($level ? " (Level {$level})" : '')
            : "Cleared {$target->name}'s track";

        event(new AdminActionPerformed(
            admin: $admin,
            action: 'updated_user_track',
            subject: $target,
            description: $description,
        ));

        return $target;
    }
}
