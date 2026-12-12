<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

use App\Http\Controllers\FacilitySessionController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [FacilitySessionController::class, 'create'])->name('login');

Route::post('/login', [FacilitySessionController::class, 'store'])
    ->middleware('throttle:login')
    ->name('facility.login.store');

Route::post('/logout', [FacilitySessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');
