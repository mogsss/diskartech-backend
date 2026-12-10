<?php

namespace Tests\Feature;

use App\Events\NoticeChanged;
use App\Jobs\SendAnnouncementPush;
use App\Models\Admin;
use App\Models\Announcement;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array',
            'broadcasting.application_updates' => true, 'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret', 'broadcasting.connections.reverb.app_id' => 'test']);
        (require database_path('migrations/2026_08_14_092718_create_admins_table.php'))->up();
        (require database_path('migrations/2026_10_11_180000_add_active_session_to_admins_table.php'))->up();
        (require database_path('migrations/0001_01_01_000002_create_jobs_table.php'))->up();
        (require database_path('migrations/2026_12_10_120000_create_announcements_and_push_devices.php'))->up();
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('role'); });
        Schema::create('reports', function (Blueprint $t) { $t->id(); $t->string('subject'); $t->timestamps(); });
        Event::fake([NoticeChanged::class]);
        Http::preventStrayRequests();
    }

    private function admin(): Admin
    {
        $admin = Admin::create(['name' => 'Test admin', 'email' => 'admin@example.test', 'password' => 'Example-password1!']);
        $this->actingAs($admin, 'admin');
        return $admin;
    }
    private function mobile(string $role = 'student', int $id = 1): void
    {
        $user = new User; $user->id = $id; $user->role = $role; Sanctum::actingAs($user);
    }
    private function payload(): array
    {
        return ['request_key' => (string) Str::uuid(), 'title' => 'Service advisory',
            'message' => 'Maintenance on Sunday at 10 AM PHT.', 'category' => 'Maintenance advisory'];
    }

    public function test_only_admins_can_publish_and_required_fields_are_validated(): void
    {
        $this->postJson('/admin/announcements', $this->payload())->assertUnauthorized();
        $this->mobile();
        $this->postJson('/admin/announcements', $this->payload())->assertUnauthorized();
        $this->admin();
        $this->postJson('/admin/announcements', ['title' => ' ', 'message' => str_repeat('a', 1001), 'category' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors(['request_key', 'title', 'message', 'category']);
        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_publish_is_persistent_idempotent_and_queues_one_delivery(): void
    {
        $this->admin(); $payload = $this->payload();
        $this->post('/admin/announcements', $payload)->assertRedirect(route('admin.announcements'));
        $this->post('/admin/announcements', $payload)->assertRedirect(route('admin.announcements'));
        $this->assertDatabaseCount('announcements', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('announcements', ['title' => $payload['title'], 'message' => $payload['message']]);
        Event::assertDispatchedTimes(NoticeChanged::class, 1);
        $this->postJson('/admin/announcements', [...$payload, 'message' => 'Different content'])->assertConflict();
        $this->get('/admin/announcements')->assertOk()->assertSee($payload['title']);
    }

    public function test_all_mobile_roles_receive_the_saved_feed_without_admin_metadata(): void
    {
        Announcement::create([...$this->payload(), 'admin_id' => 9]);
        $this->getJson('/api/announcements')->assertUnauthorized();
        foreach (['student', 'employer', 'household'] as $role) {
            $this->mobile($role);
            $this->getJson('/api/announcements')->assertOk()->assertJsonCount(1, 'announcements')
                ->assertJsonPath('announcements.0.id', 'announcement_1')->assertJsonPath('announcements.0.read', false)
                ->assertJsonMissingPath('announcements.0.admin_id')->assertJsonMissingPath('announcements.0.request_key');
        }
        $this->mobile('deleted'); $this->getJson('/api/announcements')->assertForbidden();
    }

    public function test_private_channel_permissions_separate_admin_and_mobile_users(): void
    {
        $payload = ['socket_id' => '123.456', 'channel_name' => 'private-announcements'];
        foreach (['student', 'employer', 'household'] as $role) {
            $this->mobile($role);
            $this->postJson('/api/broadcasting/auth', $payload)->assertOk()
                ->assertJsonPath('auth', 'test-key:'.hash_hmac('sha256', '123.456:private-announcements', 'test-secret'));
            $this->postJson('/api/broadcasting/auth', [...$payload, 'channel_name' => 'private-admin-updates'])->assertUnprocessable();
            $this->postJson('/admin/broadcasting/auth', [...$payload, 'channel_name' => 'private-admin-updates'])->assertUnauthorized();
        }
        $this->admin();
        $this->postJson('/admin/broadcasting/auth', [...$payload, 'channel_name' => 'private-admin-updates'])->assertOk();
        $this->postJson('/admin/broadcasting/auth', $payload)->assertUnprocessable();
        config(['broadcasting.application_updates' => false]);
        $this->postJson('/admin/broadcasting/auth', [...$payload, 'channel_name' => 'private-admin-updates'])->assertForbidden();
    }

    public function test_history_escapes_user_text_and_keeps_navigation_on_the_page(): void
    {
        $this->admin();
        for ($i = 0; $i < 11; $i++) Announcement::create([...$this->payload(), 'title' => '<script>alert(1)</script>', 'admin_id' => 1]);
        $response = $this->getJson('/admin/announcements/history')->assertOk();
        $this->assertStringContainsString('&lt;script&gt;', $response->json('html'));
        $this->assertStringNotContainsString('<script>alert', $response->json('html'));
        $this->assertStringContainsString('/admin/announcements?page=2', $response->json('html'));
        $this->assertStringNotContainsString('/history?page=', $response->json('html'));
    }

    public function test_report_events_are_sent_only_after_commit_and_never_include_report_contents(): void
    {
        DB::beginTransaction(); Report::create(['subject' => 'Private issue']);
        Event::assertNotDispatched(NoticeChanged::class); DB::rollBack();
        Event::assertNotDispatched(NoticeChanged::class);
        DB::transaction(fn () => Report::create(['subject' => 'Private issue']));
        Event::assertDispatched(NoticeChanged::class, function ($event) {
            $this->assertSame(['topic' => 'reports'], $event->broadcastWith());
            $this->assertSame(['private-admin-updates'], array_map(fn ($channel) => $channel->name, $event->broadcastOn()));
            return true;
        });
        $event = new NoticeChanged('announcements');
        $this->assertSame(['private-admin-updates', 'private-announcements'], array_map(fn ($c) => $c->name, $event->broadcastOn()));
    }

    public function test_device_registration_transfers_ownership_and_cannot_remove_another_users_device(): void
    {
        $token = 'ExponentPushToken[test-device]';
        $this->mobile('student', 1); $this->postJson('/api/push-devices', ['token' => $token])->assertOk();
        $this->mobile('employer', 2); $this->postJson('/api/push-devices', ['token' => $token])->assertOk();
        $this->assertDatabaseCount('push_devices', 1); $this->assertDatabaseHas('push_devices', ['user_id' => 2]);
        $this->mobile('student', 1); $this->deleteJson('/api/push-devices', ['token' => $token])->assertOk();
        $this->assertDatabaseCount('push_devices', 1);
        $this->mobile('employer', 2); $this->deleteJson('/api/push-devices', ['token' => $token])->assertOk();
        $this->assertDatabaseCount('push_devices', 0);
        $this->postJson('/api/push-devices', ['token' => 'bad'])->assertUnprocessable();
    }

    public function test_push_uses_registered_devices_excludes_deleted_users_and_prunes_invalid_tokens(): void
    {
        DB::table('users')->insert([['id' => 1, 'role' => 'student'], ['id' => 2, 'role' => 'deleted']]);
        DB::table('push_devices')->insert([
            ['user_id' => 1, 'token' => 'ExponentPushToken[good]', 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => 2, 'token' => 'ExponentPushToken[deleted]', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $announcement = Announcement::create([...$this->payload(), 'admin_id' => 1]);
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]])]);
        (new SendAnnouncementPush($announcement->id))->handle();
        Http::assertSent(fn ($request) => count($request->data()) === 1 && $request[0]['to'] === 'ExponentPushToken[good]'
            && $request[0]['data']['url'] === '/notifications');
        $this->assertDatabaseMissing('push_devices', ['token' => 'ExponentPushToken[good]']);
    }

    public function test_a_failed_push_request_stays_retryable_and_does_not_remove_saved_content(): void
    {
        DB::table('users')->insert(['id' => 1, 'role' => 'student']);
        DB::table('push_devices')->insert(['user_id' => 1, 'token' => 'ExponentPushToken[test]', 'created_at' => now(), 'updated_at' => now()]);
        $announcement = Announcement::create([...$this->payload(), 'admin_id' => 1]);
        Http::fake(['exp.host/*' => Http::response(['errors' => [['message' => 'Unavailable']]])]);
        try { (new SendAnnouncementPush($announcement->id))->handle(); $this->fail('Missing Expo tickets must fail the job for retry.'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('ticket', $error->getMessage()); }
        $this->assertDatabaseCount('announcements', 1); $this->assertDatabaseCount('push_devices', 1);
    }
}
