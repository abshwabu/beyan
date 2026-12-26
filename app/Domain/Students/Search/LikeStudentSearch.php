<?php

namespace App\Domain\Students\Search;

use App\Domain\Students\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class LikeStudentSearch implements StudentSearchInterface
{
    /**
     * Perform indexed LIKE prefix search and filtration.
     */
    public function search(array $filters): LengthAwarePaginator
    {
        $query = Student::query()
            ->with(['guardians', 'currentEnrollment', 'classGroups', 'teachers']);

        $user = auth()->user();

        // Enforce role-based student isolation for users without universal students:view permission
        if ($user && ! $user->can('students:view')) {
            if ($user->isTeacher()) {
                $query->whereHas('teachers', function ($q) use ($user) {
                    $q->where('users.id', $user->id);
                });
            } elseif ($user->hasRole('Student')) {
                $query->where('user_id', $user->id);
            } elseif ($user->hasRole('Guardian')) {
                $query->where(function ($q) use ($user) {
                    $q->where('guardian_id', $user->id)
                        ->orWhereHas('guardians', fn ($gq) => $gq->where('guardians.user_id', $user->id));
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        // Filter by Status (uses composite index: institution_id, status)
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        // Filter by Class Enrollment (supports both ClassGroup and StudentEnrollment)
        if (! empty($filters['class'])) {
            $className = $filters['class'];
            $query->where(function ($q) use ($className) {
                $q->whereHas('classGroups', function ($cg) use ($className) {
                    $cg->where('class_groups.name', $className)
                        ->orWhere('class_groups.id', $className);
                })->orWhereHas('currentEnrollment', function ($ce) use ($className) {
                    $ce->where('class_name', $className);
                });
            });
        }

        // Filter by Teacher
        if (! empty($filters['teacher_id'])) {
            $teacherId = $filters['teacher_id'];
            $query->whereHas('teachers', function ($q) use ($teacherId) {
                $q->where('users.id', $teacherId);
            });
        }

        // Search by Name or ID Code (uses composite index: institution_id, full_name and unique student_code index)
        if (! empty($filters['search'])) {
            $term = trim($filters['search']);
            $query->where(function ($sub) use ($term) {
                $sub->where('full_name', 'LIKE', "{$term}%")
                    ->orWhere('student_code', 'LIKE', "{$term}%")
                    ->orWhere('admission_number', 'LIKE', "{$term}%");
            });
        }

        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 15)));

        return $query->orderBy('full_name', 'asc')->paginate($perPage);
    }
}
