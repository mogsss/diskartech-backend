<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ResourceUpdateVersions
{
    public function changed(string $topic, array $recipients, bool $jobFeed = false): void
    {
        $version = (string) Str::uuid();
        foreach ($recipients as $id) Cache::forever('resource-update-version:'.$id.':'.$topic, $version);
        if ($jobFeed) Cache::forever('resource-update-version:job-feed', $version);
    }

    public function snapshot(User $user): array
    {
        $keys = [];
        foreach (['jobs', 'profile', 'applications'] as $topic) {
            $key = $topic === 'jobs' && $user->role === 'student' ? 'resource-update-version:job-feed'
                : 'resource-update-version:'.$user->id.':'.$topic;
            $keys[$topic] = $key;
        }
        $keys['announcements'] = 'admin-update-version:announcements';
        $stored = Cache::many(array_values($keys));
        $versions = [];
        foreach ($keys as $topic => $key) $versions[$topic] = $stored[$key] ?? '0';
        return $versions;
    }
}
