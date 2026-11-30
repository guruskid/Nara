<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Mail\OrganisationInvitationMail;
use App\Models\Organisation;
use App\Models\OrganisationMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrganisationController extends Controller
{
    public function show(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $organisation = $this->organisation($user);

        return view('developer.organisation', [
            'user' => $user,
            'organisation' => $organisation,
            'organisations' => $user->accessibleOrganisations(),
            'members' => $organisation->members()->with('user')->orderBy('role')->get(),
            'invitations' => $organisation->invitations()->whereNull('accepted_at')->latest()->get(),
            'canManage' => $organisation->canManage($user),
            'isOwner' => $organisation->isOwner($user),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $organisation = $this->organisation($user);

        abort_unless($organisation->canManage($user), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'brand_name' => ['nullable', 'string', 'max:80'],
            'brand_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $organisation->update([
            'name' => $validated['name'],
            'brand_name' => $validated['brand_name'] ?? null,
            'brand_color' => $validated['brand_color'] ?? null,
        ]);

        return back()->with('success', 'Organisation updated.');
    }

    public function storeMember(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $organisation = $this->organisation($user);

        abort_unless($organisation->canManage($user), 403);

        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'role' => ['required', 'string', Rule::in(['admin', 'developer'])],
        ]);

        $email = mb_strtolower($validated['email']);
        $member = User::query()->where('email', $email)->first();

        if ($member !== null && $organisation->members()->where('user_id', $member->id)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'That user is already a member of this organisation.',
            ]);
        }

        if ($member === null) {
            $token = Str::random(48);

            $organisation->invitations()->create([
                'email' => $email,
                'role' => $validated['role'],
                'token_hash' => hash('sha256', $token),
                'invited_by_user_id' => $user->id,
                'expires_at' => now()->addDays(7),
            ]);

            try {
                Mail::to($email)->queue(new OrganisationInvitationMail($organisation, $token, $validated['role']));
            } catch (\Throwable) {
                // The invitation remains valid even if email delivery fails.
            }

            return back()->with('success', 'Invitation sent to '.$email.'.');
        }

        $organisation->members()->create([
            'user_id' => $member->id,
            'role' => $validated['role'],
        ]);

        return back()->with('success', $member->name.' was added to the organisation.');
    }

    public function updateMember(Request $request, OrganisationMember $member): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $organisation = $this->organisation($user);

        abort_unless($member->organisation_id === $organisation->id, 404);
        abort_unless($organisation->canManage($user), 403);
        abort_if($member->role === 'owner', 403);

        if (! $organisation->isOwner($user) && $member->role === 'admin') {
            abort(403, 'Only the owner can change another administrator.');
        }

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in(['admin', 'developer'])],
        ]);

        $member->update(['role' => $validated['role']]);

        return back()->with('success', 'Member role updated.');
    }

    public function destroyMember(Request $request, OrganisationMember $member): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $organisation = $this->organisation($user);

        abort_unless($member->organisation_id === $organisation->id, 404);
        abort_if($member->role === 'owner', 403);

        $removingSelf = $member->user_id === $user->id;
        $allowed = $removingSelf || $organisation->canManage($user);

        if (! $allowed) {
            abort(403);
        }

        if (! $organisation->isOwner($user) && ! $removingSelf && $member->role === 'admin') {
            abort(403, 'Only the owner can remove another administrator.');
        }

        $member->delete();

        return back()->with('success', $removingSelf ? 'You left the organisation.' : 'Member removed.');
    }

    public function switchOrganisation(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'organisation_id' => ['required', 'integer'],
        ]);

        $organisation = $user->accessibleOrganisations()->firstWhere('id', (int) $validated['organisation_id']);

        abort_if($organisation === null, 403);

        $request->session()->put('current_organisation_id', $organisation->id);

        return back()->with('success', 'Switched to '.$organisation->name.'.');
    }

    private function organisation(User $user): Organisation
    {
        return $user->currentOrganisation() ?? $user->personalOrganisation();
    }
}
