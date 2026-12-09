<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class ApplicationChanged implements ShouldBroadcastNow
{
    public function __construct(
        public readonly int $applicationId,
        public readonly int $jobId,
        private readonly array $recipientIds,
    ) {}

    public function broadcastOn(): array
    {
        return array_map(fn ($id) => new PrivateChannel('application-updates.'.$id), $this->recipientIds);
    }

    public function broadcastConnections(): array
    {
        return ['reverb'];
    }

    public function broadcastAs(): string
    {
        return 'application.changed';
    }

    public function broadcastWith(): array
    {
        // The API remains responsible for authorizing and returning actual records.
        return ['application_id' => $this->applicationId, 'job_id' => $this->jobId];
    }
}
