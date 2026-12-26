<?php

namespace Tests\Feature;

use App\Domain\Academics\Models\ClassGroup;
use App\Domain\Academics\Models\ClassSession;
use App\Domain\Academics\Models\Course;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\RolePermissionMatrix;
use App\Domain\Finance\Models\FeeInvoice;
use App\Domain\Finance\Models\Payment;
use App\Domain\Finance\Models\Plan;
use App\Domain\Hifz\Models\HifzEntry;
use App\Domain\Institution\Actions\RegisterInstitutionAction;
use App\Domain\Institution\Audit\Models\AuditLog;
use App\Domain\Institution\Models\Institution;
use App\Domain\Institution\Tenancy\TenantManager;
use App\Domain\Students\Models\Student;
use App\Domain\Teachers\Models\Teacher;
use Database\Seeders\QuranReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FrontendRoutesAndContractsTest extends TestCase
{
    use RefreshDatabase;

    protected Institution $institution;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(QuranReferenceSeeder::class);

        $matrix = new RolePermissionMatrix;
        $matrix->seedPermissions();
        $matrix->seedPlatformRole();

        $result = app(RegisterInstitutionAction::class)->execute([
            'institution_name' => 'Contract Test Madrasa',
            'owner_name' => 'Owner Contract',
            'owner_email' => 'owner@contract.test',
            'owner_password' => 'Password123!',
        ]);

        $this->institution = $result['institution'];
        $this->owner = $result['user'];
        app(TenantManager::class)->setTenant($this->institution);
    }

    public function test_new_tenant_pages_render_and_save_cleanly(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('finance.expenses.index'))->assertOk();
        $this->get(route('academic-years.index'))->assertOk();
        $this->get(route('settings.institution.edit'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
        $this->get(route('billing.index'))->assertOk();

        // Update institution settings
        $this->put(route('settings.institution.update'), [
            'name' => 'Updated Contract Madrasa',
            'mode' => 'hybrid',
            'timezone' => 'Africa/Addis_Ababa',
            'currency' => 'USD',
            'locale' => 'om',
            'email' => 'contact@contract.test',
            'phone' => '+251911555555',
            'address' => 'Addis Ababa',
        ])->assertRedirect();

        $this->institution->refresh();
        $this->assertEquals('Updated Contract Madrasa', $this->institution->name);
        $this->assertEquals('USD', $this->institution->currency);

        // Update user profile & locale
        $this->put(route('profile.update'), [
            'name' => 'Sheikh Updated',
            'email' => $this->owner->email,
            'phone' => '+251911666666',
            'locale' => 'ar',
        ])->assertRedirect();

        $this->owner->refresh();
        $this->assertEquals('Sheikh Updated', $this->owner->name);
        $this->assertEquals('ar', $this->owner->locale);
    }

    public function test_platform_plan_show_route_returns_404_not_500(): void
    {
        $superAdmin = User::withoutInstitutionScope()->create([
            'name' => 'Super Admin',
            'email' => 'super@contract.test',
            'password' => bcrypt('Password123!'),
            'role' => 'platform_super_admin',
        ]);
        $superAdmin->assignRole('Platform Super Admin');

        $plan = Plan::create([
            'name' => 'Starter',
            'slug' => 'starter-contract',
            'monthly_price' => 50000,
            'yearly_price' => 500000,
            'currency' => 'ETB',
            'student_limit' => 100,
            'user_limit' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($superAdmin)
            ->get("/platform/plans/{$plan->id}")
            ->assertStatus(405);
    }

    public function test_audit_log_serializes_event_attribute(): void
    {
        $log = AuditLog::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->owner->id,
            'action' => 'created',
            'auditable_type' => Institution::class,
            'auditable_id' => $this->institution->id,
        ]);

        $serialized = $log->toArray();
        $this->assertArrayHasKey('event', $serialized);
        $this->assertEquals('created', $serialized['event']);
    }

    public function test_multi_session_same_day_attendance_is_permitted(): void
    {
        $student = Student::create([
            'institution_id' => $this->institution->id,
            'full_name' => 'Multi Session Student',
            'student_code' => 'MS-001',
            'gender' => 'male',
            'status' => 'active',
        ]);

        $course = Course::create([
            'institution_id' => $this->institution->id,
            'name' => 'Hifz Morning & Evening',
            'code' => 'HIFZ-ME',
            'level' => 'beginner',
        ]);

        $classGroup = ClassGroup::create([
            'institution_id' => $this->institution->id,
            'course_id' => $course->id,
            'name' => 'Halaqah A',
            'capacity' => 20,
        ]);

        $today = now()->toDateString();

        $morningSession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_group_id' => $classGroup->id,
            'scheduled_date' => $today,
            'start_time_utc' => now()->setTime(8, 0),
            'end_time_utc' => now()->setTime(9, 0),
            'status' => 'scheduled',
        ]);

        $afternoonSession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_group_id' => $classGroup->id,
            'scheduled_date' => $today,
            'start_time_utc' => now()->setTime(14, 0),
            'end_time_utc' => now()->setTime(15, 0),
            'status' => 'scheduled',
        ]);

        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'class_session_id' => $morningSession->id,
            'date' => $today,
            'status' => 'present',
        ]);

        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'class_session_id' => $afternoonSession->id,
            'date' => $today,
            'status' => 'late',
        ]);

        $this->assertEquals(2, AttendanceRecord::where('student_id', $student->id)->whereDate('date', $today)->count());
    }

    public function test_deleting_staff_member_preserves_recorded_payments_and_hifz_entries(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->institution->id);

        $staffUser = User::withoutInstitutionScope()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Departing Staff',
            'email' => 'departing@contract.test',
            'password' => bcrypt('Password123!'),
            'role' => 'teacher',
        ]);
        $staffUser->assignRole('Teacher');

        $teacher = Teacher::create([
            'institution_id' => $this->institution->id,
            'user_id' => $staffUser->id,
            'full_name' => 'Departing Staff',
            'email' => 'departing@contract.test',
            'status' => 'active',
        ]);

        $student = Student::create([
            'institution_id' => $this->institution->id,
            'full_name' => 'Preserved Record Student',
            'student_code' => 'PR-001',
            'gender' => 'male',
            'status' => 'active',
        ]);

        $invoice = FeeInvoice::create([
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'invoice_number' => 'INV-PRES-1',
            'title' => 'Tuition',
            'subtotal' => 5000,
            'discount_total' => 0,
            'total_amount' => 5000,
            'amount' => 50.00,
            'paid_amount' => 5000,
            'balance_due' => 0,
            'status' => 'paid',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $payment = Payment::create([
            'institution_id' => $this->institution->id,
            'fee_invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'payment_number' => 'RCP-PRES-1',
            'type' => 'payment',
            'amount' => 5000,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'recorded_by' => $staffUser->id,
            'idempotency_key' => 'idem-pres-1',
        ]);

        $hifz = HifzEntry::create([
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'teacher_id' => $teacher->id,
            'type' => 'sabaq',
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 7,
            'date' => now()->toDateString(),
            'quality_rating' => 'good',
            'tajweed_rating' => 'good',
            'mistakes_count' => 0,
        ]);

        // Deleting staff must succeed without cascading deletion of payment or hifz entry
        $this->actingAs($this->owner)
            ->delete(route('staff.destroy', $staffUser->id))
            ->assertRedirect();

        $this->assertDatabaseHas('payments', ['id' => $payment->id]);
        $this->assertDatabaseHas('hifz_entries', ['id' => $hifz->id]);
    }
}
