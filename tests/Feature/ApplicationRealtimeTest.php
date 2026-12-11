<?php

namespace Tests\Feature;

use App\Events\ApplicationChanged;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApplicationRealtimeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([\App\Events\NoticeChanged::class]);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:', 'broadcasting.application_updates' => true,
            'broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'trial-key',
            'broadcasting.connections.reverb.secret' => 'trial-secret', 'broadcasting.connections.reverb.app_id' => 'trial']);
        Schema::create('available_jobs', function (Blueprint $t) { $t->id(); $t->integer('user_id'); });
        Schema::create('students', function (Blueprint $t) { $t->id(); $t->integer('user_id'); });
        Schema::create('job_applications', function (Blueprint $t) {
            $t->id(); $t->integer('job_id'); $t->integer('student_id'); $t->string('status'); $t->timestamps();
        });
        DB::table('available_jobs')->insert(['id' => 10, 'user_id' => 1]);
        DB::table('students')->insert(['id' => 20, 'user_id' => 2]);
    }

    private function login(string $role, int $id): void
    {
        $user = new User; $user->id = $id; $user->role = $role;
        Sanctum::actingAs($user);
    }

    public function test_only_the_authenticated_student_or_hirer_can_subscribe_to_their_own_channel(): void
    {
        foreach (['student', 'employer', 'household'] as $role) {
            $this->login($role, 1);
            $this->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-application-updates.1'])
                ->assertOk()->assertJsonPath('auth', 'trial-key:'.hash_hmac('sha256', '123.456:private-application-updates.1', 'trial-secret'));
            $this->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-application-updates.2'])->assertForbidden();
        }
        $this->login('admin', 1);
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-application-updates.1'])->assertForbidden();
    }

    public function test_discovery_requires_authentication_and_never_returns_server_secrets(): void
    {
        $this->getJson('/api/realtime/config')->assertUnauthorized();
        $this->login('student', 2);
        $this->getJson('/api/realtime/config')->assertOk()->assertJsonPath('enabled', true)
            ->assertJsonPath('key', 'trial-key')->assertJsonPath('path', '/realtime')
            ->assertJsonMissingPath('secret')->assertJsonMissingPath('app_key');
    }

    public function test_anonymous_and_disabled_subscriptions_are_rejected(): void
    {
        $body = ['socket_id' => '123.456', 'channel_name' => 'private-application-updates.1'];
        $this->postJson('/api/broadcasting/auth', $body)->assertUnauthorized();
        $this->login('student', 1);
        config(['broadcasting.application_updates' => false]);
        $this->postJson('/api/broadcasting/auth', $body)->assertForbidden();
    }

    public function test_only_committed_application_changes_are_sent_and_payload_has_no_contract_data(): void
    {
        Event::fake([ApplicationChanged::class]);
        DB::beginTransaction();
        $application = JobApplication::create(['job_id' => 10, 'student_id' => 20, 'status' => 'pending']);
        Event::assertNotDispatched(ApplicationChanged::class);
        DB::commit();
        Event::assertDispatched(ApplicationChanged::class, function ($event) use ($application) {
            $this->assertSame(['application_id' => $application->id, 'job_id' => 10], $event->broadcastWith());
            $this->assertSame(['private-application-updates.1', 'private-application-updates.2'], array_map(fn ($c) => $c->name, $event->broadcastOn()));
            return true;
        });
        Event::fake([ApplicationChanged::class]);
        DB::beginTransaction();
        $application->update(['status' => 'accepted']);
        DB::rollBack();
        Event::assertNotDispatched(ApplicationChanged::class);
        $this->assertDatabaseHas('job_applications', ['id' => $application->id, 'status' => 'pending']);
    }

    public function test_enabled_delivery_failure_does_not_fail_a_saved_application(): void
    {
        \Illuminate\Support\Facades\Broadcast::shouldReceive('queue')->once()->andThrow(new \RuntimeException('Offline'));
        $application = JobApplication::create(['job_id' => 10, 'student_id' => 20, 'status' => 'pending']);
        $this->assertDatabaseHas('job_applications', ['id' => $application->id, 'status' => 'pending']);
    }

    public function test_disabled_trial_does_not_emit_events_and_delete_notifies_both_parties(): void
    {
        Event::fake([ApplicationChanged::class]);
        config(['broadcasting.application_updates' => false]);
        $application = JobApplication::create(['job_id' => 10, 'student_id' => 20, 'status' => 'pending']);
        Event::assertNotDispatched(ApplicationChanged::class);
        config(['broadcasting.application_updates' => true]);
        $application->delete();
        Event::assertDispatched(ApplicationChanged::class);
    }
}
