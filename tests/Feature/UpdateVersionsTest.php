<?php
namespace Tests\Feature;

use App\Events\NoticeChanged;
use App\Http\Middleware\CaptureAdminUpdates;
use App\Models\Admin;
use App\Models\User;
use App\Services\AdminUpdateVersions;
use App\Services\NoticeUpdates;
use App\Services\ResourceUpdateVersions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UpdateVersionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'broadcasting.application_updates' => true,
            'app.key' => 'base64:'.base64_encode(str_repeat('v', 32))]);
        Cache::flush();
    }
    private function user(int $id, string $role): User
    {
        $user = new User; $user->id = $id; $user->role = $role; return $user;
    }
    public function test_change_checks_require_authentication_and_are_not_public(): void
    {
        $this->getJson('/api/realtime/versions')->assertUnauthorized();
        $this->getJson('/admin/realtime/versions')->assertUnauthorized();
    }
    public function test_admin_versions_stay_stable_until_the_matching_topic_changes(): void
    {
        Event::fake([NoticeChanged::class]);
        $service = app(AdminUpdateVersions::class);
        $initial = $service->snapshot();
        $this->assertSame($initial, $service->snapshot());
        app(NoticeUpdates::class)->publish('users');
        $current = $service->snapshot();
        $this->assertNotSame($initial['users'], $current['users']);
        $this->assertSame($initial['jobs'], $current['jobs']);
        $this->assertSame($current, $service->snapshot());
    }
    public function test_a_failed_socket_publish_still_records_a_version_for_reconnect(): void
    {
        Broadcast::shouldReceive('queue')->once()->andThrow(new \RuntimeException('Offline'));
        $before = app(AdminUpdateVersions::class)->snapshot()['reports'];
        app(NoticeUpdates::class)->publish('reports');
        $this->assertNotSame($before, app(AdminUpdateVersions::class)->snapshot()['reports']);
    }
    public function test_a_cache_failure_does_not_block_the_live_event(): void
    {
        Event::fake([NoticeChanged::class]);
        Cache::shouldReceive('forever')->once()->andThrow(new \RuntimeException('Unavailable'));
        app(NoticeUpdates::class)->publish('reports');
        Event::assertDispatched(NoticeChanged::class);
    }
    public function test_page_baseline_is_captured_before_controller_data_is_read(): void
    {
        $before = app(AdminUpdateVersions::class)->snapshot();
        $request = Request::create('/admin/users');
        (new CaptureAdminUpdates)->handle($request, function ($request) use ($before) {
            $this->assertSame($before, $request->attributes->get('admin_update_versions'));
            app(AdminUpdateVersions::class)->changed('users');
            return response('OK');
        });
        $this->assertNotSame($before, app(AdminUpdateVersions::class)->snapshot());
    }
    public function test_mobile_versions_are_private_and_the_shared_feed_is_student_only(): void
    {
        $service = app(ResourceUpdateVersions::class);
        $service->changed('jobs', [8], true);
        $service->changed('profile', [8]);
        $service->changed('applications', [8, 9]);
        foreach (['student', 'household', 'employer'] as $role) {
            Sanctum::actingAs($this->user(9, $role));
            $response = $this->getJson('/api/realtime/versions')->assertOk()->assertJsonPath('enabled', true)
                ->assertJsonPath('versions.profile', '0');
            $this->assertNotSame('0', $response->json('versions.applications'));
            $this->assertSame($role !== 'student', $response->json('versions.jobs') === '0');
        }
        Sanctum::actingAs($this->user(7, 'employer'));
        $this->getJson('/api/realtime/versions')->assertOk()->assertJsonPath('versions.applications', '0')->assertJsonPath('versions.jobs', '0');
        Sanctum::actingAs($this->user(8, 'employer'));
        $this->assertNotSame('0', $this->getJson('/api/realtime/versions')->assertOk()->json('versions.profile'));
    }
    public function test_admin_snapshot_endpoint_is_private_and_does_not_change_its_own_version(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\EnsureSingleAdminSession::class);
        $admin = new Admin; $admin->id = 1; $this->actingAs($admin, 'admin');
        $first = $this->getJson('/admin/realtime/versions')->assertOk()->json('versions');
        $this->assertSame($first, $this->getJson('/admin/realtime/versions')->assertOk()->json('versions'));
    }
}
