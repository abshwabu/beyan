<?php

namespace App\Domain\Academics\Http\Controllers;

use App\Domain\Academics\Models\ClassGroup;
use App\Domain\Academics\Models\Course;
use App\Domain\Academics\Models\Curriculum;
use App\Domain\Academics\Models\CurriculumPart;
use App\Domain\Academics\Models\ProgressLog;
use App\Domain\Students\Models\Student;
use App\Domain\Teachers\Models\Teacher;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CurriculumController extends Controller
{
    /**
     * List all curriculums grouped/filterable by course.
     */
    public function index(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:view') && ! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to view curriculums.');
        }

        $institutionId = $user->institution_id;

        $curriculums = Curriculum::where('institution_id', $institutionId)
            ->with(['course', 'creator', 'parts'])
            ->when($request->filled('course_id'), fn ($q) => $q->where('course_id', $request->input('course_id')))
            ->latest()
            ->get();

        $courses = Course::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        if ($request->wantsJson()) {
            return response()->json([
                'curriculums' => $curriculums,
                'courses' => $courses,
            ]);
        }

        return Inertia::render('Academics/Curriculums/Index', [
            'curriculums' => $curriculums,
            'courses' => $courses,
            'filters' => $request->only(['course_id']),
        ]);
    }

    /**
     * Create a new curriculum for a course with optional initial parts.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isTeacher() && ! $user->isOwner()) {
            abort(403, 'Unauthorized to create curriculums.');
        }

        $institutionId = $user->institution_id;

        $validated = $request->validate([
            'course_id' => [
                'required',
                'string',
                Rule::exists('courses', 'id')->where('institution_id', $institutionId),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'parts' => ['nullable', 'array'],
            'parts.*.title' => ['required_with:parts', 'string', 'max:255'],
            'parts.*.description' => ['nullable', 'string', 'max:1000'],
        ]);

        $curriculum = DB::transaction(function () use ($validated, $institutionId, $user) {
            $curr = Curriculum::create([
                'institution_id' => $institutionId,
                'course_id' => $validated['course_id'],
                'created_by' => $user->id,
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'is_active' => true,
            ]);

            $order = 1;
            foreach ($validated['parts'] ?? [] as $partData) {
                $title = trim((string) ($partData['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                $curr->parts()->create([
                    'institution_id' => $institutionId,
                    'sort_order' => $order++,
                    'title' => $title,
                    'description' => $partData['description'] ?? null,
                ]);
            }

            return $curr->load(['course', 'parts']);
        });

        if ($request->wantsJson()) {
            return response()->json([
                'message' => "Curriculum '{$curriculum->title}' created successfully.",
                'curriculum' => $curriculum,
            ], 201);
        }

        return redirect()->route('curriculums.show', $curriculum->id)
            ->with('success', "Curriculum '{$curriculum->title}' created successfully.");
    }

    /**
     * Show a single curriculum, its parts, and recent progress logs.
     */
    public function show(Request $request, string $id): Response|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:view') && ! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to view curriculum details.');
        }

        $institutionId = $user->institution_id;

        $curriculum = Curriculum::where('institution_id', $institutionId)
            ->with(['course', 'creator', 'parts'])
            ->findOrFail($id);

        $logs = ProgressLog::where('institution_id', $institutionId)
            ->where('curriculum_id', $curriculum->id)
            ->with(['student', 'classGroup', 'part', 'recorder'])
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        if ($request->wantsJson()) {
            return response()->json([
                'curriculum' => $curriculum,
                'logs' => $logs,
            ]);
        }

        return Inertia::render('Academics/Curriculums/Show', [
            'curriculum' => $curriculum,
            'logs' => $logs,
        ]);
    }

    /**
     * Delete a curriculum.
     */
    public function destroy(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isTeacher() && ! $user->isOwner()) {
            abort(403, 'Unauthorized to delete curriculums.');
        }

        $institutionId = $user->institution_id;

        $curriculum = Curriculum::where('institution_id', $institutionId)->findOrFail($id);
        $title = $curriculum->title;
        $curriculum->delete();

        if ($request->wantsJson()) {
            return response()->json(['message' => "Curriculum '{$title}' deleted."]);
        }

        return redirect()->route('curriculums.index')
            ->with('success', "Curriculum '{$title}' deleted successfully.");
    }

    /**
     * Add a new small part to an existing curriculum.
     */
    public function storePart(Request $request, string $curriculumId): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isTeacher() && ! $user->isOwner()) {
            abort(403, 'Unauthorized to manage curriculum parts.');
        }

        $institutionId = $user->institution_id;

        $curriculum = Curriculum::where('institution_id', $institutionId)->findOrFail($curriculumId);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $nextOrder = ((int) $curriculum->parts()->max('sort_order')) + 1;

        $part = $curriculum->parts()->create([
            'institution_id' => $institutionId,
            'sort_order' => $nextOrder,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
        ]);

        if ($request->wantsJson()) {
            return response()->json($part, 201);
        }

        return redirect()->back()->with('success', "Added part '{$part->title}'.");
    }

    /**
     * Remove a part from a curriculum.
     */
    public function destroyPart(Request $request, string $curriculumId, string $partId): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isTeacher() && ! $user->isOwner()) {
            abort(403, 'Unauthorized to delete curriculum parts.');
        }

        $institutionId = $user->institution_id;

        $part = CurriculumPart::where('institution_id', $institutionId)
            ->where('curriculum_id', $curriculumId)
            ->findOrFail($partId);

        $part->delete();

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Part removed.']);
        }

        return redirect()->back()->with('success', 'Curriculum part removed.');
    }

    /**
     * Display the Student & Class Progress Tracker (supports both Curriculum Parts and Custom Comments).
     */
    public function tracker(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:view') && ! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to access progress tracker.');
        }

        $institutionId = $user->institution_id;

        $courses = Course::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->with(['curriculums' => fn ($q) => $q->where('is_active', true)->with('parts')->orderBy('title')])
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $classes = ClassGroup::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->with(['course', 'activeEnrollments.student'])
            ->orderBy('name')
            ->get()
            ->map(function (ClassGroup $c) {
                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'course_id' => $c->course_id,
                    'course_name' => $c->course?->name,
                    'students' => $c->activeEnrollments
                        ->map(fn ($enr) => $enr->student ? [
                            'id' => $enr->student->id,
                            'full_name' => $enr->student->full_name ?: $enr->student->name,
                            'student_code' => $enr->student->student_code,
                        ] : null)
                        ->filter()
                        ->values(),
                ];
            });

        $students = Student::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'student_code']);

        $logs = ProgressLog::where('institution_id', $institutionId)
            ->with(['student', 'classGroup', 'course', 'curriculum', 'part', 'recorder'])
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->input('student_id')))
            ->when($request->filled('class_group_id'), fn ($q) => $q->where('class_group_id', $request->input('class_group_id')))
            ->when($request->filled('curriculum_id'), fn ($q) => $q->where('curriculum_id', $request->input('curriculum_id')))
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $payload = [
            'courses' => $courses,
            'classes' => $classes,
            'students' => $students,
            'logs' => $logs,
            'filters' => $request->only(['student_id', 'class_group_id', 'curriculum_id']),
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('Academics/Curriculums/Tracker', $payload);
    }

    /**
     * Record progress for a single student OR an entire class (via curriculum part OR custom comment).
     */
    public function storeProgress(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('academics:manage') && ! $user->isTeacher() && ! $user->isOwner()) {
            abort(403, 'Unauthorized to record curriculum progress.');
        }

        $institutionId = $user->institution_id;

        $validated = $request->validate([
            'target_type' => ['required', 'string', 'in:student,class'],
            'student_id' => ['required_if:target_type,student', 'nullable', 'string', Rule::exists('students', 'id')->where('institution_id', $institutionId)],
            'class_group_id' => ['required_if:target_type,class', 'nullable', 'string', Rule::exists('class_groups', 'id')->where('institution_id', $institutionId)],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['string', Rule::exists('students', 'id')->where('institution_id', $institutionId)],
            'course_id' => ['nullable', 'string', Rule::exists('courses', 'id')->where('institution_id', $institutionId)],
            'curriculum_id' => ['nullable', 'string', Rule::exists('curriculums', 'id')->where('institution_id', $institutionId)],
            'curriculum_part_id' => ['nullable', 'string', Rule::exists('curriculum_parts', 'id')->where('institution_id', $institutionId)],
            'date' => ['required', 'date'],
            'status' => ['required', 'string', 'in:not_started,in_progress,completed,needs_review'],
            'custom_comment' => ['nullable', 'string', 'max:2000'],
        ]);

        if (empty($validated['curriculum_part_id']) && empty(trim((string) ($validated['custom_comment'] ?? '')))) {
            throw ValidationException::withMessages([
                'custom_comment' => ['Please select a curriculum part or enter a custom progress comment.'],
            ]);
        }

        // Resolve target student IDs
        $targetStudentIds = [];
        $classGroupId = null;

        if ($validated['target_type'] === 'class') {
            $classGroup = ClassGroup::where('institution_id', $institutionId)
                ->with('activeEnrollments')
                ->findOrFail($validated['class_group_id']);

            $classGroupId = $classGroup->id;
            $validated['course_id'] = $validated['course_id'] ?: $classGroup->course_id;

            $targetStudentIds = ! empty($validated['student_ids'])
                ? $validated['student_ids']
                : $classGroup->activeEnrollments->pluck('student_id')->all();

            if (empty($targetStudentIds)) {
                throw ValidationException::withMessages([
                    'class_group_id' => ['This class has no active enrolled students to track.'],
                ]);
            }
        } else {
            $student = Student::where('institution_id', $institutionId)->findOrFail($validated['student_id']);
            $targetStudentIds = [$student->id];
        }

        $teacherId = $user->teacherProfile?->id ?? Teacher::where('user_id', $user->id)->value('id');

        $createdCount = DB::transaction(function () use ($targetStudentIds, $validated, $institutionId, $classGroupId, $teacherId, $user) {
            $count = 0;
            foreach ($targetStudentIds as $sid) {
                ProgressLog::create([
                    'institution_id' => $institutionId,
                    'course_id' => $validated['course_id'] ?? null,
                    'class_group_id' => $classGroupId,
                    'curriculum_id' => $validated['curriculum_id'] ?? null,
                    'curriculum_part_id' => $validated['curriculum_part_id'] ?? null,
                    'student_id' => $sid,
                    'teacher_id' => $teacherId,
                    'recorded_by' => $user->id,
                    'date' => $validated['date'],
                    'status' => $validated['status'],
                    'custom_comment' => $validated['custom_comment'] ?? null,
                ]);
                $count++;
            }

            return $count;
        });

        if ($request->wantsJson()) {
            return response()->json([
                'message' => "Recorded progress for {$createdCount} student(s).",
                'count' => $createdCount,
            ], 201);
        }

        return redirect()->route('curriculums.tracker')
            ->with('success', "Progress recorded for {$createdCount} student(s).");
    }
}
