<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendAnnouncementPush;
use App\Models\Announcement;
use App\Services\NoticeUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    public function index()
    {
        return view('admin.announcements', [
            'announcements' => Announcement::orderByDesc('id')->paginate(10),
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function history()
    {
        return response()->json(['html' => view('admin.partials.announcement-history', [
            'announcements' => Announcement::orderByDesc('id')->paginate(10)->withPath(route('admin.announcements')),
        ])->render()])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'category' => ['required', Rule::in(['General announcement', 'Service update', 'Maintenance advisory'])],
            'title' => ['required', 'string', 'max:100', 'regex:/\S/u'],
            'message' => ['required', 'string', 'max:1000', 'regex:/\S/u'],
        ]);
        $data['title'] = trim($data['title']);
        $data['message'] = trim($data['message']);
        $data['admin_id'] = $request->user('admin')->id;
        [$announcement, $created] = DB::transaction(function () use ($data) {
            $announcement = Announcement::firstOrCreate(['request_key' => $data['request_key']], $data);
            abort_unless((int) $announcement->admin_id === (int) $data['admin_id']
                && $announcement->title === $data['title'] && $announcement->message === $data['message']
                && $announcement->category === $data['category'], 409, 'This publish request was already used. Refresh and try again.');
            if ($announcement->wasRecentlyCreated) {
                // A durable queue job is committed with the announcement, avoiding lost fanout.
                SendAnnouncementPush::dispatch($announcement->id)->onConnection('database')->onQueue('announcements')->beforeCommit();
            }
            return [$announcement, $announcement->wasRecentlyCreated];
        });
        if ($created) app(NoticeUpdates::class)->publish('announcements');
        return to_route('admin.announcements')->with('success', $created
            ? 'Announcement published to all users. Device alerts are queued for users with notifications enabled.'
            : 'This announcement has already been published.');
    }
}
