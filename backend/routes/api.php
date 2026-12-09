<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;

use App\Http\Controllers\Api\V1\ActivityController;
use App\Http\Controllers\Api\V1\ActivityExecutionController;

Route::prefix('v1')->group(function () {

    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');

    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware('auth:sanctum');

    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware(['auth:sanctum', 'throttle:api-read']);

    Route::patch('/user/timezone', [AuthController::class, 'updateTimezone'])
        ->middleware(['auth:sanctum', 'throttle:api-write']);

    Route::post('/activities', [ActivityController::class, 'store'])
        ->middleware(['auth:sanctum', 'throttle:api-write']);

    Route::get('/activities', [ActivityController::class, 'index'])
        ->middleware(['auth:sanctum', 'throttle:api-read']);

    Route::get('/activities/{id}', [ActivityController::class, 'show'])
        ->middleware(['auth:sanctum', 'throttle:api-read']);

    Route::patch('/activities/{id}', [ActivityController::class, 'update'])
        ->middleware(['auth:sanctum', 'throttle:api-write']);

    Route::get('/categories', [CategoryController::class, 'index'])
        ->middleware(['auth:sanctum', 'throttle:api-read']);

    Route::post('/categories', [CategoryController::class, 'store'])
        ->middleware(['auth:sanctum', 'throttle:api-write']);

    Route::patch('/categories/{id}', [CategoryController::class, 'update'])
        ->middleware(['auth:sanctum', 'throttle:api-write']);

    Route::patch('/categories/{id}/status', [CategoryController::class, 'updateStatus'])
        ->middleware(['auth:sanctum', 'throttle:api-write']);

    Route::patch('/activities/{id}/complete', [ActivityController::class, 'complete'])
        ->middleware(['auth:sanctum', 'throttle:api-complete']);

    Route::delete('/categories/{id}', [CategoryController::class, 'destroy'])
        ->middleware(['auth:sanctum', 'throttle:api-write']);

    Route::get('/activities/{id}/executions',[ActivityExecutionController::class, 'index'])
        ->middleware(['auth:sanctum', 'throttle:api-read']);

    Route::post('/activities/{id}/executions', [ActivityExecutionController::class, 'store'])
        ->middleware(['auth:sanctum', 'throttle:api-write']);

    Route::delete('/activities/{id}/executions/{executionId}',[ActivityExecutionController::class, 'destroy'])
        ->middleware(['auth:sanctum', 'throttle:api-delete-execution']);
});
