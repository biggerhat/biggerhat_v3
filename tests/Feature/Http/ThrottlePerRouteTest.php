<?php

use Illuminate\Support\Facades\Route;

it('gives each route its own counter for an unprefixed throttle', function () {
    Route::middleware(['web', 'throttle:2,1'])->group(function () {
        Route::get('/_t/a', fn () => 'a')->name('t.a');
        Route::get('/_t/b', fn () => 'b')->name('t.b');
    });

    $this->get('/_t/a')->assertOk();
    $this->get('/_t/a')->assertOk();
    $this->get('/_t/a')->assertStatus(429);
    // A different route still has its whole allowance.
    $this->get('/_t/b')->assertOk();
});

it('keeps a shared explicit prefix shared and still supports named limiters', function () {
    Route::middleware(['web', 'throttle:1,1,shared'])->group(function () {
        Route::get('/_t/c', fn () => 'c')->name('t.c');
        Route::get('/_t/d', fn () => 'd')->name('t.d');
    });
    Route::middleware(['web', 'throttle:api'])->get('/_t/e', fn () => 'e')->name('t.e');

    $this->get('/_t/c')->assertOk();
    $this->get('/_t/d')->assertStatus(429);
    $this->get('/_t/e')->assertOk();
});
