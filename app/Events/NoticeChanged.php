<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class NoticeChanged implements ShouldBroadcastNow
{
    public function __construct(public readonly string $topic) {}
    public function broadcastConnections(): array { return ['reverb']; }
    public function broadcastAs(): string { return 'notice.changed'; }
    public function broadcastWith(): array { return ['topic' => $this->topic]; }
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('admin-updates')];
        if ($this->topic === 'announcements') $channels[] = new PrivateChannel('announcements');
        return $channels;
    }
}
