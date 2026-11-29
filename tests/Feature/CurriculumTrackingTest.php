<?php

namespace Tests\Feature;

use App\Domain\Academics\Models\ClassEnrollment;
use App\Domain\Academics\Models\ClassGroup;
use App\Domain\Academics\Models\Course;
use App\Domain\Academics\Models\Curriculum;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\RolePermissionMatrix;
use App\Domain\Institution\Models\Institution;
use App\Domain\Institution\Tenancy\TenantManager;
use App\Domain\Students\Models\Student;
use App\Domain\Teachers\Models\Teacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CurriculumTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected Institution $institution;

    protected User $teacherUser;

    protected Course $course;

    protected ClassGroup $classGroup;

    protected Student $studentA;

    protected Student $studentB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = Institution::create([
            'name' => 'Beyan Academy',
            'slug' => 'beyan',
            'contact' => ['email' => 'admin@beyan.edu.et'],
            'mode' => 'physical',
            'timezone' => 'Africa/Addis_Ababa',
            'currency' => 'ETB',
            'locale' => 'en',
            'status' => 'active',
            'subscription_plan' => 'standard',
        ]);

        app(TenantManager::class)->setTenant($this->institution);

        $matrix = new RolePermissionMatrix;
        $matrix->seedPermissions();
        $matrix->seedInstitutionRoles($this->institution->id);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->institution->id);

        $this->teacherUser = User::create([
            'institution_id' => $this->institution->id,
            'name' => 'Ustaz Omar',
            'email' => 'omar@beyan.edu.et',
            'role' => 'teacher',
            'password' => bcrypt('password'),
        ]);
        $this->teacherUser->assignRole('Teacher');

        Teacher::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->teacherUser->id,
            'full_name' => 'Ustaz Omar',
            'email' => 'omar@beyan.edu.et',
            'status' => 'active',
        ]);

        $this->course = Course::create([
            'institution_id' => $this->institution->id,
            'name' => 'Tajweed & Fiqh',
            'code' => 'TAJ-201',
            'level' => 'beginner',
            'status' => 'active',
        ]);

        $this->classGroup = ClassGroup::create([
            'institution_id' => $this->institution->id,
            'course_id' => $this->course->id,
            'name' => 'Evening Tajweed Class',
            'capacity' => 25,
            'type' => 'physical',
            'status' => 'active',
        ]);

        $this->studentA = Student::create([
            'institution_id' => $this->institution->id,
            'full_name' => 'Yusuf Ali',
            'gender' => 'male',
            'status' => 'active',
        ]);

        $this->studentB = Student::create([
            'institution_id' => $this->institution->id,
            'full_name' => 'Maryam Hassan',
            'gender' => 'female',
            'status' => 'active',
        ]);

        ClassEnrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentA->id,
            'class_group_id' => $this->classGroup->id,
            'start_date' => '2026-09-01',
            'status' => 'enrolled',
        ]);

        ClassEnrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentB->id,
            'class_group_id' => $this->classGroup->id,
            'start_date' => '2026-09-01',
            'status' => 'enrolled',
        ]);
    }

    public function test_one_course_can_have_multiple_curriculums_with_small_parts(): void
    {
        $this->actingAs($this->teacherUser);

        $this->post(route('curriculums.store'), [
            'course_id' => $this->course->id,
            'title' => 'Kids Track',
            'parts' => [
                ['title' => 'Part 1: Throat Letters'],
                ['title' => 'Part 2: Noon Sakinah'],
            ],
        ])->assertRedirect();

        $this->post(route('curriculums.store'), [
            'course_id' => $this->course->id,
            'title' => 'Adults Intensive Track',
            'parts' => [
                ['title' => 'Unit 1: Makharij & Sifaat'],
            ],
        ])->assertRedirect();

        $this->assertCount(2, $this->course->curriculums()->get());
        $kids = Curriculum::where('title', 'Kids Track')->first();
        $this->assertCount(2, $kids->parts);
    }

    public function test_teacher_can_track_class_and_student_progress_through_curriculum_parts(): void
    {
        $this->actingAs($this->teacherUser);

        $curriculum = Curriculum::create([
            'institution_id' => $this->institution->id,
            'course_id' => $this->course->id,
            'created_by' => $this->teacherUser->id,
            'title' => 'Standard Track',
        ]);

        $part1 = $curriculum->parts()->create([
            'institution_id' => $this->institution->id,
            'sort_order' => 1,
            'title' => 'Part 1: Madd Asli',
        ]);

        // Bulk track entire class on Part 1
        $response = $this->post(route('curriculums.progress.store'), [
            'target_type' => 'class',
            'class_group_id' => $this->classGroup->id,
            'course_id' => $this->course->id,
            'curriculum_id' => $curriculum->id,
            'curriculum_part_id' => $part1->id,
            'date' => '2026-11-29',
            'status' => 'completed',
        ]);

        $response->assertRedirect(route('curriculums.tracker'));

        $this->assertDatabaseHas('curriculum_progress_logs', [
            'student_id' => $this->studentA->id,
            'class_group_id' => $this->classGroup->id,
            'curriculum_part_id' => $part1->id,
            'status' => 'completed',
        ]);

        $this->assertDatabaseHas('curriculum_progress_logs', [
            'student_id' => $this->studentB->id,
            'class_group_id' => $this->classGroup->id,
            'curriculum_part_id' => $part1->id,
            'status' => 'completed',
        ]);
    }

    public function test_teacher_can_track_progress_with_custom_comment_when_no_curriculum_prepared(): void
    {
        $this->actingAs($this->teacherUser);

        // Neither part nor comment should fail validation
        $invalid = $this->post(route('curriculums.progress.store'), [
            'target_type' => 'student',
            'student_id' => $this->studentA->id,
            'date' => '2026-11-29',
            'status' => 'in_progress',
        ]);
        $invalid->assertSessionHasErrors('custom_comment');

        // Custom comment without curriculum succeeds
        $valid = $this->post(route('curriculums.progress.store'), [
            'target_type' => 'student',
            'student_id' => $this->studentA->id,
            'course_id' => $this->course->id,
            'date' => '2026-11-29',
            'status' => 'in_progress',
            'custom_comment' => 'Reviewed chapter 2 verbally; needs practice on Qalqalah.',
        ]);

        $valid->assertRedirect(route('curriculums.tracker'));
        $this->assertDatabaseHas('curriculum_progress_logs', [
            'student_id' => $this->studentA->id,
            'curriculum_id' => null,
            'curriculum_part_id' => null,
            'custom_comment' => 'Reviewed chapter 2 verbally; needs practice on Qalqalah.',
        ]);
    }
}
