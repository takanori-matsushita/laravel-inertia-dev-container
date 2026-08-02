<?php

use App\Http\Controllers\Api\AuthTokenController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/tokens/create', [AuthTokenController::class, 'store']);

Route::post('/tokens/refresh', [AuthTokenController::class, 'refresh'])->middleware('auth:sanctum');
