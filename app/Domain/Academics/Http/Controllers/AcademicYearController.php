<?php

namespace App\Domain\Academics\Http\Controllers;

use App\Domain\Academics\Models\AcademicYear;
use App\Domain\Auth\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AcademicYearController extends Controller
{
    protected function authorizeView(User $user): void
    {
        if (! $user->can('academics:view') && ! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to view academic years.');
        }
    }

    protected function authorizeManage(User $user): void
    {
        if (! $user->can('academics:manage') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to manage academic years.');
        }
    }

    public function index(Request $request): JsonResponse|Response
    {
        $this->authorizeView($request->user());

        $years = AcademicYear::with('terms')->latest()->get();

        if ($request->wantsJson()) {
            return response()->json($years);
        }

        return Inertia::render('Academics/AcademicYears/Index', [
            'academicYears' => $years,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $this->authorizeManage($request->user());

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'is_current' => ['nullable', 'boolean'],
            'institution_id' => ['nullable', 'string'],
        ]);

        if (! empty($validated['is_current'])) {
            AcademicYear::where('is_current', true)->update(['is_current' => false]);
        }

        $academicYear = AcademicYear::create($validated);

        if ($request->wantsJson()) {
            return response()->json($academicYear, 201);
        }

        return redirect()->route('academic-years.index')
            ->with('success', "Academic year '{$academicYear->name}' created successfully.");
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $this->authorizeView($request->user());

        $year = AcademicYear::with('terms')->findOrFail($id);

        return response()->json($year);
    }

    public function update(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $this->authorizeManage($request->user());

        $year = AcademicYear::findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date', 'after:start_date'],
            'is_current' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['is_current'])) {
            AcademicYear::where('id', '!=', $year->id)->where('is_current', true)->update(['is_current' => false]);
        }

        $year->update($validated);

        if ($request->wantsJson()) {
            return response()->json($year);
        }

        return redirect()->route('academic-years.index')
            ->with('success', "Academic year '{$year->name}' updated successfully.");
    }

    public function destroy(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $this->authorizeManage($request->user());

        $year = AcademicYear::findOrFail($id);
        $year->delete();

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Deleted successfully']);
        }

        return redirect()->route('academic-years.index')
            ->with('success', 'Academic year deleted successfully.');
    }
}
