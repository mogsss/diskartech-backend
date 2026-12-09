<?php
namespace App\Observers;

use App\Models\Jobs;
use App\Models\User;
use App\Services\ResourceUpdates;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;

class RealtimeResourceObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(Model $model): void { $this->publish($model); }
    public function deleted(Model $model): void { $this->publish($model); }
    private function publish(Model $model): void
    {
        if ($model instanceof Jobs) {
            // Feed invalidations contain no private listing IDs or draft contents.
            app(ResourceUpdates::class)->publish('jobs', [(int) $model->user_id], true);
        } else {
            app(ResourceUpdates::class)->publish('profile', [(int) ($model instanceof User ? $model->id : $model->user_id)]);
        }
    }
}
