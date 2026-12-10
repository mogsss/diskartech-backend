<?php

namespace App\Observers;

use App\Models\Report;
use App\Services\NoticeUpdates;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class ReportNoticeObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(Report $report): void { app(NoticeUpdates::class)->publish('reports'); }
    public function deleted(Report $report): void { app(NoticeUpdates::class)->publish('reports'); }
}
