<?php
namespace App\Observers;

use App\Models\Review;
use App\Services\ApplicationUpdates;
use App\Services\ResourceUpdates;
use App\Services\NoticeUpdates;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class ReviewRealtimeObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(Review $review): void { $this->publish($review); }
    public function deleted(Review $review): void { $this->publish($review); }
    private function publish(Review $review): void
    {
        if (!config('broadcasting.application_updates')) return;
        app(ResourceUpdates::class)->publish('profile', [(int) $review->reviewer_id, (int) $review->reviewee_id]);
        if ($application = $review->application()->first()) app(ApplicationUpdates::class)->publish($application);
        app(NoticeUpdates::class)->publish('reviews');
    }
}
