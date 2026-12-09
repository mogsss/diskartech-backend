<?php
namespace Tests\Feature;

use App\Events\ResourceChanged;
use App\Models\Jobs;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ResourceRealtimeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:', 'broadcasting.application_updates' => true,
            'broadcasting.connections.reverb.key' => 'trial-key', 'broadcasting.connections.reverb.secret' => 'trial-secret',
            'broadcasting.connections.reverb.app_id' => 'trial']);
        Schema::create('available_jobs', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('title')->nullable(); $t->timestamps(); });
        Schema::create('students', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->boolean('isVerified')->default(false); $t->timestamps(); });
    }
    public function test_only_students_can_authorize_the_shared_feed(): void
    {
        foreach (['student' => 200, 'employer' => 403, 'household' => 403, 'admin' => 403] as $role => $expected) {
            $user = new User; $user->id = 1; $user->role = $role; Sanctum::actingAs($user);
            $this->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-job-feed'])->assertStatus($expected);
        }
    }
    public function test_job_updates_invalidate_feed_and_owner_without_broadcasting_private_fields(): void
    {
        Event::fake([ResourceChanged::class]);
        $job = Jobs::create(['user_id' => 8, 'title' => 'Private draft']);
        Event::assertDispatched(ResourceChanged::class, function ($event) {
            $this->assertSame(['topic' => 'jobs'], $event->broadcastWith());
            $this->assertSame(['private-application-updates.8', 'private-job-feed'], array_map(fn ($c) => $c->name, $event->broadcastOn()));
            return true;
        });
        Event::fake([ResourceChanged::class]); $job->delete(); Event::assertDispatched(ResourceChanged::class);
    }
    public function test_verification_notifies_only_its_owner_after_commit_and_rollback_emits_nothing(): void
    {
        Event::fake([ResourceChanged::class]);
        DB::beginTransaction();
        $student = Student::create(['user_id' => 9, 'isVerified' => true]);
        Event::assertNotDispatched(ResourceChanged::class); DB::commit();
        Event::assertDispatched(ResourceChanged::class, function ($event) {
            return $event->broadcastWith() === ['topic' => 'profile']
                && array_map(fn ($c) => $c->name, $event->broadcastOn()) === ['private-application-updates.9'];
        });
        Event::fake([ResourceChanged::class]); DB::beginTransaction(); $student->update(['isVerified' => false]); DB::rollBack();
        Event::assertNotDispatched(ResourceChanged::class);
    }
    public function test_disabled_feature_emits_no_job_or_profile_events(): void
    {
        Event::fake([ResourceChanged::class]); config(['broadcasting.application_updates' => false]);
        Jobs::create(['user_id' => 8, 'title' => 'Draft']); Student::create(['user_id' => 9]);
        Event::assertNotDispatched(ResourceChanged::class);
    }
}
