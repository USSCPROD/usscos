<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;

class AuthController extends Controller
{
    public function showLogin(Request $request, Response $response): Response
    {
        return $this->view('auth.login', [
            'title' => 'Sign In',
        ]);
    }

    public function login(Request $request, Response $response): Response
    {
        $data = $request->only(['email', 'password', 'remember']);

        // Not |email any more: the same field now takes a username, and validating it
        // as an address would refuse every warehouse login before it reached Auth.
        $validator = new Validator($data, [
            'email'    => 'required',
            'password' => 'required|min:1',
        ]);

        if ($validator->fails()) {
            Session::flash('errors', $validator->errors());
            Session::flashInput($data);
            return $response->redirect('/login');
        }

        /*
         * Guessing a password has been free until now: config/auth.php has carried a
         * throttle block since the beginning that nothing read. See LoginThrottle for
         * why the counter is kept per identifier AND ip rather than by either alone —
         * the short version is that one of those locks out the shipping station and the
         * other is a denial of service needing no password.
         */
        $throttle = new \App\Services\LoginThrottle();
        $ip       = $request->ip();
        $wait     = $throttle->retryAfter($data['email'], $ip);

        if ($wait > 0) {
            // Deliberately the same message whether or not the account exists: a throttle
            // that only bites on real accounts is a way of finding out which they are.
            Session::flash('errors', ['email' => [\App\Services\LoginThrottle::words($wait)]]);
            Session::flashInput(['email' => $data['email']]);

            return $response->redirect('/login');
        }

        $user = Auth::verify($data['email'], $data['password']);

        if ($user === null) {
            $throttle->record($data['email'], $ip, false, $_SERVER['HTTP_USER_AGENT'] ?? null);

            Session::flash('errors', ['email' => ['These credentials do not match our records.']]);
            Session::flashInput(['email' => $data['email']]);
            return $response->redirect('/login');
        }

        // The password was right, so the throttle has done its job for this identifier.
        $throttle->record($data['email'], $ip, true, $_SERVER['HTTP_USER_AGENT'] ?? null);
        $throttle->clear($data['email'], $ip);

        /*
         * If a second factor is on, the session is NOT created here. Signing somebody in
         * and then asking for a code would leave a usable session open while the code is
         * outstanding, which is most of the way to not having asked. What is kept instead
         * is a note of who got this far, which on its own opens nothing.
         */
        if ((new \App\Services\TwoFactor())->isOn($user)) {
            Session::set('pending_2fa', [
                'user_id'  => (int)$user['id'],
                'remember' => isset($data['remember']),
                'since'    => time(),
                'intended' => Session::getFlash('intended', ''),
            ]);

            return $response->redirect('/login/verify');
        }

        Auth::login($user, isset($data['remember']));

        return $response->redirect($this->landingFor(Session::getFlash('intended', '')));
    }

    /**
     * Where a sign-in ends up.
     *
     * Warehouse staff have no dashboard to land on - it is the first page they are not
     * allowed to open - so they start where their work is. The same is true of a
     * distributor, who has less of the application than anybody: landing them on
     * /dashboard would bounce them to the portal with an error about a page they never
     * asked for, which is a poor first second of the day for an outside company.
     *
     * The intended path is checked against the same scope before being honoured. A
     * bookmark or an expired tab is the usual way somebody arrives holding a path they
     * may not open, and sending them there to be refused teaches them the link is
     * broken rather than closed.
     */
    private function landingFor(string $intended): string
    {
        if (\App\Services\DistributorScope::isDistributor()) {
            return $intended !== '' && \App\Services\DistributorScope::isAllowed($intended)
                ? $intended
                : '/portal';
        }

        $home = \App\Services\WarehouseScope::isWarehouse() ? '/shipping' : '/dashboard';

        if ($intended === '') {
            return $home;
        }

        if (\App\Services\WarehouseScope::isWarehouse() && !\App\Services\WarehouseScope::isAllowed($intended)) {
            return '/shipping';
        }

        return $intended;
    }

    /** The code box. Reachable only with a password already accepted. */
    public function showVerify(Request $request, Response $response): Response
    {
        if ($this->pending() === null) {
            return $response->redirect('/login');
        }

        return $this->view('auth.verify', ['title' => 'Two-step sign-in']);
    }

