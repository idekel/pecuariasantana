<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\BirdMovementController;
use App\Http\Controllers\ConsumableController;
use App\Http\Controllers\ConsumableMovementController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\YieldController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware('signed')
    ->name('verification.verify');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::post('/users', [UserController::class, 'store']);
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1');

    Route::get('/projects', [ProjectController::class, 'index']);
    Route::post('/projects', [ProjectController::class, 'store']);
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);
    Route::post('/projects/{project}/collaborators', [ProjectController::class, 'addCollaborator']);
    Route::get('/projects/{project}/balance', [ProjectController::class, 'balance']);
    Route::get('/projects/{project}/unsold-value', [ProjectController::class, 'unsoldValue']);

    Route::get('/projects/{project}/yields/summary', [YieldController::class, 'summary']);
    Route::apiResource('projects.yields', YieldController::class)->shallow();

    Route::get('/projects/{project}/sales', [SaleController::class, 'index']);
    Route::post('/projects/{project}/sales', [SaleController::class, 'store']);

    Route::get('/projects/{project}/expenses', [ExpenseController::class, 'index']);
    Route::post('/projects/{project}/expenses', [ExpenseController::class, 'store']);

    Route::get('/projects/{project}/consumables', [ConsumableController::class, 'index']);
    Route::get('/projects/{project}/consumables/stock-value', [ConsumableController::class, 'stockValue']);
    Route::post('/projects/{project}/consumables', [ConsumableController::class, 'store']);
    Route::get('/consumables/{consumable}', [ConsumableController::class, 'show']);
    Route::patch('/consumables/{consumable}', [ConsumableController::class, 'update']);

    Route::get('/consumables/{consumable}/movements', [ConsumableMovementController::class, 'index']);
    Route::post('/consumables/{consumable}/additions', [ConsumableMovementController::class, 'add']);
    Route::post('/consumables/{consumable}/subtractions', [ConsumableMovementController::class, 'subtract']);

    Route::get('/projects/{project}/birds', [BirdMovementController::class, 'summary']);
    Route::get('/projects/{project}/birds/movements', [BirdMovementController::class, 'index']);
    Route::post('/projects/{project}/birds/additions', [BirdMovementController::class, 'add']);
    Route::post('/projects/{project}/birds/deaths', [BirdMovementController::class, 'recordDeaths']);
    Route::post('/projects/{project}/birds/removals', [BirdMovementController::class, 'remove']);
});
