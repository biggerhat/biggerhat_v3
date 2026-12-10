<?php

use App\Http\Controllers\Settings\OfflineController;
use App\Http\Controllers\Settings\OverviewController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    // My Hub is the logged-in home; /settings now just leads to the account pages.
    Route::get('hub', [OverviewController::class, 'index'])->name('overview');
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/offline', [OfflineController::class, 'index'])->name('offline.index');
    Route::get('settings/offline/cards', [OfflineController::class, 'cards'])->name('offline.cards')->middleware('throttle:30,1');

    Route::get('settings/appearance', function () {
        return Inertia::render('Settings/Appearance');
    })->name('appearance');
});
