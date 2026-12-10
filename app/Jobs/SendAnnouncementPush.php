<?php

namespace App\Jobs;

use App\Models\Announcement;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendAnnouncementPush implements ShouldQueue
{
    use Queueable;
    public int $tries = 3;
    public int $timeout = 60;
    public int $backoff = 30;
    public function __construct(public readonly int $announcementId, public int $afterDeviceId = 0) {}

    public function handle(): void
    {
        $announcement = Announcement::find($this->announcementId);
        if (!$announcement) return;
        $devices = DB::table('push_devices')->join('users', 'users.id', '=', 'push_devices.user_id')
            ->whereIn('users.role', ['student', 'employer', 'household'])
            ->where('push_devices.id', '>', $this->afterDeviceId)
            ->where('push_devices.created_at', '<=', $announcement->created_at)
            ->orderBy('push_devices.id')->limit(100)->get(['push_devices.id', 'push_devices.token']);
        if ($devices->isEmpty()) return;
        $messages = $devices->map(fn ($device) => [
            'to' => $device->token, 'title' => $announcement->title, 'body' => $announcement->message,
            'sound' => 'default', 'channelId' => 'default',
            'data' => ['type' => 'announcement', 'url' => '/notifications', 'announcement_id' => $announcement->id],
        ])->all();
        $response = Http::acceptJson()->timeout(20)->post('https://exp.host/--/api/v2/push/send', $messages)->throw();
        $tickets = $response->json('data');
        if (!is_array($tickets) || count($tickets) !== $devices->count()) {
            throw new \RuntimeException('Expo did not return a ticket for each announcement device.');
        }
        foreach ($tickets as $index => $ticket) {
            if (($ticket['status'] ?? '') === 'error') {
                Log::warning('Announcement push rejected.', ['announcement_id' => $announcement->id, 'error' => $ticket['details']['error'] ?? 'unknown']);
                if (($ticket['details']['error'] ?? '') === 'DeviceNotRegistered' && isset($devices[$index])) {
                    DB::table('push_devices')->where('id', $devices[$index]->id)->where('token', $devices[$index]->token)->delete();
                }
            }
        }
        if ($devices->count() === 100) self::dispatch($this->announcementId, (int) $devices->last()->id)->onConnection('database')->onQueue('announcements');
    }
}
