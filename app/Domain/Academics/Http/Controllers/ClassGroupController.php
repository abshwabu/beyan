<?php

namespace App\Domain\Academics\Http\Controllers;

use App\Domain\Academics\Exceptions\TimetableConflictException;
use App\Domain\Academics\Models\ClassEnrollment;
use App\Domain\Academics\Models\ClassGroup;
use App\Domain\Academics\Models\ClassSchedule;
use App\Domain\Academics\Models\ClassSession;
use App\Domain\Academics\Models\Course;
use App\Domain\Academics\Models\Term;
use App\Domain\Academics\Services\SessionGeneratorService;
use App\Domain\Academics\Services\TimetableConflictService;
use App\Domain\Students\Models\Student;
use App\Domain\Teachers\Models\Teacher;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClassGroupController extends Controller
{
    public function __construct(
        protected SessionGeneratorService $sessionGenerator
    ) {}

    /**
     * Display the institution's classes/groups and academic courses.
     */
    public function index(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:view') && ! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to view classes.');
        }

        $institutionId = $user->institution_id;

        $classes = ClassGroup::where('institution_id', $institutionId)
            ->with(['course', 'teachers', 'activeEnrollments.student:id,full_name,student_code', 'term', 'schedules'])
            ->latest()
            ->get()
            ->map(function (ClassGroup $c) {
                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'type' => $c->type,
                    'capacity' => $c->capacity,
                    'room' => $c->room,
                    'meeting_link' => $c->meeting_link,
                    'status' => $c->status,
                    'course' => $c->course ? [
                        'id' => $c->course->id,
                        'name' => $c->course->name,
                        'code' => $c->course->code,
                        'level' => $c->course->level,
                    ] : null,
                    'primary_teacher' => $c->teachers->first() ? [
                        'id' => $c->teachers->first()->id,
                        'name' => $c->teachers->first()->full_name,
                    ] : null,
                    'teachers' => $c->teachers->map(fn ($t) => [
                        'id' => $t->id,
                        'name' => $t->full_name,
                    ]),
                    'schedules' => $c->schedules->sortBy('weekday')->values()->map(fn (ClassSchedule $s) => [
                        'id' => $s->id,
                        'weekday' => $s->weekday,
                        'start_time' => substr($s->start_time, 0, 5),
                        'end_time' => substr($s->end_time, 0, 5),
                    ]),
                    'enrolled_count' => $c->activeEnrollments->count(),
                    'enrolled_students' => $c->activeEnrollments
                        ->filter(fn ($e) => $e->student !== null)
                        ->map(fn ($e) => [
                            'id' => $e->student->id,
                            'full_name' => $e->student->full_name,
                            'student_code' => $e->student->student_code,
                            'start_date' => $e->start_date?->format('Y-m-d'),
                        ])
                        ->values(),
                    'term' => $c->term?->name,
                ];
            });

        $courses = Course::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'level']);

        $teachers = Teacher::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'specialization']);

        $terms = Term::where('institution_id', $institutionId)
            ->latest('start_date')
            ->get(['id', 'name', 'is_current']);

        $students = Student::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'student_code']);

        if ($request->wantsJson()) {
            return response()->json([
                'classes' => $classes,
                'courses' => $courses,
                'teachers' => $teachers,
                'terms' => $terms,
                'students' => $students,
            ]);
        }

        return Inertia::render('Academics/Classes/Index', [
            'classes' => $classes,
            'courses' => $courses,
            'teachers' => $teachers,
            'terms' => $terms,
            'students' => $students,
        ]);
    }

    /**
     * Create a new class group and assign teacher(s) and optional schedule.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to create classes.');
        }

        $institutionId = $user->institution_id;
        $timezone = $user->institution?->timezone ?? 'Africa/Addis_Ababa';

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'course_id' => ['required', 'string', Rule::exists('courses', 'id')->where('institution_id', $institutionId)],
            'academic_term_id' => ['nullable', 'string', Rule::exists('terms', 'id')->where('institution_id', $institutionId)],
            'teacher_id' => ['nullable', 'string', Rule::exists('teachers', 'id')->where('institution_id', $institutionId)],
            'type' => ['required', 'string', 'in:physical,online,hybrid'],
            'capacity' => ['required', 'integer', 'min:1', 'max:500'],
            'room' => ['nullable', 'string', 'max:100'],
            'meeting_link' => ['nullable', 'url', 'max:255'],
            'schedule_days' => ['nullable', 'array'],
            'schedule_days.*' => ['integer', 'min:0', 'max:6'],
            'start_time' => ['nullable', 'required_with:schedule_days', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_with:schedule_days', 'date_format:H:i', 'after:start_time'],
        ]);

        try {
            $classGroup = DB::transaction(function () use ($validated, $institutionId, $timezone) {
                $group = ClassGroup::create([
                    'institution_id' => $institutionId,
                    'course_id' => $validated['course_id'],
                    'academic_term_id' => $validated['academic_term_id'] ?? null,
                    'name' => $validated['name'],
                    'capacity' => $validated['capacity'],
                    'type' => $validated['type'],
                    'room' => $validated['room'] ?? null,
                    'meeting_link' => $validated['meeting_link'] ?? null,
                    'status' => 'active',
                ]);

                if (! empty($validated['teacher_id'])) {
                    $group->teachers()->attach($validated['teacher_id'], [
                        'institution_id' => $institutionId,
                        'is_primary' => true,
                    ]);
                }

                $this->syncClassSchedule($group, $validated, $institutionId, $timezone);

                return $group;
            });
        } catch (TimetableConflictException $e) {
            throw ValidationException::withMessages([
                'start_time' => [$e->getMessage()],
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => "Class {$classGroup->name} created successfully.",
                'class' => $classGroup->load('schedules'),
            ], 201);
        }

        return redirect()->route('classes.index')
            ->with('success', "Class '{$classGroup->name}' created successfully.");
    }

    /**
     * Update an existing class group.
     */
    public function update(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to update classes.');
        }

        $institutionId = $user->institution_id;
        $timezone = $user->institution?->timezone ?? 'Africa/Addis_Ababa';
        $classGroup = ClassGroup::where('institution_id', $institutionId)->findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'course_id' => ['required', 'string', Rule::exists('courses', 'id')->where('institution_id', $institutionId)],
            'academic_term_id' => ['nullable', 'string', Rule::exists('terms', 'id')->where('institution_id', $institutionId)],
            'teacher_id' => ['nullable', 'string', Rule::exists('teachers', 'id')->where('institution_id', $institutionId)],
            'type' => ['required', 'string', 'in:physical,online,hybrid'],
            'capacity' => ['required', 'integer', 'min:1', 'max:500'],
            'room' => ['nullable', 'string', 'max:100'],
            'meeting_link' => ['nullable', 'url', 'max:255'],
            'status' => ['required', 'string', 'in:active,inactive,archived'],
            'schedule_days' => ['nullable', 'array'],
            'schedule_days.*' => ['integer', 'min:0', 'max:6'],
            'start_time' => ['nullable', 'required_with:schedule_days', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_with:schedule_days', 'date_format:H:i', 'after:start_time'],
        ]);

        try {
            DB::transaction(function () use ($classGroup, $validated, $institutionId, $timezone, $request) {
                $classGroup->update([
                    'name' => $validated['name'],
                    'course_id' => $validated['course_id'],
                    'academic_term_id' => $validated['academic_term_id'] ?? null,
                    'type' => $validated['type'],
                    'capacity' => $validated['capacity'],
                    'room' => $validated['room'] ?? null,
                    'meeting_link' => $validated['meeting_link'] ?? null,
                    'status' => $validated['status'],
                ]);

                if ($request->has('teacher_id')) {
                    if (! empty($validated['teacher_id'])) {
                        $classGroup->teachers()->sync([
                            $validated['teacher_id'] => [
                                'institution_id' => $institutionId,
                                'is_primary' => true,
                            ],
                        ]);
                    } else {
                        $classGroup->teachers()->detach();
                    }
                }

                if ($request->has('schedule_days')) {
                    $this->syncClassSchedule($classGroup, $validated, $institutionId, $timezone);
                }
            });
        } catch (TimetableConflictException $e) {
            throw ValidationException::withMessages([
                'start_time' => [$e->getMessage()],
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => "Class {$classGroup->name} updated successfully.",
                'class' => $classGroup->load('schedules'),
            ]);
        }

        return redirect()->route('classes.index')
            ->with('success', "Class '{$classGroup->name}' updated successfully.");
    }

    /**
     * Sync recurring class schedule and regenerate upcoming sessions for the next 30 days.
     */
    protected function syncClassSchedule(
        ClassGroup $classGroup,
        array $validated,
        string $institutionId,
        string $timezone
    ): void {
        $days = array_values(array_unique(array_map('intval', $validated['schedule_days'] ?? [])));

        // Remove existing schedule templates and future unstarted sessions before regenerating
        ClassSchedule::where('class_group_id', $classGroup->id)->delete();
        ClassSession::where('class_group_id', $classGroup->id)
            ->where('scheduled_date', '>=', Carbon::now($timezone)->toDateString())
            ->where('status', 'scheduled')
            ->delete();

        if (empty($days) || empty($validated['start_time']) || empty($validated['end_time'])) {
            return;
        }

        $teacherId = $validated['teacher_id'] ?? $classGroup->teachers()->value('teachers.id');

        foreach ($days as $weekday) {
            ClassSchedule::create([
                'institution_id' => $institutionId,
                'class_group_id' => $classGroup->id,
                'teacher_id' => $teacherId ?: null,
                'weekday' => $weekday,
                'start_time' => $validated['start_time'].':00',
                'end_time' => $validated['end_time'].':00',
                'timezone' => $timezone,
            ]);
        }

        $startDate = Carbon::now($timezone)->startOfDay();
        $endDate = $startDate->copy()->addDays(30);
        $this->sessionGenerator->generateForClassGroup($classGroup, $startDate, $endDate);
    }

    /**
     * Delete or archive a class group.
     */
    public function destroy(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to delete classes.');
        }

        $institutionId = $user->institution_id;
        $classGroup = ClassGroup::where('institution_id', $institutionId)->findOrFail($id);

        if ($classGroup->activeEnrollments()->count() > 0) {
            return back()->with('error', "Cannot delete class '{$classGroup->name}' because it has active enrolled students. Reassign or graduate students first.");
        }

        DB::transaction(function () use ($classGroup) {
            $classGroup->teachers()->detach();
            $classGroup->delete();
        });

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Class deleted successfully.']);
        }

        return redirect()->route('classes.index')
            ->with('success', "Class '{$classGroup->name}' deleted successfully.");
    }

    /**
     * Enroll an existing student into a class group.
     */
    public function enrollStudent(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to enroll students in classes.');
        }

        $institutionId = $user->institution_id;
        $classGroup = ClassGroup::where('institution_id', $institutionId)->findOrFail($id);

        $validated = $request->validate([
            'student_id' => [
                'required',
                'string',
                Rule::exists('students', 'id')->where('institution_id', $institutionId),
            ],
            'start_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $student = Student::where('institution_id', $institutionId)->findOrFail($validated['student_id']);

        $alreadyEnrolled = ClassEnrollment::where('institution_id', $institutionId)
            ->where('class_group_id', $classGroup->id)
            ->where('student_id', $student->id)
            ->whereNull('end_date')
            ->where('status', 'enrolled')
            ->exists();

        if ($alreadyEnrolled) {
            throw ValidationException::withMessages([
                'student_id' => ["{$student->full_name} is already enrolled in {$classGroup->name}."],
            ]);
        }

        if ($classGroup->capacity && $classGroup->activeEnrollments()->count() >= $classGroup->capacity) {
            throw ValidationException::withMessages([
                'student_id' => ["{$classGroup->name} has reached its maximum capacity of {$classGroup->capacity} students."],
            ]);
        }

        try {
            $conflictService = app(TimetableConflictService::class);
            $upcomingSessions = ClassSession::where('institution_id', $institutionId)
                ->where('class_group_id', $classGroup->id)
                ->where('scheduled_date', '>=', Carbon::today()->toDateString())
                ->where('status', '!=', 'cancelled')
                ->limit(30)
                ->get();

            foreach ($upcomingSessions as $session) {
                $conflictService->assertNoStudentConflict(
                    $institutionId,
                    $student->id,
                    Carbon::parse($session->start_time_utc),
                    Carbon::parse($session->end_time_utc),
                    $session->id
                );
            }
        } catch (TimetableConflictException $e) {
            throw ValidationException::withMessages([
                'student_id' => [$e->getMessage()],
            ]);
        }

        $startDate = ! empty($validated['start_date'])
            ? Carbon::parse($validated['start_date'])
            : Carbon::today();

        $enrollment = DB::transaction(function () use ($institutionId, $classGroup, $student, $startDate, $validated) {
            $classEnrollment = ClassEnrollment::create([
                'institution_id' => $institutionId,
                'student_id' => $student->id,
                'class_group_id' => $classGroup->id,
                'start_date' => $startDate,
                'end_date' => null,
                'status' => 'enrolled',
                'notes' => $validated['notes'] ?? 'Enrolled via class management',
            ]);

            if (! $student->currentEnrollment()->exists()) {
                $student->enrollments()->create([
                    'institution_id' => $institutionId,
                    'class_name' => $classGroup->name,
                    'start_date' => $startDate,
                    'end_date' => null,
                    'status' => 'current',
                    'notes' => $validated['notes'] ?? 'Enrolled via class management',
                ]);
            }

            return $classEnrollment;
        });

        if ($request->wantsJson()) {
            return response()->json([
                'message' => "{$student->full_name} enrolled in {$classGroup->name}.",
                'enrollment' => $enrollment,
            ], 201);
        }

        return back()->with('success', "{$student->full_name} enrolled in {$classGroup->name}.");
    }

    /**
     * Unenroll (drop) a student from a class group while preserving enrollment history.
     */
    public function unenrollStudent(Request $request, string $id, string $studentId): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to unenroll students from classes.');
        }

        $institutionId = $user->institution_id;
        $classGroup = ClassGroup::where('institution_id', $institutionId)->findOrFail($id);
        $student = Student::where('institution_id', $institutionId)->findOrFail($studentId);

        DB::transaction(function () use ($institutionId, $classGroup, $student) {
            ClassEnrollment::where('institution_id', $institutionId)
                ->where('class_group_id', $classGroup->id)
                ->where('student_id', $student->id)
                ->whereNull('end_date')
                ->where('status', 'enrolled')
                ->update([
                    'end_date' => Carbon::today(),
                    'status' => 'dropped',
                ]);

            $current = $student->currentEnrollment()->first();
            if ($current && $current->class_name === $classGroup->name) {
                $current->update([
                    'end_date' => Carbon::today(),
                    'status' => 'dropped',
                ]);
            }
        });

        if ($request->wantsJson()) {
            return response()->json(['message' => "{$student->full_name} removed from {$classGroup->name}."]);
        }

        return back()->with('success', "{$student->full_name} removed from {$classGroup->name}.");
    }
}
