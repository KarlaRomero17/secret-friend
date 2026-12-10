<?php

use App\Http\Controllers\RevealPageController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/reveal/{token}', [RevealPageController::class, 'show'])
    ->withoutMiddleware('web')
    ->middleware('throttle:60,1')
    ->name('reveal.show');
