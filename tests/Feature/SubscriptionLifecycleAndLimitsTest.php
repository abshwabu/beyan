<?php

namespace Tests\Feature;

use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\RolePermissionMatrix;
use App\Domain\Finance\Models\Plan;
use App\Domain\Institution\Actions\RegisterInstitutionAction;
use App\Domain\Institution\Tenancy\TenantManager;
use App\Domain\Platform\Actions\ProcessSubscriptionExpirationsAction;
use App\Domain\Platform\Actions\RecordPlatformPaymentAction;
use App\Domain\Platform\Actions\ReversePlatformPaymentAction;
use App\Domain\Platform\Mail\SubscriptionExpiryReminderMail;
use App\Domain\Platform\Models\PlatformSetting;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Services\PlanLimitService;
use App\Domain\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SubscriptionLifecycleAndLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $starterPlan;

    protected Plan $proPlan;

    protected function setUp(): void
    {
        parent::setUp();

        $matrix = new RolePermissionMatrix;
        $matrix->seedPermissions();
        $matrix->seedPlatformRole();

        $this->starterPlan = Plan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'monthly_price' => 60000,
            'yearly_price' => 600000,
            'currency' => 'ETB',
            'student_limit' => 2,
            'user_limit' => 2,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->proPlan = Plan::create([
            'name' => 'Pro',
            'slug' => 'pro',
            'monthly_price' => 150000,
            'yearly_price' => 1500000,
            'currency' => 'ETB',
            'student_limit' => 500,
            'user_limit' => 50,
            'is_active' => true,
            'sort_order' => 2,
        ]);
    }

    public function test_institution_registration_honors_platform_settings_and_creates_subscription(): void
    {
        PlatformSetting::set('trial_days', '21');
        PlatformSetting::set('default_grace_days', '9');

        $result = app(RegisterInstitutionAction::class)->execute([
            'institution_name' => 'Trial Settings Madrasa',
            'owner_name' => 'Sheikh Idris',
            'owner_email' => 'idris@trialsettings.test',
            'owner_password' => 'Password123!',
            'plan' => 'starter',
            'force_trial' => true,
        ]);

        $institution = $result['institution'];
        $subscription = Subscription::where('institution_id', $institution->id)->first();

        $this->assertNotNull($subscription, 'Registration must create a Subscription row.');
        $this->assertEquals('trial', $subscription->status);
        $this->assertEquals(9, $subscription->grace_days);
        $this->assertEquals(21, (int) round(now()->diffInDays($subscription->trial_ends_at, false)));
    }

    public function test_plan_limit_service_enforces_student_reactivation_and_user_limits(): void
    {
        $result = app(RegisterInstitutionAction::class)->execute([
            'institution_name' => 'Limit Test Madrasa',
            'owner_name' => 'Owner Limit',
            'owner_email' => 'owner@limittest.test',
            'owner_password' => 'Password123!',
            'plan' => 'starter',
        ]);

        $institution = $result['institution'];
        $owner = $result['user'];

        app(TenantManager::class)->setTenant($institution);

        // Starter plan allows 2 students
        Student::create(['institution_id' => $institution->id, 'full_name' => 'S1', 'student_code' => 'L-1', 'gender' => 'male', 'status' => 'active']);
        Student::create(['institution_id' => $institution->id, 'full_name' => 'S2', 'student_code' => 'L-2', 'gender' => 'male', 'status' => 'active']);
        $inactiveStudent = Student::create(['institution_id' => $institution->id, 'full_name' => 'S3', 'student_code' => 'L-3', 'gender' => 'male', 'status' => 'inactive']);

        // Attempting to reactivate S3 over limit must fail
        $this->actingAs($owner)
            ->post(route('students.status', $inactiveStudent->id), [
                'status' => 'active',
                'reason' => 'Re-enrolling over plan limit',
                'effective_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('plan_limit');

        // Starter plan allows 2 users (Owner is #1; add #2 then #3 must fail)
        $limitService = app(PlanLimitService::class);
        $this->assertTrue($limitService->canAddUser($institution));

        User::withoutInstitutionScope()->create([
            'institution_id' => $institution->id,
            'name' => 'Staff 2',
            'email' => 'staff2@limittest.test',
            'password' => bcrypt('Password123!'),
            'role' => 'teacher',
        ]);

        $this->assertFalse($limitService->canAddUser($institution));

        $this->expectException(ValidationException::class);
        $limitService->ensureCanAddUser($institution);
    }

    public function test_subscription_expiration_reminders_payment_upgrade_and_reversal_rollback(): void
    {
        Mail::fake();

        $superAdmin = User::withoutInstitutionScope()->create([
            'name' => 'Super Admin',
            'email' => 'super@lifecycle.test',
            'password' => bcrypt('Password123!'),
            'role' => 'platform_super_admin',
        ]);
        $superAdmin->assignRole('Platform Super Admin');

        $result = app(RegisterInstitutionAction::class)->execute([
            'institution_name' => 'Lifecycle Madrasa',
            'owner_name' => 'Owner LC',
            'owner_email' => 'owner@lifecycle.test',
            'owner_password' => 'Password123!',
            'plan' => 'starter',
        ]);

        $institution = $result['institution'];
        $subscription = Subscription::where('institution_id', $institution->id)->firstOrFail();

        // Put subscription 3 days before expiry -> should send 3-day reminder
        $subscription->update([
            'status' => 'active',
            'ends_at' => now()->addDays(3),
            'trial_ends_at' => null,
            'reminder_history' => [],
        ]);

        $stats = app(ProcessSubscriptionExpirationsAction::class)->execute();
        $this->assertGreaterThanOrEqual(1, $stats['reminders_sent']);
        Mail::assertSent(SubscriptionExpiryReminderMail::class);

        // Move past ends_at -> transitions to grace_period
        $subscription->update(['ends_at' => now()->subDay()]);
        app(ProcessSubscriptionExpirationsAction::class)->execute();
        $this->assertEquals('grace_period', $subscription->fresh()->status);

        // Record a platform payment upgrading to Pro for 1 month
        $previousEndsAt = $subscription->fresh()->ends_at;
        $payment = app(RecordPlatformPaymentAction::class)->execute([
            'institution_id' => $institution->id,
            'subscription_id' => $subscription->id,
            'plan_id' => $this->proPlan->id,
            'amount' => 150000,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'CBE-LC-001',
            'billing_period' => 'monthly',
            'months_covered' => 1,
            'paid_at' => now()->toDateString(),
            'idempotency_key' => 'lc-pay-1',
        ], $superAdmin);

        $subscription->refresh();
        $institution->refresh();
        $this->assertEquals('active', $subscription->status);
        $this->assertEquals($this->proPlan->id, $subscription->plan_id);
        $this->assertEquals('pro', $institution->subscription_plan);
        $this->assertEmpty($subscription->reminder_history);
        $this->assertTrue($subscription->ends_at->greaterThan($previousEndsAt));

        // Reverse payment -> rolls back the extension
        $endsBeforeReversal = $subscription->ends_at->copy();
        app(ReversePlatformPaymentAction::class)->execute($payment->id, 'Bank transfer bounced', $superAdmin);

        $subscription->refresh();
        $this->assertTrue($subscription->ends_at->lessThan($endsBeforeReversal));
    }

    public function test_tenant_billing_portal_and_suspended_tenant_logout_and_maintenance_mode(): void
    {
        $result = app(RegisterInstitutionAction::class)->execute([
            'institution_name' => 'Billing Portal Madrasa',
            'owner_name' => 'Owner BP',
            'owner_email' => 'owner@billingportal.test',
            'owner_password' => 'Password123!',
            'plan' => 'starter',
        ]);

        $institution = $result['institution'];
        $owner = $result['user'];

        $this->actingAs($owner)->get(route('billing.index'))->assertOk();

        // Maintenance mode blocks tenant with 503
        PlatformSetting::set('maintenance_mode', '1');
        $this->actingAs($owner)->get(route('dashboard'))->assertStatus(503);
        PlatformSetting::set('maintenance_mode', '0');

        // Suspended tenant receives 403 on dashboard but CAN still log out cleanly
        $institution->update(['status' => 'suspended']);
        $this->actingAs($owner)->get(route('dashboard'))->assertStatus(403);
        $this->actingAs($owner)->post(route('logout'))->assertRedirect('/login');
        $this->assertGuest();
    }
}
