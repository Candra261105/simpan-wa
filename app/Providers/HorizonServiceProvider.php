<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    protected function authorization(): void
    {
        Gate::define('viewHorizon', fn ($user) => $user
            && $user->status === 'aktif' && $user->role === 'admin_provinsi');
        // Jangan membuka dashboard tanpa autentikasi, termasuk environment local.
        Horizon::auth(fn ($request) => Gate::allows('viewHorizon', $request->user()));
    }
}
