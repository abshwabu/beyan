<?php

namespace App\Domain\Auth\Http\Controllers;

use App\Domain\Auth\Actions\InviteUserAction;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserInvitation;
use App\Domain\Platform\Services\PlanLimitService;
use App\Domain\Teachers\Models\Teacher;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\PermissionRegistrar;

class UserInvitationController extends Controller
{
    public const ASSIGNABLE_ROLES = [
        'Admin',
        'Academic Coordinator',
        'Teacher',
        'Accountant',
        'Receptionist',
    ];

    public function __construct(
        protected InviteUserAction $inviteUserAction
    ) {}

    /**
     * Invite a new user to the active institution.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        if (! $currentUser->can('users:invite') && ! $currentUser->isOwner()) {
            abort(403, 'Unauthorized to invite users to this institution.');
        }

        if ($institution = $currentUser->institution) {
            app(PlanLimitService::class)->ensureCanAddUser($institution);
        }

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', Rule::in(self::ASSIGNABLE_ROLES)],
        ]);

        $invitation = $this->inviteUserAction->execute([
            'email' => $validated['email'],
            'roles' => array_values(array_unique($validated['roles'])),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Invitation created and dispatched successfully.',
                'invitation' => $invitation,
                'accept_url' => $invitation->accept_url,
            ], 201);
        }

        return back()->with('success', 'Invitation dispatched successfully.')
            ->with('accept_url', $invitation->accept_url);
    }

    /**
     * Show the invitation acceptance form.
     */
    public function showAccept(string $token): Response
    {
        $invitation = UserInvitation::withoutInstitutionScope()
            ->with('institution')
            ->where('token', $token)
            ->firstOrFail();

        if (! $invitation->isPending()) {
            abort(410, 'This invitation has expired or has already been accepted.');
        }

        return Inertia::render('Auth/AcceptInvitation', [
            'token' => $token,
            'email' => $invitation->email,
            'institution' => $invitation->institution,
            'roles' => $invitation->roles,
        ]);
    }

    /**
     * Process invitation acceptance and create the user account with assigned roles.
     */
    public function accept(Request $request, string $token): RedirectResponse|JsonResponse
    {
        $invitation = UserInvitation::withoutInstitutionScope()
            ->where('token', $token)
            ->firstOrFail();

        if (! $invitation->isPending()) {
            throw ValidationException::withMessages([
                'token' => 'This invitation has expired or has already been accepted.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = strtolower(trim($invitation->email));

        if (User::withoutInstitutionScope()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'An account with this email address already exists.',
            ]);
        }

        if ($invitation->institution) {
            app(PlanLimitService::class)->ensureCanAddUser($invitation->institution);
        }

        $primaryRole = $invitation->roles[0] ?? 'member';
        $normalizedRole = strtolower(str_replace(' ', '_', $primaryRole));

        $user = DB::transaction(function () use ($invitation, $validated, $email, $normalizedRole) {
            $user = User::withoutInstitutionScope()->create([
                'institution_id' => $invitation->institution_id,
                'name' => $validated['name'],
                'email' => $email,
                'role' => $normalizedRole,
                'password' => Hash::make($validated['password']),
                'email_verified_at' => Carbon::now(),
            ]);

            // Assign roles scoped to the institution
            app(PermissionRegistrar::class)->setPermissionsTeamId($invitation->institution_id);
            $user->assignRolesWithAudit(...$invitation->roles);

            // Auto-create Teacher profile if invited as a Teacher
            if (in_array('Teacher', $invitation->roles, true)) {
                Teacher::withoutInstitutionScope()->firstOrCreate(
                    [
                        'institution_id' => $invitation->institution_id,
                        'user_id' => $user->id,
                    ],
                    [
                        'full_name' => $user->name,
                        'email' => $user->email,
                        'specialization' => 'Hifz & Tajweed',
                        'qualifications' => ['Certified Instructor'],
                        'status' => 'active',
                    ]
                );
            }

            $invitation->update(['status' => 'accepted']);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Account setup complete.',
                'user' => $user,
            ]);
        }

        return redirect()->route('dashboard')->with('success', 'Welcome! Your account has been initialized.');
    }
}
