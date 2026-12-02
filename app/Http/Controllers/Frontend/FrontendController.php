<?php

namespace App\Http\Controllers\Frontend;

use App\Models\Addon;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FrontendController
{
    public function index()
    {
        // Check if the user is already authenticated
        if (Auth::check()) {
            // Redirect based on user role
            $user = Auth::user();

            // If the user is already on the home page, don't redirect again
            if (request()->routeIs('home') && !in_array($user->role_id, [1, 2, 3])) {
                return view('frontend.landing');
            }

            if (in_array($user->role_id, [1, 2, 3])) { // Admin roles
                return redirect()->route('backend.dashboard');
            } else {
                return redirect()->route('home');
            }
        }
        return view('frontend.landing');
    }

    public function pricing()
    {
        // Until plans are decided the page collects early-access registrations instead of showing prices.
        if (! config('prelaunch.pricing_public')) {
            return view('frontend.pricing-early-access');
        }

        $plans = Plan::where('is_active', 1)
            ->where('target_account_type', 'landlord')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $addons = Addon::where('is_active', 1)
            ->orderBy('addon_type')
            ->orderBy('name')
            ->get();

        return view('frontend.pricing', compact('plans', 'addons'));
    }
    

}
