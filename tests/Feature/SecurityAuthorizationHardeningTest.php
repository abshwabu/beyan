<?php

namespace Tests\Feature;

use App\Domain\Academics\Models\Course;
use App\Domain\Attendance\Models\AttendanceRecord;
use App\Domain\Auth\Mail\ResetPasswordMail;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\RolePermissionMatrix;
use App\Domain\Finance\Models\FeeInvoice;
use App\Domain\Finance\Models\Payment;
use App\Domain\Institution\Models\Institution;
use App\Domain\Institution\Tenancy\TenantManager;
use App\Domain\Reports\Services\ReportExportService;
use App\Domain\Students\Actions\RegisterStudentAction;
use App\Domain\Students\Models\Guardian;
use App\Domain\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SecurityAuthorizationHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected Institution $institutionA;

    protected Institution $institutionB;

    protected User $ownerA;

    protected User $teacherA;

    protected User $studentUserA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institutionA = Institution::factory()->create(['status' => 'active', 'slug' => 'sec-inst-a']);
        $this->institutionB = Institution::factory()->create(['status' => 'active', 'slug' => 'sec-inst-b']);

        $matrix = new RolePermissionMatrix;
        $matrix->seedPermissions();
        $matrix->seedInstitutionRoles($this->institutionA->id);
        $matrix->seedInstitutionRoles($this->institutionB->id);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->institutionA->id);

        $this->ownerA = User::withoutInstitutionScope()->create([
            'institution_id' => $this->institutionA->id,
            'name' => 'Owner A',
            'email' => 'owner.a@sec.test',
            'password' => bcrypt('password123'),
            'role' => 'owner',
        ]);
        $this->ownerA->assignRole('Owner');

        $this->teacherA = User::withoutInstitutionScope()->create([
            'institution_id' => $this->institutionA->id,
            'name' => 'Teacher A',
            'email' => 'teacher.a@sec.test',
            'password' => bcrypt('password123'),
            'role' => 'teacher',
        ]);
        $this->teacherA->assignRole('Teacher');

        $this->studentUserA = User::withoutInstitutionScope()->create([
            'institution_id' => $this->institutionA->id,
            'name' => 'Student A',
            'email' => 'student.a@sec.test',
            'password' => bcrypt('password123'),
            'role' => 'student',
        ]);
        $this->studentUserA->assignRole('Student');
    }

    public function test_teacher_cannot_escalate_privileges_via_staff_or_invitations(): void
    {
        $this->actingAs($this->teacherA);

        $this->get(route('staff.index'))->assertForbidden();

        $this->post(route('staff.store'), [
            'name' => 'Fake Admin',
            'email' => 'fake.admin@sec.test',
            'password' => 'Password123!',
            'role' => 'Admin',
        ])->assertForbidden();

        $this->delete(route('staff.destroy', $this->ownerA->id))->assertForbidden();

        $this->post(route('invitations.store'), [
            'email' => 'invitee@sec.test',
            'roles' => ['Admin'],
        ])->assertForbidden();
    }

    public function test_owner_cannot_invite_platform_super_admin_or_owner_role(): void
    {
        $this->actingAs($this->ownerA);

        $this->post(route('invitations.store'), [
            'email' => 'evil@sec.test',
            'roles' => ['Platform Super Admin'],
        ])->assertSessionHasErrors('roles.0');

        $this->post(route('invitations.store'), [
            'email' => 'evil2@sec.test',
            'roles' => ['Owner'],
        ])->assertSessionHasErrors('roles.0');
    }

    public function test_attendance_analytics_blocks_cross_tenant_student_idor(): void
    {
        app(TenantManager::class)->setTenant($this->institutionB);
        $studentB = Student::create([
            'institution_id' => $this->institutionB->id,
            'full_name' => 'Secret Student B',
            'student_code' => 'SECB-001',
            'gender' => 'male',
            'status' => 'active',
        ]);

        AttendanceRecord::create([
            'institution_id' => $this->institutionB->id,
            'student_id' => $studentB->id,
            'date' => now()->toDateString(),
            'status' => 'present',
        ]);

        app(TenantManager::class)->setTenant($this->institutionA);
        $this->actingAs($this->ownerA);

        $response = $this->getJson(route('attendance.analytics', ['student_id' => $studentB->id]));

        $this->assertTrue(in_array($response->status(), [403, 404, 422], true) || ($response->json('total_records') === 0));
    }

    public function test_student_cannot_access_finance_reports_or_institution_dashboard_totals(): void
    {
        $this->actingAs($this->studentUserA);

        $this->get(route('reports.show', ['type' => 'payments']))->assertForbidden();
        $this->get(route('reports.export', ['type' => 'payments']))->assertForbidden();

        $dashboard = $this->get(route('dashboard'));
        $dashboard->assertOk();
        $page = $dashboard->viewData('page');
        $this->assertNull($page['props']['admin_metrics'] ?? null);
    }

    public function test_register_student_blocks_hijacking_guardian_email_from_another_institution(): void
    {
        app(TenantManager::class)->setTenant($this->institutionB);
        $otherGuardianUser = User::withoutInstitutionScope()->create([
            'institution_id' => $this->institutionB->id,
            'name' => 'Guardian B',
            'email' => 'shared.guardian@sec.test',
            'password' => bcrypt('password123'),
            'role' => 'guardian',
        ]);

        Guardian::create([
            'institution_id' => $this->institutionB->id,
            'user_id' => $otherGuardianUser->id,
            'full_name' => 'Guardian B',
            'email' => 'shared.guardian@sec.test',
            'phone' => '+251911111111',
        ]);

        app(TenantManager::class)->setTenant($this->institutionA);

        $this->expectException(ValidationException::class);

        app(RegisterStudentAction::class)->execute([
            'institution_id' => $this->institutionA->id,
            'full_name' => 'Student Hijack Attempt',
            'gender' => 'male',
            'guardians' => [
                [
                    'full_name' => 'Hijacked Guardian',
                    'email' => 'shared.guardian@sec.test',
                    'phone' => '+251922222222',
                    'relationship_type' => 'father',
                    'create_account' => true,
                ],
            ],
        ]);
    }

    public function test_academics_blocks_unauthorized_mutations_and_cross_tenant_course_ids(): void
    {
        $this->actingAs($this->teacherA);
        $this->post(route('courses.store'), [
            'name' => 'Unauthorized Course',
            'code' => 'UNAUTH-1',
            'level' => 'beginner',
        ])->assertForbidden();

        app(TenantManager::class)->setTenant($this->institutionB);
        $courseB = Course::create([
            'institution_id' => $this->institutionB->id,
            'name' => 'Tenant B Course',
            'code' => 'CRS-B1',
            'level' => 'beginner',
        ]);

        app(TenantManager::class)->setTenant($this->institutionA);
        $this->actingAs($this->ownerA);

        $this->post(route('classes.store'), [
            'name' => 'Cross Tenant Class',
            'course_id' => $courseB->id,
            'capacity' => 25,
        ])->assertSessionHasErrors('course_id');
    }

    public function test_csv_export_neutralizes_spreadsheet_formula_injection(): void
    {
        $service = new ReportExportService;
        $response = $service->exportCsv(
            'formula-test',
            ['Name', 'Note'],
            [['=CMD("calc")', '+123456'], ['-SUM(A1:A2)', '@HYPERLINK("http://evil")']]
        );
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString("'=CMD", $csv);
        $this->assertStringContainsString("'+123456", $csv);
        $this->assertStringContainsString("'-SUM", $csv);
        $this->assertStringContainsString("'@HYPERLINK", $csv);
    }

    public function test_password_reset_dispatches_mail_and_invalidates_remember_token(): void
    {
        Mail::fake();

        $this->ownerA->setRememberToken('old-remember-token');
        $this->ownerA->save();

        $this->post('/forgot-password', ['email' => $this->ownerA->email])->assertSessionHas('status');

        Mail::assertSent(ResetPasswordMail::class, fn (ResetPasswordMail $mail) => $mail->hasTo($this->ownerA->email));

        $token = session('dev_reset_token');
        $this->assertNotEmpty($token);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $this->ownerA->email,
            'password' => 'NewStrongPassword123!',
            'password_confirmation' => 'NewStrongPassword123!',
        ])->assertRedirect('/login');

        $this->ownerA->refresh();
        $this->assertNotEquals('old-remember-token', $this->ownerA->getRememberToken());
    }

    public function test_accountant_cannot_reverse_payment_without_manage_fees_permission_on_non_manage_role(): void
    {
        $receptionist = User::withoutInstitutionScope()->create([
            'institution_id' => $this->institutionA->id,
            'name' => 'Receptionist A',
            'email' => 'reception.a@sec.test',
            'password' => bcrypt('password123'),
            'role' => 'receptionist',
        ]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->institutionA->id);
        $receptionist->assignRole('Receptionist');

        app(TenantManager::class)->setTenant($this->institutionA);
        $student = Student::create([
            'institution_id' => $this->institutionA->id,
            'full_name' => 'Fee Student',
            'student_code' => 'FEE-001',
            'gender' => 'male',
            'status' => 'active',
        ]);
        $invoice = FeeInvoice::create([
            'institution_id' => $this->institutionA->id,
            'student_id' => $student->id,
            'invoice_number' => 'INV-SEC-1',
            'title' => 'Monthly Fee',
            'subtotal' => 10000,
            'discount_total' => 0,
            'total_amount' => 10000,
            'amount' => 100.00,
            'paid_amount' => 10000,
            'balance_due' => 0,
            'status' => 'paid',
            'due_date' => now()->addDays(10)->toDateString(),
        ]);
        $payment = Payment::create([
            'institution_id' => $this->institutionA->id,
            'fee_invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'payment_number' => 'RCP-SEC-1',
            'type' => 'payment',
            'amount' => 10000,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'recorded_by' => $this->ownerA->id,
            'idempotency_key' => 'idem-sec-1',
        ]);

        $this->actingAs($receptionist)
            ->post(route('finance.payments.reversal', $payment->id), [
                'amount' => 50,
                'type' => 'refund',
                'reason' => 'Unauthorized refund attempt',
                'date' => now()->toDateString(),
            ])
            ->assertForbidden();
    }
}
