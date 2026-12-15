<?php

use App\Http\Controllers\Api\V1\CurriculumController;
use App\Http\Controllers\Api\V1\MetaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->middleware('throttle:api')->group(function (): void {
    Route::get('meta', MetaController::class)->name('meta');
    Route::get('curriculum/phases', [CurriculumController::class, 'phases'])->name('curriculum.phases');
    Route::get('curriculum/grades/{grade:code}/subjects', [CurriculumController::class, 'subjects'])->name('curriculum.subjects');
});
