<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || !str_contains(config('database.connections.sqlite.database'), 'realtime-trial-')) {
    throw new RuntimeException('Use a disposable realtime-trial SQLite database in testing only.');
}
config(['broadcasting.application_updates' => false]);
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('role'); $t->string('email'); $t->string('password'); $t->timestamps(); });
Schema::create('personal_access_tokens', function (Blueprint $t) { $t->id(); $t->morphs('tokenable'); $t->string('name'); $t->string('token', 64)->unique(); $t->text('abilities')->nullable(); $t->timestamp('last_used_at')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps(); });
Schema::create('students', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->boolean('isVerified')->default(false); $t->timestamps(); });
Schema::create('available_jobs', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('title')->nullable(); $t->timestamps(); });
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
