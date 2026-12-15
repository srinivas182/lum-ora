<?php

use App\Http\Controllers\DesignSystemController;
use Illuminate\Support\Facades\Route;

// Sprint 0: design-system reference. Replaced by the public website and portal sign-in in later sprints.
Route::get('/', DesignSystemController::class)->name('design-system');
