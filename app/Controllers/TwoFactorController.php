<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\TwoFactor;
use App\Services\Totp;

/**
 * Turning two-factor on and off for your own account. Nobody else's.
 *
 * There is deliberately no screen here for an administrator to enable it on somebody
 * else: enrolment requires the phone in the person's hand, and a half-finished enrolment
 * done on their behalf is how an account ends up with a secret nobody can produce a code
 * for. Taking it OFF for somebody else is database/two_factor_off.php, run on the server,
 * which leaves a trail in the shell history of whoever did it.
 */
class TwoFactorController extends Controller
{
    /*
     * NOT a promoted-property constructor. Controller::__construct() is what sets
     * $this->request and $this->response, and a constructor here that does not call it
     * leaves them uninitialised — which surfaces as a 500 on the first view() call and
     * nowhere earlier.
     */
    private TwoFactor $twoFactor;

    public function __construct()
    {
        parent::__construct();

        $this->twoFactor = new TwoFactor();
    }

    public function show(Request $request, Response $response): Response
    {
        $user    = Auth::user();
        $enabled = $this->twoFactor->isOn($user);

        /*
         * An unconfirmed secret is read back from the user row, NOT from a one-shot
         * flash. The flash version of this was a trap: refresh the page and the secret
         * vanished, the screen went back to offering "Set it up", and pressing it issued
         * a BRAND NEW secret while the phone still held the old one. Every code the app
         * produced was then correct for a secret the server had thrown away, and the
         * only symptom was "the code doesn't work" — with nothing on either screen to
         * say why. Resuming the same enrolment is the whole point.
         */
        $secret = $enabled ? null : ($user['totp_secret'] ?: null);

        return $this->view('settings.two-factor', [
            'title'   => 'Two-step sign-in',
            'user'    => $user,
            'enabled' => $enabled,
            'left'    => $this->twoFactor->recoveryCodesLeft((int)$user['id']),
            // Shown once, immediately after they are issued, and never retrievable again.
            'codes'   => Session::getFlash('recovery_codes', []),
            'secret'  => $secret,
        ]);
    }

    /**
     * Make a secret and show it. Not in force until confirm() proves the app works.
     *
     * This THROWS AWAY any enrolment already in progress, so it is only reached from the
     * "start again" button, never from a page load. The button says what it does.
     */
    public function begin(Request $request, Response $response): Response
    {
        $user = Auth::user();

        if ($this->twoFactor->isOn($user)) {
            Session::flash('error', 'Two-step sign-in is already on for this account.');
            return $response->redirect('/settings/two-factor');
        }

        $this->twoFactor->begin((int)$user['id']);

        if (!empty($user['totp_secret'])) {
            Session::flash('success', 'Started again with a new key. Remove the old USSCOS entry from your phone — it will not work any more.');
        }

        return $response->redirect('/settings/two-factor');
    }

    public function confirm(Request $request, Response $response): Response
    {
        $user = Auth::user();

        try {
            $codes = $this->twoFactor->confirm((int)$user['id'], (string)$request->input('code', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());

            // Nothing to carry back: show() reads the unconfirmed secret from the user
            // row, so a mistyped code returns to the same key rather than a new one.
            return $response->redirect('/settings/two-factor');
        }

        Session::flash('recovery_codes', $codes);
        Session::flash('success', 'Two-step sign-in is on. Write these codes down before you leave this page.');

        return $response->redirect('/settings/two-factor');
    }

    /** A fresh set, when the old ones are running low or may have been seen. */
    public function codes(Request $request, Response $response): Response
    {
        $user = Auth::user();

        if (!$this->twoFactor->isOn($user)) {
            return $response->redirect('/settings/two-factor');
        }

        if (!$this->passwordOk($request, $user)) {
            Session::flash('error', 'That password was not right.');
            return $response->redirect('/settings/two-factor');
        }

        Session::flash('recovery_codes', $this->twoFactor->issueRecoveryCodes((int)$user['id']));
        Session::flash('success', 'New codes. The old ones no longer work.');

        return $response->redirect('/settings/two-factor');
    }

    /**
     * Off again.
     *
     * The password is asked for because this is the one action on the page that makes
     * the account easier to get into, and an unlocked machine should not be enough to do
     * it quietly.
     */
    public function disable(Request $request, Response $response): Response
    {
        $user = Auth::user();

        if (!$this->passwordOk($request, $user)) {
            Session::flash('error', 'That password was not right.');
            return $response->redirect('/settings/two-factor');
        }

        $this->twoFactor->disable((int)$user['id']);
        Session::flash('success', 'Two-step sign-in is off. Your password is all that is protecting this account now.');

        return $response->redirect('/settings/two-factor');
    }

    private function passwordOk(Request $request, array $user): bool
    {
        return password_verify((string)$request->input('password', ''), (string)$user['password']);
    }

    /** The otpauth:// link, built from the address the person signs in with. */
    public static function uriFor(array $user, string $secret): string
    {
        $account = (string)($user['email'] ?? $user['username'] ?? 'user');

        return Totp::uri($secret, $account);
    }
}
