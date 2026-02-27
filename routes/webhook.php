<?php

use Abdasis\Duitku\Http\Controllers\DuitkuCallbackController;
use Illuminate\Support\Facades\Route;

$prefix = config('duitku.route_prefix', 'duitku');

Route::post("{$prefix}/callback", DuitkuCallbackController::class)
    ->name('duitku.callback');
