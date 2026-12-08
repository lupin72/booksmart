<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Identity\Application\AcceptInvitation;
use App\Identity\Application\InvitationForSomeoneElse;
use App\Identity\Application\InviteeHasAnAccount;
use App\Identity\Domain\InvitationNotPending;
use App\Identity\Read\InvitationDetails;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The invitation link: open to guests, since accepting is how invitees
 * without an account get one (even when registration is closed).
 */
class InvitationAcceptanceController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request, string $token, ConnectionInterface $db): Response
    {
        $invitation = InvitationDetails::forToken($db, $token) ?? throw new NotFoundHttpException;

        $user = $request->user();

        if (! $user instanceof User) {
            // An invitee with an account logs in first and comes straight back here.
            redirect()->setIntendedUrl($request->url());
        }

        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'invitation' => $invitation,
            'signedInAs' => $user instanceof User ? $user->email : null,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request, string $token, AcceptInvitation $accept, ConnectionInterface $db): RedirectResponse
    {
        $invitation = InvitationDetails::forToken($db, $token) ?? throw new NotFoundHttpException;
        $user = $request->user();

        if (! $user instanceof User && $invitation->hasAccount) {
            return to_route('login');
        }

        try {
            if ($user instanceof User) {
                $accept->asUser($token, $user);
            } else {
                $request->validate([
                    'name' => ['required', 'string', 'max:255'],
                    'password' => $this->passwordRules(),
                ]);

                $user = $accept->asNewUser($token, $request->string('name')->toString(), $request->string('password')->toString());

                Auth::login($user);
                $request->session()->regenerate();
            }
        } catch (InvitationNotPending $e) {
            throw new NotFoundHttpException(previous: $e);
        } catch (InvitationForSomeoneElse $e) {
            throw new AccessDeniedHttpException($e->getMessage(), $e);
        } catch (InviteeHasAnAccount) {
            return to_route('login');
        }

        return to_route('dashboard');
    }
}
