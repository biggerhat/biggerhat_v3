<?php

namespace Database\Factories\Concerns;

use App\Enums\ReleaseStatusEnum;

/** States for the models that use {@see \App\Models\Concerns\HasReleaseStatus}. */
trait HasReleaseStatusStates
{
    public function released(): static
    {
        return $this->state(['release_status' => ReleaseStatusEnum::Released, 'released_at' => now()]);
    }

    public function spoiler(): static
    {
        return $this->state(['release_status' => ReleaseStatusEnum::Spoiler, 'released_at' => null]);
    }

    public function beta(): static
    {
        return $this->state(['release_status' => ReleaseStatusEnum::Beta, 'released_at' => null]);
    }
}
