<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || !str_contains(config('database.connections.sqlite.database'), 'realtime-trial-')) {
    throw new RuntimeException('Use a disposable realtime-trial SQLite database in testing only.');
}
config(['broadcasting.application_updates' => false]);
foreach (['0001_01_01_000001_create_cache_table.php', '2026_08_14_092718_create_admins_table.php', '2026_10_11_180000_add_active_session_to_admins_table.php',
    '2026_10_11_190000_create_sessions_table.php', '0001_01_01_000002_create_jobs_table.php',
    '2026_12_10_120000_create_announcements_and_push_devices.php'] as $migration) {
    (require database_path('migrations/'.$migration))->up();
}
App\Models\Admin::create(['name' => 'Trial admin', 'email' => 'trial-admin@example.test', 'password' => Illuminate\Support\Facades\Hash::make('Local-fixture-password1!')]);
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('role'); $t->string('email'); $t->string('password'); $t->timestamps(); });
Schema::create('personal_access_tokens', function (Blueprint $t) { $t->id(); $t->morphs('tokenable'); $t->string('name'); $t->string('token', 64)->unique(); $t->text('abilities')->nullable(); $t->timestamp('last_used_at')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps(); });
Schema::create('students', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('student_name')->nullable(); $t->boolean('isVerified')->default(false); $t->string('rejection_reason')->nullable(); $t->string('school_id')->nullable(); $t->string('coe')->nullable(); $t->string('student_resume')->nullable(); $t->timestamps(); });
Schema::create('available_jobs', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('title')->nullable(); $t->timestamps(); });
Schema::create('employers', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('company_name')->nullable(); $t->string('employer_name')->nullable(); $t->string('hirer_name')->nullable(); $t->boolean('isVerified')->default(false); $t->string('rejection_reason')->nullable(); $t->string('valid_id_path')->nullable(); $t->string('employer_certificate_path')->nullable(); $t->timestamps(); });
Schema::create('households', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('household_name')->nullable(); $t->boolean('isVerified')->default(false); $t->string('rejection_reason')->nullable(); $t->string('valid_id_path')->nullable(); $t->timestamps(); });
Schema::create('reports', function (Blueprint $t) {
    $t->id(); $t->integer('reporter_id'); $t->integer('reported_user_id')->nullable(); $t->integer('job_id')->nullable();
    $t->string('report_type'); $t->string('subject'); $t->text('description')->nullable(); $t->string('status')->default('pending'); $t->timestamps();
});
Schema::create('job_applications', function (Blueprint $t) { $t->id(); $t->integer('job_id'); $t->integer('student_id'); $t->string('status'); $t->text('start_date')->nullable(); $t->text('end_date')->nullable(); $t->timestamp('hired_at')->nullable(); $t->timestamps(); });
$tokens = [];
foreach ([1 => 'employer', 2 => 'student', 3 => 'household', 4 => 'student', 5 => 'student'] as $id => $role) {
    $user = App\Models\User::create(['role' => $role, 'email' => 'trial'.$id.'@example.test', 'password' => 'local-fixture-only']);
    $tokens[$id] = $user->createToken('local-realtime-test')->plainTextToken;
}
DB::table('students')->insert([['id' => 20, 'user_id' => 2], ['id' => 40, 'user_id' => 4]]);
DB::table('available_jobs')->insert([['id' => 10, 'user_id' => 1], ['id' => 30, 'user_id' => 3]]);
DB::table('job_applications')->insert([
    ['id' => 100, 'job_id' => 10, 'student_id' => 20, 'status' => 'viewed'],
    ['id' => 300, 'job_id' => 30, 'student_id' => 40, 'status' => 'viewed'],
]);
echo json_encode(['tokens' => $tokens]);
