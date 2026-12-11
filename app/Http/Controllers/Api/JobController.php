<?php

namespace App\Http\Controllers\Api;

use App\Models\Jobs;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller; 
use App\Models\JobPosting;
use App\Models\Student;
use App\Models\Household;
use App\Models\Employer;
use App\Services\EmployerJobQuota;

class JobController extends Controller
{
    public function scheduleCapabilities()
    {
        $ready = \Illuminate\Support\Facades\Schema::hasTable('student_availability_slots')
            && \Illuminate\Support\Facades\Schema::hasTable('job_schedule_slots')
            && \Illuminate\Support\Facades\Schema::hasColumn('job_applications', 'work_schedule_slots');
        return response()->json(['weekly_schedule_version' => $ready ? 1 : 0]);
    }

    public function store(Request $request)
    {
        $slots = $this->prepareWeeklySchedule($request);
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'salary' => 'required|numeric',
            'salary_type' => 'sometimes|required|in:day,hour',
            'category' => 'required|string', 
            'available_days' => 'required|array', 
            'time_slot' => 'required|string',       
            'requirements' => 'nullable|array',
            'skills' => 'nullable|array',
        ]);

        $user = $request->user();
        abort_unless(in_array($user->role, ['employer', 'household'], true), 403, 'Only hirer accounts can post jobs.');
        app(\App\Services\ActionRestriction::class)->ensureAllowed($user, 'post');
        
        $employerLat = null;
        $employerLong = null;

        // Kunin ang lokasyon at i-verify ang account base sa kung ang role ay household o employer
        if ($user->role === 'household') {
            $profile = Household::where('user_id', $user->id)->first();
            if (!$profile || !$profile->isVerified) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Upload required documents to post a job.',
                    'needs_verification' => true,
                ], 403);
            }
            $employerLat = $profile->latitude ?? null;
            $employerLong = $profile->longitude ?? null;
        } elseif ($user->role === 'employer') {
            $profile = Employer::where('user_id', $user->id)->first();
            if (!$profile || !$profile->isVerified) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Upload required documents to post a job.',
                    'needs_verification' => true,
                ], 403);
            }
            $employerLat = $profile->latitude ?? null;
            $employerLong = $profile->longitude ?? null;
        } else {
            // Fallback
            $employerLat = $user->latitude ?? null;
            $employerLong = $user->longitude ?? null;
        }

        if (!$employerLat || !$employerLong) {
            return response()->json([
                'status' => 'error',
                'message' => 'Employer location is not set in your profile.'
            ], 422);
        }

        // I-save sa database gamit ang bagong columns para sa available_days at time_slot
        $job = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $request, $employerLat, $employerLong, $slots) {
            $job = app(EmployerJobQuota::class)->create($user, [
                'user_id' => $user->id,
                'title' => $request->title,
                'description' => $request->description,
                'salary' => $request->salary,
                'salary_type' => $request->input('salary_type', 'day'),
                'category' => $request->category,
                'available_days' => $slots !== null ? $request->available_days : json_encode($request->available_days),
                'time_slot' => $request->time_slot,
                'requirements' => json_encode($request->requirements),
                'skills' => json_encode($request->skills),
                'latitude' => $employerLat,
                'longitude' => $employerLong,
                'status' => 'active',
            ]);
            if ($slots !== null) $job->replaceWeeklySlots($slots);
            return $job;
        });

        // Haversine Formula para sa 3-5km radius matching ng students -- spherical law of cosines—pang-compute rin ng geographic distance.
        $radius = Jobs::NEARBY_RADIUS_KM;
        $nearbyStudents = Student::selectRaw("id, user_id, student_name, latitude, longitude,
            (6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude)))) AS distance", 
            [$employerLat, $employerLong, $employerLat])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->having("distance", "<=", $radius)
            ->get();

        $matchedStudentsData = $nearbyStudents->map(function ($st) {
            $dist = round((float) $st->distance, 1);
            return [
                'user_id' => $st->user_id,
                'name' => $st->student_name,
                'distance' => $dist,
                'formatted_distance' => $dist < 0.1 ? '< 100m away' : ($dist < 1 ? round($dist * 1000) . 'm away' : $dist . ' km away'),
            ];
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Job posted successfully!',
            'job' => $job,
            'matched_students_count' => $nearbyStudents->count(),
            'matched_students' => $matchedStudentsData,
        ], 201);
    }

    public function show($id, Request $request)
    {
        $job = Jobs::with(['household.user', 'employer.user', 'user'])->find($id);

        if (!$job) {
            return response()->json([
                'status' => 'error',
                'message' => 'Job not found'
            ], 404);
        }

        $hasReported = false;
        if ($request->user()) {
            $hasReported = \App\Models\Report::where('reporter_id', $request->user()->id)
                ->where(function ($q) use ($job) {
                    $q->where('job_id', $job->id);
                    if ($job->user_id) {
                        $q->orWhere('reported_user_id', $job->user_id);
                    }
                })
                ->exists();
        }

        $job->has_reported = $hasReported;
        if ($request->user()?->role === 'student' && ($student = Student::where('user_id', $request->user()->id)->first())) {
            $job->schedule_match = app(\App\Services\StudentScheduleMatching::class)->compare($student, $job);
        }

        return response()->json([
            'status' => 'success',
            'job' => $job,
            'has_reported' => $hasReported,
        ], 200);
    }
    

    public function update(Request $request, $id)
    {
        $slots = $this->prepareWeeklySchedule($request);
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'salary' => 'required|numeric',
            'salary_type' => 'sometimes|required|in:day,hour',
            'category' => 'required|string', 
            'available_days' => 'required|array', 
            'time_slot' => 'required|string',       
            'requirements' => 'nullable|array',
            'skills' => 'nullable|array',
        ]);

        $user = $request->user();
        app(\App\Services\ActionRestriction::class)->ensureAllowed($user, 'post');
        $job = Jobs::where('id', $id)->where('user_id', $user->id)->first();

        if (!$job) {
            return response()->json([
                'status' => 'error',
                'message' => 'Job not found or unauthorized'
            ], 404);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($job, $request, $slots) {
            Jobs::whereKey($job->id)->lockForUpdate()->firstOrFail();
            $job->refresh();
            $storedDays = is_string($job->available_days) ? json_decode($job->available_days, true) : $job->available_days;
            if ($slots === null && \Illuminate\Support\Facades\Schema::hasTable($job->weeklySlotTable()) && $job->weeklyScheduleSlots()->exists()
                && ($request->available_days !== $storedDays || $request->time_slot !== $job->time_slot)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['schedule_slots' => 'Please update the app to edit this per-day schedule.']);
            }
            app(\App\Services\StudentScheduleMatching::class)->freezeContracts($job);
            $job->update([
                'title' => $request->title,
                'description' => $request->description,
                'salary' => $request->salary,
                'salary_type' => $request->input('salary_type', $job->salary_type ?? 'day'),
                'category' => $request->category,
                'available_days' => $slots !== null ? $request->available_days : json_encode($request->available_days),
                'time_slot' => $request->time_slot,
                'requirements' => json_encode($request->requirements),
                'skills' => json_encode($request->skills),
            ]);
            if ($slots !== null) $job->replaceWeeklySlots($slots);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Job updated successfully!',
            'job' => $job
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        $job = Jobs::where('id', $id)->where('user_id', $user->id)->first();

        if (!$job) {
            return response()->json([
                'status' => 'error',
                'message' => 'Job not found or unauthorized'
            ], 404);
        }

        // Delete associated applications if any
        $job->applications()->delete();
        $job->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Job listing deleted successfully'
        ], 200);
    }

    private function prepareWeeklySchedule(Request $request): ?array
    {
        if (!$request->exists('schedule_slots')) return null;
        $slots = \App\Services\WeeklySchedule::validate($request->input('schedule_slots'));
        $request->merge(['available_days' => \App\Services\WeeklySchedule::days($slots),
            'time_slot' => \App\Services\WeeklySchedule::summary($slots)]);
        return $slots;
    }
}
