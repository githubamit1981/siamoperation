<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Stamps a compliance flag with the date it took effect and the user who set it.
 * Applies whenever the status changes, from any screen; the note is free text.
 */
trait TracksSanctionStatus
{
    public function initializeTracksSanctionStatus(): void
    {
        $this->mergeCasts(['sanction_effective_from' => 'date']);
    }

    public static function bootTracksSanctionStatus(): void
    {
        static::saving(function (Model $model) {
            $changed = $model->exists ? $model->isDirty('sanction_status') : ($model->sanction_status ?? 'clear') !== 'clear';

            if (! $changed) {
                return;
            }

            $model->sanction_effective_from = now()->toDateString();
            $model->sanction_set_by = Auth::id();
        });
    }
}
