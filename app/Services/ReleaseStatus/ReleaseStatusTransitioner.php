<?php

namespace App\Services\ReleaseStatus;

use App\Enums\ReleaseStatusEnum;
use App\Events\ReleaseStatusChanged;
use App\Models\Contracts\ReleaseStatusContent;
use App\Models\User;
use App\Support\ReleaseStatus\ReleaseContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The one place a release status changes. Forward moves (Beta to Spoiler or Released, Spoiler to Released) are allowed; the only way back
 * is a super admin withdrawing a Released item to Beta with a note. Each change locks the row, re-checks the status after the lock (the
 * early check in the controller is a UX guard, not a concurrency guard), writes an activity-log entry and fires {@see ReleaseStatusChanged}.
 */
class ReleaseStatusTransitioner
{
    public function change(string $type, int|string $id, ReleaseStatusEnum $to, User $actor, ?string $note = null): ReleaseChange
    {
        $change = null;

        DB::transaction(function () use ($type, $id, $to, $actor, $note, &$change) {
            $locked = ReleaseContent::query($type)->lockForUpdate()->find($id);
            if (! $locked instanceof ReleaseStatusContent) {
                $change = new ReleaseChange(ReleaseChange::MISSING, null, null, $to, 'It no longer exists.');

                return;
            }

            $from = $locked->releaseStatus();
            if ($from === $to) {
                $change = new ReleaseChange(ReleaseChange::UNCHANGED, $locked, $from, $to);

                return;
            }

            $withdraw = $from->canWithdrawTo($to);
            if ($withdraw) {
                if (! $actor->hasRole('super_admin')) {
                    $change = new ReleaseChange(ReleaseChange::REJECTED, $locked, $from, $to, 'Only a super admin can withdraw a released item.');

                    return;
                }
                if (blank($note)) {
                    $change = new ReleaseChange(ReleaseChange::REJECTED, $locked, $from, $to, 'Say why it is being withdrawn.');

                    return;
                }
            } elseif (! $from->canTransitionTo($to)) {
                $change = new ReleaseChange(ReleaseChange::REJECTED, $locked, $from, $to, "{$from->label()} cannot move to {$to->label()}.");

                return;
            }

            $locked->applyReleaseStatus($to);

            activity('release_status')
                ->performedOn($locked)
                ->causedBy($actor)
                ->withProperties(['from' => $from->value, 'to' => $to->value, 'note' => $note, 'withdraw' => $withdraw])
                ->log('release_status_changed');

            $change = new ReleaseChange(ReleaseChange::CHANGED, $locked, $from, $to);
        });

        if ($change->changed()) {
            ReleaseStatusChanged::dispatch($change->model, $change->from, $to);
        }

        return $change;
    }
}
