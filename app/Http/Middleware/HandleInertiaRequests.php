<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * Root Blade template rendered for every Inertia response.
     */
    protected $rootView = 'app';

    /**
     * Determine the asset version (forces a full reload when the build changes).
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }
}
