<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NearbyLocationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => ':memory:']);
        DB::connection()->setQueryGrammar(new class(DB::connection()) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            protected function compileHavings(\Illuminate\Database\Query\Builder $query) {
                $sql = parent::compileHavings($query);
                return $query->from === 'available_jobs' && empty($query->groups) ? preg_replace('/^having /', 'and ', $sql) : $sql;
            }
        });
        $pdo = DB::connection()->getPdo();
        foreach (['radians' => 'deg2rad', 'sin' => 'sin', 'cos' => 'cos', 'acos' => 'acos'] as $sql => $php) $pdo->sqliteCreateFunction($sql, $php, 1);
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('role'); });
        Schema::create('students', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->double('latitude')->nullable(); $t->double('longitude')->nullable(); });
        foreach (['households', 'employers'] as $table) Schema::create($table, function (Blueprint $t) { $t->id(); $t->integer('user_id'); });
        Schema::create('available_jobs', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('status'); $t->double('latitude'); $t->double('longitude'); });
        Schema::create('job_applications', function (Blueprint $t) { $t->id(); $t->integer('job_id'); });
        DB::table('users')->insert([['id' => 1, 'role' => 'student'], ['id' => 2, 'role' => 'student'], ['id' => 10, 'role' => 'employer']]);
        DB::table('students')->insert([['id' => 1, 'user_id' => 1, 'latitude' => 13, 'longitude' => 121], ['id' => 2, 'user_id' => 2, 'latitude' => 12, 'longitude' => 120]]);
        DB::table('available_jobs')->insert([
            ['id' => 1, 'user_id' => 10, 'status' => 'active', 'latitude' => 13.001, 'longitude' => 121],
            ['id' => 2, 'user_id' => 10, 'status' => 'active', 'latitude' => 14.001, 'longitude' => 121],
            ['id' => 3, 'user_id' => 10, 'status' => 'closed', 'latitude' => 14, 'longitude' => 121],
            ['id' => 4, 'user_id' => 10, 'status' => 'active', 'latitude' => 14.1, 'longitude' => 121],
        ]);
        Sanctum::actingAs(User::findOrFail(1));
    }
    public function test_legacy_get_uses_saved_profile_location(): void
    {
        $this->getJson('/api/student/nearby-jobs')->assertOk()->assertJsonPath('location_source', 'profile')->assertJsonCount(1, 'jobs')->assertJsonPath('jobs.0.id', 1);
    }
    public function test_phone_coordinates_find_nearby_jobs_without_overwriting_any_profile(): void
    {
        $this->postJson('/api/student/nearby-jobs', ['latitude' => 14, 'longitude' => 121])->assertOk()
            ->assertJsonPath('location_source', 'phone')->assertJsonCount(1, 'jobs')->assertJsonPath('jobs.0.id', 2);
        $this->assertDatabaseHas('students', ['id' => 1, 'latitude' => 13, 'longitude' => 121]);
        $this->assertDatabaseHas('students', ['id' => 2, 'latitude' => 12, 'longitude' => 120]);
    }
    public function test_profile_feed_includes_all_active_jobs_between_three_and_five_km(): void
    {
        DB::table('available_jobs')->insert([
            ['id' => 5, 'user_id' => 10, 'status' => 'active', 'latitude' => 13.036, 'longitude' => 121],
            ['id' => 6, 'user_id' => 10, 'status' => 'active', 'latitude' => 13.044, 'longitude' => 121],
            ['id' => 7, 'user_id' => 10, 'status' => 'active', 'latitude' => 13.046, 'longitude' => 121],
            ['id' => 8, 'user_id' => 10, 'status' => 'closed', 'latitude' => 13.036, 'longitude' => 121],
        ]);
        $response = $this->getJson('/api/student/nearby-jobs')->assertOk()
            ->assertJsonPath('location_source', 'profile')->assertJsonCount(3, 'jobs');
        $this->assertSame([1, 5, 6], array_column($response->json('jobs'), 'id'));
        $this->assertGreaterThan(3, $response->json('jobs.1.distance'));
        $this->assertLessThanOrEqual(5, $response->json('jobs.2.distance'));
    }
    public function test_invalid_or_partial_coordinates_are_rejected(): void
    {
        foreach ([['latitude' => 91, 'longitude' => 121], ['latitude' => 14, 'longitude' => -181], ['latitude' => 'bad', 'longitude' => 121], ['latitude' => 14], ['longitude' => 121], ['latitude' => null, 'longitude' => null]] as $payload) {
            $this->postJson('/api/student/nearby-jobs', $payload)->assertUnprocessable();
        }
    }
    public function test_zero_coordinates_are_valid_and_phone_location_works_without_a_saved_location(): void
    {
        DB::table('students')->where('id', 1)->update(['latitude' => null, 'longitude' => null]);
        $this->getJson('/api/student/nearby-jobs')->assertUnprocessable();
        $this->postJson('/api/student/nearby-jobs', ['latitude' => 0, 'longitude' => 0])->assertOk()->assertJsonPath('location_source', 'phone');
        $this->postJson('/api/student/nearby-jobs', ['latitude' => 14, 'longitude' => 121])->assertOk()->assertJsonPath('jobs.0.id', 2);
    }
    public function test_logged_out_requests_are_not_allowed(): void
    {
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->postJson('/api/student/nearby-jobs', ['latitude' => 14, 'longitude' => 121])->assertUnauthorized();
    }
}
