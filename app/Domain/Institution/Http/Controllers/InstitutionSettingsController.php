<?php

namespace App\Domain\Institution\Http\Controllers;

use App\Domain\Institution\Tenancy\TenantManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InstitutionSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        if (! $user->can('institution:update') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to manage institution settings.');
        }

        $institution = app(TenantManager::class)->getTenant() ?? $user->institution;

        return Inertia::render('Settings/Institution', [
            'institution' => $institution,
            'modes' => ['physical', 'online', 'hybrid'],
            'locales' => [
                'en' => 'English',
                'am' => 'አማርኛ (Amharic)',
                'om' => 'Afaan Oromoo',
                'ar' => 'العربية (Arabic)',
            ],
            'currencies' => ['ETB', 'USD', 'SAR', 'EUR', 'GBP', 'KES'],
            'timezones' => [
                'Africa/Addis_Ababa' => 'Africa/Addis Ababa (EAT)',
                'Africa/Nairobi' => 'Africa/Nairobi (EAT)',
                'Asia/Riyadh' => 'Asia/Riyadh (AST)',
                'Europe/London' => 'Europe/London (GMT/BST)',
                'America/New_York' => 'America/New York (EST/EDT)',
                'UTC' => 'UTC',
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->can('institution:update') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to update institution settings.');
        }

        $institution = app(TenantManager::class)->getTenant() ?? $user->institution;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mode' => ['required', 'in:physical,online,hybrid'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'currency' => ['required', 'string', 'max:10'],
            'locale' => ['required', 'in:en,am,om,ar'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $contact = is_array($institution->contact) ? $institution->contact : [];
        $contact['phone'] = $validated['phone'] ?? null;
        $contact['email'] = $validated['email'] ?? null;
        $contact['address'] = $validated['address'] ?? null;

        $institution->update([
            'name' => $validated['name'],
            'mode' => $validated['mode'],
            'timezone' => $validated['timezone'],
            'currency' => strtoupper($validated['currency']),
            'locale' => $validated['locale'],
            'contact' => $contact,
        ]);

        $institution->recordAudit('institution_settings_updated', null, [
            'name' => $institution->name,
            'mode' => $institution->mode,
            'timezone' => $institution->timezone,
            'currency' => $institution->currency,
            'locale' => $institution->locale,
        ]);

        return back()->with('success', 'Institution settings updated successfully.');
    }
}
