<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnnouncementController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['student', 'employer', 'household'], true), 403);
        return response()->json(['announcements' => Announcement::orderByDesc('id')->limit(100)->get()
            ->map(fn ($item) => [
                'id' => 'announcement_'.$item->id, 'type' => 'announcement',
                'title' => $item->title, 'message' => $item->message, 'category' => $item->category,
                'timestampMs' => $item->created_at->getTimestampMs(), 'read' => false,
            ])])->header('Cache-Control', 'no-store, private');
    }

    public function device(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['student', 'employer', 'household'], true), 403);
        $data = $request->validate(['token' => ['required', 'string', 'max:255', 'regex:/^(ExponentPushToken|ExpoPushToken)\[[A-Za-z0-9_-]+\]$/']]);
        if ($request->isMethod('delete')) {
            DB::table('push_devices')->where('user_id', $request->user()->id)->where('token', $data['token'])->delete();
        } else {
            // A device changing accounts must stop receiving the previous account's alerts.
            DB::table('push_devices')->upsert([[
                'user_id' => $request->user()->id, 'token' => $data['token'], 'created_at' => now(), 'updated_at' => now(),
            ]], ['token'], ['user_id', 'updated_at']);
        }
        return response()->json(['status' => 'success']);
    }
}
