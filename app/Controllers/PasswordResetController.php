<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use River\Core\Auth\PasswordBroker;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Mail\Mail;
use River\Core\Validation\ValidationException;
use Throwable;

class PasswordResetController
{
    public function showForgot(): Response
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request, PasswordBroker $broker): Response
    {
        $data = $request->validate(['email' => 'required|email']);

        $user = User::where('email', $data['email'])->first();

        if ($user !== null) {
            $token = $broker->createToken($user->email);

            if ($token !== null) {
                $url = rtrim((string) config('app.url'), '/')
                    . route('password.reset', ['token' => $token, 'email' => $user->email]);

                try {
                    Mail::to($user->email, $user->name)->send(new ResetPasswordMail($user, $url));
                } catch (Throwable $e) {
                    logger()->error('Reset password mail failed', ['exception' => $e]);
                }
            }
        }

        // isti odgovor bez obzira postoji li email (sprječava user enumeration)
        return redirect(route('password.request'))
            ->with('success', 'If that email exists, we have sent a reset link.');
    }

    public function showReset(Request $request, string $token): Response
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request, PasswordBroker $broker): Response
    {
        $data = $request->validate([
            'token'    => 'required|string',
            'email'    => 'required|email',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);

        $user = User::where('email', $data['email'])->first();

        if ($user === null || !$broker->validate($data['email'], $data['token'])) {
            throw new ValidationException(['email' => ['This password reset link is invalid or has expired.']]);
        }

        $user->password = password_hash($data['password'], PASSWORD_DEFAULT);
        $user->save();

        $broker->delete($data['email']);

        return redirect(route('login'))->with('success', 'Your password has been reset. You can log in now.');
    }
}
