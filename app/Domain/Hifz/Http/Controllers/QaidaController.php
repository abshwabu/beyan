<?php

namespace App\Domain\Hifz\Http\Controllers;

use App\Domain\Auth\Models\User;
use App\Domain\Hifz\Models\HifzEntry;
use App\Domain\Hifz\Models\QaidaEntry;
use App\Domain\Students\Models\Student;
use App\Domain\Teachers\Models\Teacher;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class QaidaController extends Controller
{
    /**
     * List Qaida lesson progress entries with filters.
     */
    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', HifzEntry::class);

        /** @var User $user */
        $user = $request->user();

        $query = QaidaEntry::query()
            ->with(['student', 'teacher.user'])
            ->orderByDesc('date')
            ->orderByDesc('created_at');

        if (! $user->can('hifz:view')) {
            if ($user->isTeacher()) {
                $assignedStudentIds = $user->assignedStudents()->pluck('students.id');
                $query->whereIn('student_id', $assignedStudentIds);
            } elseif ($user->hasRole('Student')) {
                $studentIds = Student::where('user_id', $user->id)->pluck('id');
                $query->whereIn('student_id', $studentIds);
            } elseif ($user->hasRole('Guardian')) {
                $studentIds = Student::where('guardian_id', $user->id)
                    ->orWhereHas('guardians', fn ($q) => $q->where('guardians.user_id', $user->id))
                    ->pluck('id');
                $query->whereIn('student_id', $studentIds);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($request->filled('student_id')) {
            $query->where('student_id', $request->input('student_id'));
        }

        if ($request->filled('entry_type')) {
            $query->where('entry_type', $request->input('entry_type'));
        }

        if ($request->filled('lesson_number')) {
            $query->where('lesson_number', (int) $request->input('lesson_number'));
        }

        $entries = $query->paginate(25)->withQueryString();

        if ($request->wantsJson()) {
            return response()->json($entries);
        }

        return Inertia::render('Hifz/QaidaIndex', [
            'entries' => $entries,
            'lessons' => QaidaEntry::lessons(),
            'filters' => $request->only(['student_id', 'entry_type', 'lesson_number']),
        ]);
    }

    /**
     * Fast Qaida entry screen for teachers: pick student, tap lesson 1-18, rate, save.
     */
    public function fastEntry(Request $request): Response|JsonResponse
    {
        Gate::authorize('create', HifzEntry::class);

        /** @var User $user */
        $user = $request->user();

        if ($user->isTeacher() && ! $user->can('students:view')) {
            $students = $user->assignedStudents()
                ->where('students.status', 'active')
                ->select(['students.id', 'students.full_name', 'students.student_code'])
                ->get();
        } else {
            $students = Student::query()
                ->where('status', 'active')
                ->select(['id', 'full_name', 'student_code'])
                ->orderBy('full_name')
                ->get();
        }

        $requestedStudentId = $request->input('student_id');
        $allowedIds = $students->pluck('id');
        $selectedStudentId = ($requestedStudentId && $allowedIds->contains($requestedStudentId))
            ? $requestedStudentId
            : ($students->first()?->id ?? '');
        $lastEntry = null;
        $completedLessons = [];

        if ($selectedStudentId) {
            $completedLessons = QaidaEntry::query()
                ->where('student_id', $selectedStudentId)
                ->where('lesson_completed', true)
                ->distinct()
                ->pluck('lesson_number')
                ->map(fn ($n) => (int) $n)
                ->values()
                ->all();

            $latest = QaidaEntry::query()
                ->where('student_id', $selectedStudentId)
                ->orderByDesc('date')
                ->orderByDesc('created_at')
                ->first();

            if ($latest) {
                $suggestedLesson = $latest->lesson_completed
                    ? min(QaidaEntry::TOTAL_LESSONS, $latest->lesson_number + 1)
                    : $latest->lesson_number;

                $lastEntry = [
                    'lesson_number' => $latest->lesson_number,
                    'entry_type' => $latest->entry_type,
                    'lesson_completed' => $latest->lesson_completed,
                    'suggested_lesson' => $suggestedLesson,
                    'date' => $latest->date->toDateString(),
                ];
            }
        }

        $payload = [
            'students' => $students,
            'lessons' => QaidaEntry::lessons(),
            'last_entry' => $lastEntry,
            'completed_lessons' => $completedLessons,
            'selected_student_id' => $selectedStudentId,
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('Hifz/QaidaFastEntry', $payload);
    }

    /**
     * Store a new Qaida progress entry.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $institutionId = $user->institution_id;

        $validated = $request->validate([
            'student_id' => ['required', 'string'],
            'teacher_id' => ['nullable', 'string', Rule::exists('teachers', 'id')->where('institution_id', $institutionId)],
            'date' => ['required', 'date'],
            'lesson_number' => ['required', 'integer', 'min:1', 'max:'.QaidaEntry::TOTAL_LESSONS],
            'entry_type' => ['required', 'string', 'in:new_lesson,revision,test'],
            'line_or_page' => ['nullable', 'string', 'max:120'],
            'lesson_completed' => ['nullable', 'boolean'],
            'quality_rating' => ['nullable', 'string', 'in:excellent,very_good,good,needs_practice'],
            'mistakes_count' => ['nullable', 'integer', 'min:0'],
            'teacher_comment' => ['nullable', 'string', 'max:1000'],
        ]);

        // Authorize BEFORE any database writes
        $student = Student::findOrFail($validated['student_id']);
        Gate::authorize('record', [HifzEntry::class, $student]);

        if (empty($validated['teacher_id'])) {
            $teacher = $user->teacherProfile
                ?? Teacher::where('user_id', $user->id)->first()
                ?? Teacher::firstOrCreate(
                    [
                        'institution_id' => $institutionId,
                        'user_id' => $user->id,
                    ],
                    [
                        'full_name' => $user->name,
                        'specialization' => 'Qaida & Qur\'an Instructor',
                        'status' => 'active',
                    ]
                );
            $validated['teacher_id'] = $teacher->id;
        }

        $entry = QaidaEntry::create([
            'institution_id' => $student->institution_id,
            'student_id' => $student->id,
            'teacher_id' => $validated['teacher_id'],
            'date' => $validated['date'],
            'lesson_number' => (int) $validated['lesson_number'],
            'entry_type' => $validated['entry_type'],
            'line_or_page' => $validated['line_or_page'] ?? null,
            'lesson_completed' => (bool) ($validated['lesson_completed'] ?? false),
            'quality_rating' => $validated['quality_rating'] ?? 'good',
            'mistakes_count' => (int) ($validated['mistakes_count'] ?? 0),
            'teacher_comment' => $validated['teacher_comment'] ?? null,
        ]);

        $entry->load(['student', 'teacher.user']);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Qaida entry recorded successfully.',
                'entry' => $entry,
            ], 201);
        }

        return redirect()->route('qaida.index')
            ->with('success', "Qaida Lesson {$entry->lesson_number} recorded successfully for {$student->full_name}.");
    }
}
