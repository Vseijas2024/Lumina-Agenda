<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::livewire('/reservar/{slug}', 'public.booking')->name('public.booking');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function (Request $request) {
        if ($request->user()?->role === 'super_admin') {
            return redirect()->route('admin.tenants');
        }

        return redirect()->route('business.dashboard');
    })->name('dashboard');
});

Route::middleware(['auth', 'tenant.active'])
    ->prefix('business')
    ->name('business.')
    ->group(function () {
        Route::livewire('/dashboard', 'business.dashboard')
            ->middleware('role:owner,staff')
            ->name('dashboard');

        Route::livewire('/services', 'business.services')
            ->middleware('role:owner')
            ->name('services');

        Route::livewire('/clients', 'business.clients')
            ->middleware('role:owner,staff')
            ->name('clients');

        Route::livewire('/settings', 'business.settings')
            ->middleware('role:owner')
            ->name('settings');

        Route::livewire('/team', 'business.team')
            ->middleware('role:owner')
            ->name('team');
    });

Route::middleware(['auth', 'role:super_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::livewire('/tenants', 'admin.tenants')->name('tenants');
    });

require __DIR__.'/settings.php';