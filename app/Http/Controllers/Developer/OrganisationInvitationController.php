<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Models\OrganisationInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrganisationInvitationController extends Controller
{
    public function accept(Request $request, string $token): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $invitation = OrganisationInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')
            ->first();

        abort_if($invitation === null || $invitation->isExpired(), 404);

        if (mb_strtolower($user->email) !== mb_strtolower($invitation->email)) {
            abort(403, 'This invitation was sent to a different email address.');
        }

        if (! $invitation->organisation->members()->where('user_id', $user->id)->exists()) {
            $invitation->organisation->members()->create([
                'user_id' => $user->id,
                'role' => $invitation->role,
            ]);
        }

        $invitation->update(['accepted_at' => now()]);

        $request->session()->put('current_organisation_id', $invitation->organisation_id);

        return redirect()->route('developer.organisation.show')
            ->with('success', 'You joined '.$invitation->organisation->name.'.');
    }
}
