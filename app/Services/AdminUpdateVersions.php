<?php
namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AdminUpdateVersions
{
    public const TOPICS = ['jobs', 'users', 'verification', 'applications', 'reviews', 'reports', 'announcements'];

    public function snapshot(): array
    {
        $keys = array_combine(self::TOPICS, array_map(fn ($topic) => 'admin-update-version:'.$topic, self::TOPICS));
        $stored = Cache::many(array_values($keys));
        $versions = [];
        foreach ($keys as $topic => $key) $versions[$topic] = $stored[$key] ?? '0';
        return $versions;
    }

    public function changed(string $topic): void
    {
        if (in_array($topic, self::TOPICS, true)) Cache::forever('admin-update-version:'.$topic, (string) Str::uuid());
    }
}
