<?php

namespace App\Http\Controllers\Auth;

// use Carbon\Carbon;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
// use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Hash as FacadesHash;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function showLinkRequestForm()
    {
        return view('auth.passwords.email');
    }

    public function sendResetLinkEmail(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::where('email', $request->email)->first();

        if ($user) {
            $token = Str::random(64);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                [
                    'token' => Hash::make($token),
                    'created_at' => now(),
                ]
            );

            $resetLink = route('password.reset.form', ['token' => $token, 'email' => $user->email]);

            Mail::raw(
                "Hello {$user->name},\n\nUse the link below to reset your password:\n{$resetLink}\n\nIf you did not request this, you can ignore this email.",
                function ($message) use ($user) {
                    $message->to($user->email)
                        ->subject('Reset Your Password');
                }
            );
        }

        return back()->with('status', 'If this email exists, a password reset link has been sent.');
    }

    /**
     * Show the password reset form.
     */
    public function showResetForm($token, Request $request)
    {
        $record = $this->resetRecordForToken($token);

        if (! $record) {
            abort(403, 'Invalid or expired reset link.');
        }

        return view('auth.passwords.reset', [
            'token' => $token,
            'email' => $request->email,
        ]);
    }

    /**
     * Handle the reset request.
     */
    /*public function reset(Request $request)
    {
        $request->validate([
            'token'    => 'required',
            'email'    => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        // Attempt to reset
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, $password) {
                $user->password = Hash::make($password);
                $user->save();

                Log::info("Password reset successful for user ID {$user->id}");
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', __($status));
        }

        return back()->withErrors(['email' => __($status)]);
    }*/

    public function reset(Request $request)
    {
        // Log::info('Password reset request received', $request->all());

        $request->validate([
            'token' => 'required',
            'password' => 'required|min:8|confirmed',
        ]);
        // Log::info('Validation passed');

        $record = $this->resetRecordForToken($request->token);

        if (! $record) {
            return back()->withErrors(['token' => 'Invalid or expired reset link.']);
        }
        // Log::info('Found matching password reset record', ['email' => $record->email]);

        $user = User::where('email', $record->email)->firstOrFail();
        // Log::info('User fetched', ['user_id' => $user->id, 'email' => $user->email]);

        $user->password = Hash::make($request->password);
        // A new password ends any "remember me" sign-in made with the old one.
        $user->setRememberToken(Str::random(60));
        $user->save();

        DB::table('password_reset_tokens')->where('email', $record->email)->delete();

        return redirect()
            ->route('login')
            ->with('status', 'Your password was updated. Sign in with the new one.');
    }

    private function resetRecordForToken(string $token): ?object
    {
        $expiresAfterMinutes = (int) config('auth.passwords.users.expire');

        $cutoff = now()->subMinutes($expiresAfterMinutes);

        // Expired links can never be used: clear them, so only live links are hash-checked.
        DB::table('password_reset_tokens')->where('created_at', '<', $cutoff)->delete();

        $record = DB::table('password_reset_tokens')
            ->where('created_at', '>=', $cutoff)
            ->get()
            ->first(fn ($row) => Hash::check($token, $row->token));

        if (! $record) {
            return null;
        }

        $createdAt = $record->created_at ? Carbon::parse($record->created_at) : null;
        if (! $createdAt || $createdAt->lt(now()->subMinutes($expiresAfterMinutes))) {
            DB::table('password_reset_tokens')->where('email', $record->email)->delete();

            return null;
        }

        return $record;
    }
}
