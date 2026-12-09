<?php

namespace App\Observers;

use App\Models\JobApplication;
use App\Services\ApplicationUpdates;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class JobApplicationObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(JobApplication $application): void
    {
        app(ApplicationUpdates::class)->publish($application);
    }

    public function deleted(JobApplication $application): void
    {
        app(ApplicationUpdates::class)->publish($application);
    }
}
