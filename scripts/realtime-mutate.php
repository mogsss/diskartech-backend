<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || !str_contains(config('database.connections.sqlite.database'), 'realtime-trial-')) throw new RuntimeException('Disposable test fixture only.');
if (($argv[1] ?? '') === 'profile') { $student = App\Models\Student::where('user_id', 2)->firstOrFail(); $student->update(['isVerified' => !(bool) $student->isVerified]); }
elseif (($argv[1] ?? '') === 'job') App\Models\Jobs::findOrFail(10)->update(['title' => 'Updated local test listing']);
elseif (($argv[1] ?? '') === 'report') App\Models\Report::create(['reporter_id' => 2, 'report_type' => 'other', 'subject' => 'Local private report', 'description' => 'Test only']);
else throw new RuntimeException('Unknown fixture action.');
