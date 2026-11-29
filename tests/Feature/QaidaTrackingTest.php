<?php

namespace Tests\Feature;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\RolePermissionMatrix;
use App\Domain\Hifz\Models\QaidaEntry;
use App\Domain\Institution\Models\Institution;
use App\Domain\Institution\Tenancy\TenantManager;
use App\Domain\Students\Models\Student;
use App\Domain\Teachers\Models\Teacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class QaidaTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected Institution $institution;

    protected User $teacherUser;

    protected Teacher $teacher;

    protected Student $student;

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
            'name' => 'Ustaz Bilal',
            'email' => 'bilal@beyan.edu.et',
            'role' => 'teacher',
            'password' => bcrypt('password'),
        ]);
        $this->teacherUser->assignRole('Teacher');

        $this->teacher = Teacher::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->teacherUser->id,
            'full_name' => 'Ustaz Bilal',
            'email' => 'bilal@beyan.edu.et',
            'status' => 'active',
        ]);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'first_name' => 'Anas',
            'last_name' => 'Ahmed',
            'full_name' => 'Anas Ahmed',
            'date_of_birth' => '2018-04-12',
            'gender' => 'male',
            'admission_date' => '2025-09-01',
            'status' => 'active',
        ]);
        $this->student->teachers()->attach($this->teacherUser->id, ['institution_id' => $this->institution->id]);
    }

    public function test_qaida_fast_entry_returns_18_lessons_and_auto_advances_completed_lesson(): void
    {
        $this->actingAs($this->teacherUser);

        $initial = $this->getJson(route('qaida.fast-entry', ['student_id' => $this->student->id]));
        $initial->assertOk();
        $initial->assertJsonCount(18, 'lessons');

        // Record Lesson 1 as completed
        $storeResponse = $this->post(route('qaida.entries.store'), [
            'student_id' => $this->student->id,
            'date' => '2026-11-29',
            'lesson_number' => 1,
            'entry_type' => 'new_lesson',
            'line_or_page' => 'Full Lesson',
            'lesson_completed' => true,
            'quality_rating' => 'excellent',
            'mistakes_count' => 0,
            'teacher_comment' => 'Great letter recognition',
        ]);

        $storeResponse->assertRedirect(route('qaida.index'));
        $storeResponse->assertSessionHas('success');

        $this->assertDatabaseHas('qaida_entries', [
            'student_id' => $this->student->id,
            'lesson_number' => 1,
            'lesson_completed' => true,
        ]);

        // Next fast entry should suggest Lesson 2 and list Lesson 1 in completed_lessons
        $next = $this->getJson(route('qaida.fast-entry', ['student_id' => $this->student->id]));
        $next->assertOk();
        $next->assertJsonPath('last_entry.suggested_lesson', 2);
        $next->assertJsonPath('completed_lessons.0', 1);
    }

    public function test_qaida_rejects_lesson_number_outside_1_to_18(): void
    {
        $this->actingAs($this->teacherUser);

        $response = $this->post(route('qaida.entries.store'), [
            'student_id' => $this->student->id,
            'date' => '2026-11-29',
            'lesson_number' => 19,
            'entry_type' => 'new_lesson',
        ]);

        $response->assertSessionHasErrors('lesson_number');
    }

    public function test_owner_without_teacher_profile_can_record_qaida_entry(): void
    {
        $owner = User::create([
            'institution_id' => $this->institution->id,
            'name' => 'Madrasa Owner',
            'email' => 'owner@beyan.edu.et',
            'role' => 'owner',
            'password' => bcrypt('password'),
        ]);
        $owner->assignRole('Owner');

        $this->actingAs($owner);

        $response = $this->post(route('qaida.entries.store'), [
            'student_id' => $this->student->id,
            'date' => '2026-11-29',
            'lesson_number' => 4,
            'entry_type' => 'revision',
            'quality_rating' => 'good',
            'mistakes_count' => 1,
        ]);

        $response->assertRedirect(route('qaida.index'));
        $this->assertDatabaseHas('qaida_entries', [
            'student_id' => $this->student->id,
            'lesson_number' => 4,
            'entry_type' => 'revision',
        ]);
    }
}
