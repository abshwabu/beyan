<?php

namespace Tests\Feature;

use App\Domain\Academics\Models\ClassEnrollment;
use App\Domain\Academics\Models\ClassGroup;
use App\Domain\Academics\Models\Course;
use App\Domain\Academics\Services\TimetableConflictService;
use App\Domain\Auth\Models\User;
use App\Domain\Institution\Models\Institution;
use App\Domain\Institution\Tenancy\TenantManager;
use App\Domain\Students\Models\Student;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ClassEnrollmentHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected Institution $institution;

    protected Course $course;

    protected ClassGroup $classGroup1;

    protected ClassGroup $classGroup2;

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
            'locale' => 'am',
            'status' => 'active',
            'subscription_plan' => 'standard',
        ]);

        app(TenantManager::class)->setTenant($this->institution);

        $this->course = Course::create([
            'institution_id' => $this->institution->id,
            'name' => 'Hifz Program',
            'code' => 'HIFZ-101',
        ]);

        $this->classGroup1 = ClassGroup::create([
            'institution_id' => $this->institution->id,
            'course_id' => $this->course->id,
            'name' => 'Hifz Level 1 - Juz Amma',
            'capacity' => 15,
        ]);

        $this->classGroup2 = ClassGroup::create([
            'institution_id' => $this->institution->id,
            'course_id' => $this->course->id,
            'name' => 'Hifz Level 2 - Juz Tabarak',
            'capacity' => 15,
        ]);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'full_name' => 'Ibrahim Tariq',
            'status' => 'active',
        ]);
    }

    public function test_transferring_a_student_to_another_class_keeps_their_old_enrollment_history(): void
    {
        // 1. Initial enrollment in Level 1
        $initialEnrollment = ClassEnrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_group_id' => $this->classGroup1->id,
            'start_date' => '2026-01-10',
            'end_date' => null,
            'status' => 'enrolled',
            'notes' => 'Initial admission enrollment',
        ]);

        $conflictService = app(TimetableConflictService::class);

        // 2. Transfer student to Level 2 effective 2026-06-15
        $newEnrollment = $conflictService->transferStudent(
            $this->student,
            $this->classGroup2,
            '2026-06-15',
            'Promoted to Juz Tabarak after evaluation'
        );

        // 3. Verify old enrollment was updated, NEVER deleted
        $initialEnrollment->refresh();
        $this->assertEquals('transferred', $initialEnrollment->status);
        $this->assertEquals('2026-06-15', $initialEnrollment->end_date->format('Y-m-d'));
        $this->assertEquals('Initial admission enrollment', $initialEnrollment->notes);

        // 4. Verify new enrollment is active
        $this->assertEquals($this->classGroup2->id, $newEnrollment->class_group_id);
        $this->assertEquals('enrolled', $newEnrollment->status);
        $this->assertEquals('2026-06-15', $newEnrollment->start_date->format('Y-m-d'));
        $this->assertNull($newEnrollment->end_date);
        $this->assertEquals('Promoted to Juz Tabarak after evaluation', $newEnrollment->notes);

        // 5. Total enrollment history records preserved
        $allEnrollments = ClassEnrollment::where('student_id', $this->student->id)->orderBy('start_date')->get();
        $this->assertCount(2, $allEnrollments);
        $this->assertEquals($this->classGroup1->id, $allEnrollments[0]->class_group_id);
        $this->assertEquals($this->classGroup2->id, $allEnrollments[1]->class_group_id);
    }

    protected function actingAsAdmin(): User
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->institution->id);
        $this->seed(RolePermissionSeeder::class);

        $admin = User::withoutInstitutionScope()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Admin Staff',
            'email' => 'admin@beyan.edu.et',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);
        $admin->assignRole('Admin');
        $this->actingAs($admin);

        return $admin;
    }

    public function test_registering_student_with_class_group_id_attaches_class_enrollment_and_student_enrollment(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson(route('students.store'), [
            'full_name' => 'Amina Yusuf',
            'gender' => 'female',
            'admission_date' => '2026-03-01',
            'class_group_id' => $this->classGroup1->id,
        ]);

        $response->assertStatus(201);
        $student = Student::findOrFail($response->json('id'));

        $this->assertCount(1, $student->classGroups);
        $this->assertEquals($this->classGroup1->id, $student->classGroups->first()->id);
        $this->assertEquals(1, $this->classGroup1->activeEnrollments()->count());
        $this->assertNotNull($student->currentEnrollment);
        $this->assertEquals($this->classGroup1->name, $student->currentEnrollment->class_name);
    }

    public function test_transferring_student_by_class_group_id_updates_both_class_and_student_enrollments(): void
    {
        $this->actingAsAdmin();

        $regResponse = $this->postJson(route('students.store'), [
            'full_name' => 'Bilal Ahmed',
            'gender' => 'male',
            'admission_date' => '2026-01-15',
            'class_group_id' => $this->classGroup1->id,
        ]);
        $regResponse->assertStatus(201);
        $student = Student::findOrFail($regResponse->json('id'));

        $transferResponse = $this->postJson(route('students.transfer', $student->id), [
            'class_group_id' => $this->classGroup2->id,
            'transfer_date' => '2026-05-01',
            'notes' => 'Promoted to Level 2',
        ]);
        $transferResponse->assertOk();

        $student->refresh();
        $this->assertCount(1, $student->classGroups);
        $this->assertEquals($this->classGroup2->id, $student->classGroups->first()->id);
        $this->assertEquals(0, $this->classGroup1->activeEnrollments()->count());
        $this->assertEquals(1, $this->classGroup2->activeEnrollments()->count());
        $this->assertEquals($this->classGroup2->name, $student->currentEnrollment->class_name);
        $this->assertCount(2, $student->classEnrollments);
    }

    public function test_enrolling_and_unenrolling_student_from_class_group_and_filtering_roster(): void
    {
        $this->actingAsAdmin();

        $enrollResponse = $this->postJson(route('classes.enroll', $this->classGroup1->id), [
            'student_id' => $this->student->id,
            'start_date' => '2026-02-01',
        ]);
        $enrollResponse->assertStatus(201);

        $this->assertEquals(1, $this->classGroup1->activeEnrollments()->count());
        $this->assertTrue($this->student->classGroups()->where('class_groups.id', $this->classGroup1->id)->exists());

        // Duplicate active enrollment is rejected
        $duplicateResponse = $this->postJson(route('classes.enroll', $this->classGroup1->id), [
            'student_id' => $this->student->id,
        ]);
        $duplicateResponse->assertStatus(422);

        // Filtering students by class name finds the enrolled student
        $rosterResponse = $this->getJson(route('students.index', ['class' => $this->classGroup1->name]));
        $rosterResponse->assertOk();
        $this->assertCount(1, $rosterResponse->json('data'));
        $this->assertEquals($this->student->id, $rosterResponse->json('data.0.id'));

        // Unenroll preserves history as dropped
        $unenrollResponse = $this->deleteJson(route('classes.unenroll', [$this->classGroup1->id, $this->student->id]));
        $unenrollResponse->assertOk();

        $this->assertEquals(0, $this->classGroup1->activeEnrollments()->count());
        $this->assertDatabaseHas('class_enrollments', [
            'student_id' => $this->student->id,
            'class_group_id' => $this->classGroup1->id,
            'status' => 'dropped',
        ]);
    }
}
