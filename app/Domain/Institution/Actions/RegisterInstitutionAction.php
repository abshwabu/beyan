<?php

namespace App\Domain\Institution\Actions;

use App\Domain\Academics\Models\AcademicYear;
use App\Domain\Academics\Models\Term;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\RolePermissionMatrix;
use App\Domain\Finance\Models\Plan;
use App\Domain\Institution\Events\InstitutionRegistered;
use App\Domain\Institution\Models\Institution;
use App\Domain\Platform\Models\PlatformSetting;
use App\Domain\Platform\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

class RegisterInstitutionAction
{
    /**
     * Register a new institution, its owner user, initial academic calendar, roles,
     * and initial subscription within one short transaction.
     *
     * @param  array<string, mixed>  $data
     * @return array{institution: Institution, user: User, subscription: Subscription}
     */
    public function execute(array $data): array
    {
        $slug = ! empty($data['institution_slug'])
            ? Str::slug($data['institution_slug'])
            : Str::slug($data['institution_name']);

        if (Institution::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $slug.'-'.strtolower(Str::random(5));
        }

        // Read platform defaults safely (PlatformSetting -> config -> fallback)
        $defaultTrialDays = (int) config('app.trial_days', 14);
        $defaultGraceDays = 7;

        if (Schema::hasTable('platform_settings')) {
            $defaultTrialDays = (int) PlatformSetting::get('trial_days', $defaultTrialDays);
            $defaultGraceDays = (int) PlatformSetting::get('default_grace_days', $defaultGraceDays);
        }

        $trialDays = isset($data['trial_days']) ? (int) $data['trial_days'] : $defaultTrialDays;
        $requestedPlanSlug = $data['subscription_plan'] ?? $data['plan'] ?? 'trial';
        $ownerEmail = strtolower(trim($data['owner_email']));

        $result = DB::transaction(function () use ($data, $slug, $trialDays, $defaultGraceDays, $requestedPlanSlug, $ownerEmail) {
            $now = Carbon::now();
            $endsAt = $now->copy()->addDays($trialDays);
            $plan = Plan::where('slug', $requestedPlanSlug)->first();
            $isTrial = $requestedPlanSlug === 'trial' || ! empty($data['force_trial']);

            $institution = Institution::create([
                'name' => $data['institution_name'],
                'slug' => $slug,
                'mode' => $data['mode'] ?? 'hybrid',
                'timezone' => $data['timezone'] ?? 'Africa/Addis_Ababa',
                'currency' => $data['currency'] ?? 'ETB',
                'locale' => $data['locale'] ?? 'en',
                'country' => $data['country'] ?? 'ET',
                'status' => 'active',
                'subscription_plan' => $requestedPlanSlug,
                'subscription_ends_at' => $endsAt,
                'contact' => [
                    'phone' => $data['phone'] ?? $data['owner_phone'] ?? null,
                    'email' => $data['email'] ?? $ownerEmail,
                    'address' => $data['address'] ?? null,
                ],
            ]);

            $user = User::withoutInstitutionScope()->create([
                'institution_id' => $institution->id,
                'name' => $data['owner_name'],
                'email' => $ownerEmail,
                'phone' => $data['owner_phone'] ?? $data['phone'] ?? null,
                'locale' => $institution->locale,
                'role' => 'owner',
                'password' => Hash::make($data['owner_password']),
                'email_verified_at' => $now,
            ]);

            $subscription = Subscription::create([
                'institution_id' => $institution->id,
                'plan_id' => $plan?->id,
                'billing_cycle' => $data['billing_cycle'] ?? 'monthly',
                'status' => $isTrial ? 'trial' : 'active',
                'starts_at' => $now,
                'ends_at' => $endsAt,
                'trial_ends_at' => $isTrial ? $endsAt : null,
                'grace_days' => $defaultGraceDays,
            ]);

            $yearName = $now->year.'-'.($now->year + 1);

            $academicYear = AcademicYear::withoutInstitutionScope()->create([
                'institution_id' => $institution->id,
                'name' => $yearName,
                'start_date' => $now->copy()->startOfYear()->toDateString(),
                'end_date' => $now->copy()->endOfYear()->toDateString(),
                'is_current' => true,
            ]);

            Term::withoutInstitutionScope()->create([
                'institution_id' => $institution->id,
                'academic_year_id' => $academicYear->id,
                'name' => 'Term 1',
                'start_date' => $now->copy()->startOfYear()->toDateString(),
                'end_date' => $now->copy()->startOfYear()->addMonths(4)->toDateString(),
                'is_current' => true,
            ]);

            // Seed institution roles and assign Owner role to the new user
            $matrix = new RolePermissionMatrix;
            $matrix->seedPermissions();
            $matrix->seedInstitutionRoles($institution->id);

            app(PermissionRegistrar::class)->setPermissionsTeamId($institution->id);
            $user->assignRole('Owner');

            return [
                'institution' => $institution,
                'user' => $user,
                'subscription' => $subscription,
            ];
        });

        // Any notifications or async events are dispatched outside the transaction
        event(new InstitutionRegistered($result['institution'], $result['user']));

        return $result;
    }
}
