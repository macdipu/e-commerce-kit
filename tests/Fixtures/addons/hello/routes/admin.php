<?php

use Illuminate\Support\Facades\Route;

Route::get('/hello', fn () => 'Hello from an add-on')->middleware('can:hello.view')->name('hello');