    /**
     * Check the second factor and finish the sign-in.
     *
     * Throttled on its own: a pending session plus unlimited guesses is a six-digit
     * number with no cost attached to trying all of them. The identifier is the user id
     * rather than what was typed into the login box, so the count cannot be shaken off
     * by signing in again.
     */
    public function verify(Request $request, Response $response): Response
    {
        $pending = $this->pending();

        if ($pending === null) {
            Session::flash('errors', ['code' => ['That took too long. Sign in again.']]);
            return $response->redirect('/login');
        }

        $throttle = new \App\Services\LoginThrottle();
        $ip       = $request->ip();
        $key      = '2fa:' . $pending['user_id'];
        $wait     = $throttle->retryAfter($key, $ip);

        if ($wait > 0) {
            Session::flash('errors', ['code' => [\App\Services\LoginThrottle::words($wait)]]);
            return $response->redirect('/login/verify');
        }

        $user = Database::selectOne(
            'SELECT * FROM users WHERE id = ? AND deleted_at IS NULL',
            [$pending['user_id']]
        );

        $code = trim((string)$request->input('code', ''));

        if ($user === false || !(new \App\Services\TwoFactor())->check($user, $code, $ip)) {
            $throttle->record($key, $ip, false, $_SERVER['HTTP_USER_AGENT'] ?? null);

            Session::flash('errors', ['code' => ['That code was not right. Codes change every 30 seconds — wait for the next one.']]);
            return $response->redirect('/login/verify');
        }

        $throttle->clear($key, $ip);
        Session::forget('pending_2fa');

        Auth::login($user, (bool)$pending['remember']);

        return $response->redirect($this->landingFor((string)($pending['intended'] ?? '')));
    }

    /**
     * Who is half way through signing in, if anyone, and recently enough to still count.
     *
     * Ten minutes. A pending note left lying about for an afternoon is a password that
     * was entered on a shared machine and walked away from.
     */
    private function pending(): ?array
    {
        $pending = Session::get('pending_2fa');

        if (!is_array($pending) || !isset($pending['user_id'], $pending['since'])) {
            return null;
        }

        if (time() - (int)$pending['since'] > 600) {
            Session::forget('pending_2fa');
            return null;
        }

        return $pending;
    }

    public function logout(Request $request, Response $response): Response
    {
        Session::forget('pending_2fa');

        Auth::logout();
        return $response->redirect('/login');
    }

    public function showForgotPassword(Request $request, Response $response): Response
    {
        return $this->view('auth.forgot-password', [
            'title' => 'Forgot Password',
        ]);
    }

    public function sendResetLink(Request $request, Response $response): Response
    {
        $validator = new Validator($request->only(['email']), ['email' => 'required|email']);

        if ($validator->fails()) {
            Session::flash('errors', $validator->errors());
            return $response->redirect('/forgot-password');
        }

        $email = $request->input('email');
        $user  = Database::selectOne('SELECT id FROM users WHERE email = ? AND deleted_at IS NULL', [$email]);

        if ($user) {
            $token   = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

            Database::update(
                'UPDATE users SET password_reset_token = ?, password_reset_expires_at = ? WHERE id = ?',
                [hash('sha256', $token), $expires, $user['id']]
            );

            // TODO: Queue password reset email via MailService
        }

        Session::flash('success', 'If that email exists, a reset link has been sent.');
        return $response->redirect('/forgot-password');
    }

    public function showResetPassword(Request $request, Response $response, string $token): Response
    {
        return $this->view('auth.reset-password', [
            'title' => 'Reset Password',
            'token' => $token,
        ]);
    }

    public function resetPassword(Request $request, Response $response): Response
    {
        $data      = $request->only(['token', 'email', 'password', 'password_confirmation']);
        $validator = new Validator($data, [
            'token'    => 'required',
            'email'    => 'required|email',
            'password' => 'required|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            Session::flash('errors', $validator->errors());
            return $response->redirect('/reset-password/' . $data['token']);
        }

        $hashed = hash('sha256', $data['token']);
        $user   = Database::selectOne(
            'SELECT id FROM users WHERE email = ? AND password_reset_token = ? AND password_reset_expires_at > NOW() AND deleted_at IS NULL',
            [$data['email'], $hashed]
        );

        if (!$user) {
            Session::flash('errors', ['token' => ['This password reset link is invalid or has expired.']]);
            return $response->redirect('/forgot-password');
        }

        Database::update(
            'UPDATE users SET password = ?, password_reset_token = NULL, password_reset_expires_at = NULL WHERE id = ?',
            [Auth::hashPassword($data['password']), $user['id']]
        );

        Session::flash('success', 'Password reset successfully. Please sign in.');
        return $response->redirect('/login');
    }
}
