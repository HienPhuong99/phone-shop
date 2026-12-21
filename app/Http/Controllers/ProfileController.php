<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use App\Notifications\EmailChanged;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $oldEmail = $user->email;
        $user->fill($request->safe()->except('current_password'));

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($user->wasChanged('email')) {
            // The change is already saved: a mail server that is down (or SMTP
            // blocked on the host) must not show the customer an error page.
            try {
                Notification::route('mail', $oldEmail)->notify(new EmailChanged($user->email));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['bail', 'required', 'string', 'current_password'],
        ]);

        $user = $request->user();

        // The last admin deleting themself would lock everyone out of the shop's back office.
        if ($user->is_admin && User::where('is_admin', true)->count() === 1) {
            throw ValidationException::withMessages([
                'password' => 'Đây là tài khoản quản trị duy nhất nên không thể xoá.',
            ])->errorBag('userDeletion');
        }

        Auth::logout();

        // Addresses an order shipped to stay as that order's record (detached
        // by the foreign key); saved addresses no order used go with the account.
        Address::where('user_id', $user->id)
            ->whereNotIn('id', Order::whereNotNull('address_id')->select('address_id'))
            ->delete();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
