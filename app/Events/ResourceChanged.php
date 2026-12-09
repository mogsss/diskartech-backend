<?php
namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class ResourceChanged implements ShouldBroadcastNow
{
    public function __construct(private readonly string $topic, private readonly array $recipientIds = [], private readonly bool $jobFeed = false) {}
    public function broadcastConnections(): array { return ['reverb']; }
    public function broadcastAs(): string { return 'resource.changed'; }
    public function broadcastWith(): array { return ['topic' => $this->topic]; }
    public function broadcastOn(): array
    {
        $channels = array_map(fn ($id) => new PrivateChannel('application-updates.'.$id), $this->recipientIds);
        if ($this->jobFeed) $channels[] = new PrivateChannel('job-feed');
        return $channels;
    }
}
