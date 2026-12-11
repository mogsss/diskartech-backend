<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\AnalyzeVerificationDocument;
use App\Models\JobApplication;
use App\Models\Jobs;
use App\Models\Student;
use App\Support\PlainTextInput;
use App\Services\UploadStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class StudentController extends Controller
{
    // Kunin ang profile ng student
    public function getProfile(Request $request)
    {
        $user = $request->user();
        $student = Student::where('user_id', $user->id)->first();

        return response()->json([
            'status' => 'success',
            'profile' => $student
        ], 200);
    }

    public function updatePushToken(Request $request)
    {
        $request->validate([
            'expo_push_token' => 'required|string',
        ]);

        $user = $request->user();

        // Siguraduhing student ang nag-a-update
        Student::where('user_id', $user->id)->update([
            'expo_push_token' => $request->expo_push_token,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Expo push token updated successfully.'
        ], 200);
    }

    public function updateAvailability(Request $request)
    {
        abort_unless($request->user()->role === 'student', 403);
        if ($request->exists('schedule_slots')) {
            $slots = \App\Services\WeeklySchedule::validate($request->input('schedule_slots'));
            $student = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $slots) {
                $student = Student::where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
                $student->update(['available_days' => \App\Services\WeeklySchedule::days($slots),
                    'time_slot' => \App\Services\WeeklySchedule::summary($slots)]);
                $student->replaceWeeklySlots($slots);
                return $student;
            });
            return response()->json(['status' => 'success', 'message' => 'Availability updated successfully!', 'profile' => $student]);
        }
        $timeSlots = ['Morning (6AM - 12PM)', 'Afternoon (1PM - 5PM)', 'Evening (6PM - 10PM)', 'Whole Day'];
        if (is_string($request->input('time_slot'))) {
            $request->merge(['time_slot' => PlainTextInput::normalize($request->input('time_slot'))]);
        }
        $validated = $request->validate([
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*' => ['required', 'string', 'distinct', 'in:Mon,Tue,Wed,Thu,Fri,Sat,Sun'],
            'time_slot' => ['bail', 'required', 'string', 'max:255', static function (string $attribute, mixed $value, \Closure $fail) use ($timeSlots): void {
                $slots = array_map('trim', explode('&', $value));
                if (count($slots) > 2 || count(array_unique($slots)) !== count($slots)
                    || array_diff($slots, $timeSlots)
                    || (in_array('Whole Day', $slots, true) && count($slots) !== 1)) {
                    $fail('Choose up to two valid time slots, or Whole Day on its own.');
                }
            }],
        ]);

        $slots = array_map('trim', explode('&', $validated['time_slot']));
        $schedule = implode(' & ', array_values(array_intersect($timeSlots, $slots)));

        $user = $request->user();
        $student = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $validated, $schedule) {
            $student = Student::where('user_id', $user->id)->lockForUpdate()->first();
            if (!$student) return null;
            if (\Illuminate\Support\Facades\Schema::hasTable($student->weeklySlotTable()) && $student->weeklyScheduleSlots()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['schedule_slots' => 'Please update the app to edit your per-day availability.']);
            }
            $student->update([
                'available_days' => $validated['days'],
                'time_slot' => $schedule,
            ]);
            return $student;
        });

        if ($student) {
            return response()->json([
                'status' => 'success',
                'message' => 'Availability updated successfully!',
                'profile' => $student
            ], 200);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Student profile not found'
        ], 404);
    }

    public function updateSkills(Request $request)
    {
        $request->validate([
            'skills' => 'present|array',  // ✅ Pinapayagan na ang empty array []
        ]);

        $user = $request->user();
        $student = Student::where('user_id', $user->id)->first();

        if ($student) {
            $student->update([
                'skillset' => $request->skills,
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Skills updated successfully!',
                'profile' => $student
            ], 200);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Student profile not found'
        ], 404);
    }

    public function uploadStudentDoc(Request $request)
    {
        $request->validate([
            'document_type' => 'required|string|in:student_resume,school_id,coe,profile_picture',
            'file' => $request->input('document_type') === 'profile_picture'
                ? 'required|image|mimes:jpg,jpeg,png,webp|max:5120'
                : 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
        ]);

        $user = $request->user();
        $student = Student::where('user_id', $user->id)->first();

        if (!$student) {
            return response()->json(['status' => 'error', 'message' => 'Student profile not found'], 404);
        }

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $docType = $request->document_type;

            $folderName = 'student/';
            if ($docType === 'student_resume') {
                $folderName .= 'resume';
            } elseif ($docType === 'school_id') {
                $folderName .= 'school_id';
            } elseif ($docType === 'coe') {
                $folderName .= 'coe';
            } elseif ($docType === 'profile_picture') {
                $folderName .= 'profile_pictures';
            }

            $storage = app(UploadStorage::class);
            $path = $storage->store($file, $folderName, $docType === 'profile_picture');

            $columnToUpdate = $docType;
            if ($docType === 'profile_picture') {
                $columnToUpdate = 'avatar';
            }

            $updateData = [
                $columnToUpdate => $path
            ];

            if ($docType === 'school_id' || $docType === 'coe') {
                $updateData['isVerified'] = 0;
                $updateData['rejection_reason'] = null;
                $updateData[$docType . '_ai_is_valid'] = null;
                $updateData[$docType . '_ai_remarks'] = null;
            }

            $student->update($updateData);

            if ($docType === 'school_id' || $docType === 'coe') {
                AnalyzeVerificationDocument::dispatch($student, $path, $file->getMimeType(), $docType)->afterCommit();
            }

            $fullUrl = $storage->url($path);
            $responsePath = $storage->isDocument($path) ? $fullUrl : $path;

            return response()->json([
                $docType => $responsePath,
                'avatar' => $responsePath,
                'profile_picture' => $responsePath,
                'full_url' => $fullUrl,
                'status' => 'success',
                'message' => 'Document uploaded successfully!',
                'file_path' => $responsePath,
                'docs_count' => $student->docs_count
            ], 200);
        }

        return response()->json(['status' => 'error', 'message' => 'No file uploaded'], 400);
    }


    public function getAllJobs(Request $request)
    {
        $user = $request->user();
        $student = Student::where('user_id', $user->id)->first();

        if (!$student) {
            return response()->json(['status' => 'error', 'message' => 'Student profile not found'], 404);
        }

        $studentLat = $student->latitude;
        $studentLong = $student->longitude;

        $allJobs = Jobs::with(['household.user', 'employer.user', 'user', 'applications'])
            ->withDistance($studentLat, $studentLong)
            ->where('status', 'active')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($job) {
                $job->applications_count = $job->applications->count();
                return $job;
            });

        return response()->json([
            'status' => 'success',
            'count' => $allJobs->count(),
            'jobs' => $allJobs,
        ], 200);
    }

    public function myApplications(Request $request)
    {
        $userId = $request->user()->id;

        $student = Student::where('user_id', $userId)->first();

        if (!$student) {
            return response()->json([
                'status' => 'success',
                'applications' => []
            ]);
        }

        // 👇 Isinama na natin ang job.household.user, job.employer.user, at job.user para lumabas ang avatar/profile at email nila
        $applications = JobApplication::with(['job.household.user', 'job.employer.user', 'job.user'])
            ->where('student_id', $student->id)
            ->get();

        return response()->json([
            'status' => 'success',
            'applications' => $applications
        ]);
    }

    public function getSavedJobs(Request $request)
    {
        $student = Student::where('user_id', $request->user()->id)->first();

        if (!$student) {
            return response()->json(['status' => 'error', 'message' => 'Student not found'], 404);
        }

        $query = $student
            ->savedJobs()
            ->with(['household.user', 'employer.user', 'user', 'applications']);

        if ($student->latitude && $student->longitude) {
            $query->withDistance($student->latitude, $student->longitude);
        }

        $savedJobs = $query
            ->orderBy('saved_jobs.created_at', 'desc')
            ->get()
            ->map(function ($job) {
                $job->applications_count = $job->applications->count();
                return $job;
            });

        return response()->json([
            'status' => 'success',
            'jobs' => $savedJobs
        ]);
    }

    public function toggleSaveJob(Request $request)
    {
        $request->validate(['job_id' => 'required|exists:available_jobs,id']);

        $student = Student::where('user_id', $request->user()->id)->first();
        $jobId = $request->job_id;

        if ($student->savedJobs()->where('job_id', $jobId)->exists()) {
            $student->savedJobs()->detach($jobId);
            app(\App\Services\ResourceUpdates::class)->publish('profile', [(int) $request->user()->id]);
            return response()->json(['status' => 'success', 'message' => 'Job removed from saved items']);
        } else {
            $student->savedJobs()->attach($jobId);
            app(\App\Services\ResourceUpdates::class)->publish('profile', [(int) $request->user()->id]);
            return response()->json(['status' => 'success', 'message' => 'Job saved successfully']);
        }
    }
}
