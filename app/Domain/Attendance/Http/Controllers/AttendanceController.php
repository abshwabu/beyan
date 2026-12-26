<?php

namespace App\Domain\Attendance\Http\Controllers;

use App\Domain\Academics\Models\ClassGroup;
use App\Domain\Academics\Models\ClassSession;
use App\Domain\Attendance\Actions\RecordSessionAttendanceAction;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Attendance\Services\AttendanceAnalyticsService;
use App\Domain\Auth\Models\User;
use App\Domain\Students\Models\Student;
use App\Domain\Teachers\Models\Teacher;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(
        protected RecordSessionAttendanceAction $recordAction,
        protected AttendanceAnalyticsService $analyticsService
    ) {}

    /**
     * Scope an AttendanceRecord query to the current user's authorized students.
     */
    protected function scopeRecordsForUser(Builder $query, User $user): Builder
    {
        if ($user->can('attendance:view')) {
            return $query;
        }

        if ($user->isTeacher()) {
            $assignedIds = $user->assignedStudents()->pluck('students.id');

            return $query->whereIn('student_id', $assignedIds);
        }

        if ($user->hasRole('Student')) {
            $studentIds = Student::where('user_id', $user->id)->pluck('id');

            return $query->whereIn('student_id', $studentIds);
        }

        if ($user->hasRole('Guardian')) {
            $studentIds = Student::where('guardian_id', $user->id)
                ->orWhereHas('guardians', fn ($q) => $q->where('guardians.user_id', $user->id))
                ->pluck('id');

            return $query->whereIn('student_id', $studentIds);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Display attendance records or session attendance marking view.
     */
    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', AttendanceRecord::class);

        /** @var User $user */
        $user = $request->user();

        // If session_id is provided, prepare session marking data
        if ($request->filled('session_id')) {
            $session = ClassSession::with([
                'classGroup.course',
                'classGroup.activeEnrollments.student',
                'teacher',
            ])->findOrFail($request->input('session_id'));

            // Authorize session access: full attendance:view OR assigned session recorder
            if (! $user->can('attendance:view') && ! Gate::allows('recordSession', [AttendanceRecord::class, $session])) {
                abort(403, 'Unauthorized to access this class session.');
            }

            $records = AttendanceRecord::where('class_session_id', $session->id)
                ->get()
                ->keyBy('student_id');

            $enrolledStudents = $session->classGroup->activeEnrollments
                ->filter(fn ($enrollment) => $enrollment->student !== null)
                ->map(function ($enrollment) use ($records) {
                    $student = $enrollment->student;
                    $record = $records->get($student->id);

                    return [
                        'student_id' => $student->id,
                        'full_name' => $student->full_name ?: $student->name,
                        'student_code' => $student->student_code ?: $student->admission_number,
                        'gender' => $student->gender,
                        'status' => $record ? $record->status : null,
                        'note' => $record ? ($record->note ?: $record->remarks) : '',
                    ];
                })
                ->values();

            if ($request->wantsJson()) {
                return response()->json([
                    'session' => $session,
                    'students' => $enrolledStudents,
                    'teacher_check_in_status' => $session->teacher_attendance_status,
                    'teacher_check_in_notes' => $session->teacher_check_in_notes,
                ]);
            }

            return Inertia::render('Attendance/SessionMarking', [
                'session' => $session,
                'students' => $enrolledStudents,
                'teacherCheckInStatus' => $session->teacher_attendance_status,
                'teacherCheckInNotes' => $session->teacher_check_in_notes,
            ]);
        }

        $query = $this->scopeRecordsForUser(
            AttendanceRecord::with(['student', 'classSession.classGroup.course', 'recorder'])->latest(),
            $user
        );

        if ($request->filled('student_id')) {
            $query->where('student_id', $request->input('student_id'));
        }

        if ($request->filled('date')) {
            $query->whereDate('date', $request->input('date'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->wantsJson()) {
            return response()->json($query->paginate(25));
        }

        $institution = $user->institution;
        $tz = $institution?->timezone ?? 'Africa/Addis_Ababa';
        $today = Carbon::now($tz)->toDateString();

        // Today's sessions for instant marking (only for users who can record attendance)
        $todaySessions = collect();
        if ($user->can('attendance:record') || $user->can('attendance:view')) {
            $todaySessionsQuery = ClassSession::with([
                'classGroup.course',
                'classGroup.activeEnrollments',
                'teacher.user',
            ])
                ->whereDate('scheduled_date', $today)
                ->where('status', '!=', 'cancelled');

            if ($user->isTeacher() && ! $user->can('attendance:view')) {
                $teacher = $user->teacherProfile ?? Teacher::where('user_id', $user->id)->first();
                if ($teacher) {
                    $todaySessionsQuery->where(function ($q) use ($teacher) {
                        $q->where('teacher_id', $teacher->id)
                            ->orWhereHas('classGroup.teachers', fn ($tq) => $tq->where('teachers.id', $teacher->id));
                    });
                } else {
                    $todaySessionsQuery->whereRaw('1 = 0');
                }
            }

            $todaySessions = $todaySessionsQuery
                ->orderBy('start_time_utc')
                ->get()
                ->map(function (ClassSession $s) use ($tz) {
                    $arr = $s->toTimezoneArray($tz);
                    $arr['course_name'] = $s->classGroup?->course?->name ?? 'Course';
                    $arr['class_name'] = $s->classGroup?->name ?? 'Class';
                    $arr['teacher_name'] = $s->teacher?->full_name ?? $s->teacher?->user?->name ?? 'Assigned Teacher';
                    $arr['enrolled_count'] = $s->classGroup?->activeEnrollments?->count() ?? 0;
                    $arr['attendance_url'] = route('attendance.index', ['session_id' => $s->id]);
                    $arr['is_marked'] = AttendanceRecord::where('class_session_id', $s->id)->exists();

                    return $arr;
                });
        }

        // Today's attendance counts scoped to the current user
        $todayBase = fn () => $this->scopeRecordsForUser(AttendanceRecord::whereDate('date', $today), $user);
        $todayCounts = [
            'total' => $todayBase()->count(),
            'present' => $todayBase()->where('status', 'present')->count(),
            'absent' => $todayBase()->where('status', 'absent')->count(),
            'late' => $todayBase()->where('status', 'late')->count(),
            'excused' => $todayBase()->where('status', 'excused')->count(),
        ];

        // Repeated absences alerts (only for users with institution-wide attendance:view)
        $flaggedStudents = [];
        if ($institution && $user->can('attendance:view')) {
            try {
                $flaggedStudents = $this->analyticsService->detectRepeatedAbsences($institution->id, 3);
            } catch (\Throwable $e) {
                $flaggedStudents = [];
            }
        }

        return Inertia::render('Attendance/Index', [
            'records' => $query->paginate(25)->withQueryString(),
            'todaySessions' => $todaySessions,
            'todayCounts' => $todayCounts,
            'flagged' => $flaggedStudents,
            'filters' => $request->only(['student_id', 'date', 'status']),
            'today' => $today,
        ]);
    }

    /**
     * Display single attendance record.
     */
    public function show(string $id): JsonResponse
    {
        $attendance = AttendanceRecord::with('student')->findOrFail($id);

        Gate::authorize('view', $attendance);

        return response()->json($attendance);
    }

    /**
     * Record single attendance (backward-compatible).
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', AttendanceRecord::class);

        /** @var User $user */
        $user = $request->user();
        $institutionId = $user->institution_id;

        $validated = $request->validate([
            'student_id' => [
                'required',
                'string',
                Rule::exists('students', 'id')->where('institution_id', $institutionId),
            ],
            'date' => ['required', 'date'],
            'status' => ['required', 'in:present,absent,late,excused'],
            'remarks' => ['nullable', 'string'],
            'note' => ['nullable', 'string'],
        ]);

        $student = Student::where('institution_id', $institutionId)->findOrFail($validated['student_id']);

        if ($user->isTeacher() && ! $user->can('attendance:view') && ! $student->isAssignedToTeacher($user)) {
            abort(403, 'Teachers can only record attendance for assigned students.');
        }

        $record = AttendanceRecord::create([
            'institution_id' => $institutionId,
            'student_id' => $student->id,
            'date' => $validated['date'],
            'status' => $validated['status'],
            'remarks' => $validated['remarks'] ?? $validated['note'] ?? null,
            'note' => $validated['note'] ?? $validated['remarks'] ?? null,
            'recorded_by' => $user->id,
            'recorded_at' => now(),
        ]);

        return response()->json($record, 201);
    }

    /**
     * Record whole class attendance for a session idempotently.
     */
    public function saveSessionAttendance(Request $request, string $sessionId): JsonResponse|RedirectResponse
    {
        $session = ClassSession::with('institution')->findOrFail($sessionId);

        $validated = $request->validate([
            'records' => ['required', 'array'],
            'records.*.student_id' => [
                'required',
                'string',
                Rule::exists('students', 'id')->where('institution_id', $session->institution_id),
            ],
            'records.*.status' => ['required', 'in:present,absent,late,excused'],
            'records.*.note' => ['nullable', 'string', 'max:500'],
            'teacher_check_in_status' => ['nullable', 'in:present,absent,late,excused'],
            'teacher_check_in_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->recordAction->execute(
            $session,
            $validated['records'],
            $request->user(),
            $validated['teacher_check_in_status'] ?? null,
            $validated['teacher_check_in_notes'] ?? null
        );

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Attendance saved successfully.',
                'session_id' => $session->id,
            ]);
        }

        return back()->with('success', 'Attendance saved successfully.');
    }

    /**
     * Get computed attendance percentages using SQL aggregate queries.
     */
    public function analytics(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AttendanceRecord::class);

        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'student_id' => ['nullable', 'string'],
            'class_group_id' => ['nullable', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $institutionId = $user->institution_id;

        $startDate = ! empty($validated['start_date']) ? Carbon::parse($validated['start_date']) : null;
        $endDate = ! empty($validated['end_date']) ? Carbon::parse($validated['end_date']) : null;

        if (! empty($validated['student_id'])) {
            $student = Student::where('institution_id', $institutionId)->findOrFail($validated['student_id']);
            Gate::authorize('view', $student);

            $data = $this->analyticsService->computeStudentPercentage(
                $student->id,
                $startDate,
                $endDate,
                $institutionId
            );

            return response()->json($data);
        }

        if (! empty($validated['class_group_id'])) {
            if (! $user->can('attendance:view') && ! $user->isTeacher()) {
                abort(403, 'Unauthorized to view class attendance analytics.');
            }

            $classGroup = ClassGroup::where('institution_id', $institutionId)->findOrFail($validated['class_group_id']);

            if ($user->isTeacher() && ! $user->can('attendance:view')) {
                $teacher = $user->teacherProfile ?? Teacher::where('user_id', $user->id)->first();
                $teachesClass = $teacher && $classGroup->teachers()->where('teachers.id', $teacher->id)->exists();
                if (! $teachesClass) {
                    abort(403, 'Unauthorized to view analytics for an unassigned class.');
                }
            }

            $data = $this->analyticsService->computeClassPercentage(
                $classGroup->id,
                $startDate,
                $endDate,
                $institutionId
            );

            return response()->json($data);
        }

        if (! $user->can('attendance:view')) {
            abort(403, 'Unauthorized to view institution-wide attendance analytics.');
        }

        $periodStart = $startDate ?: Carbon::now()->startOfMonth();
        $periodEnd = $endDate ?: Carbon::now()->endOfMonth();

        $data = $this->analyticsService->computePeriodPercentage($institutionId, $periodStart, $periodEnd);

        return response()->json($data);
    }

    /**
     * Get repeated-absence alerts for dashboard.
     */
    public function flaggedAbsences(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->can('attendance:view')) {
            abort(403, 'Unauthorized to view institution-wide repeated absence alerts.');
        }

        $threshold = max(1, min(100, (int) ($request->input('threshold', 3))));
        $institutionId = $user->institution_id;

        $flagged = $this->analyticsService->detectRepeatedAbsences($institutionId, $threshold);

        return response()->json([
            'threshold' => $threshold,
            'flagged_students' => $flagged,
        ]);
    }
}
