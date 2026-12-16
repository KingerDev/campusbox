<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request) {
    return Inertia::render('Landing', [
        'audience' => $request->query('pre') === 'podniky' ? 'podniky' : 'studenti',
    ]);
})->name('home');

// Video ukážka na prezentácie. Nie „/video“ – to je skutočný priečinok v public/.
Route::inertia('ukazka', 'Demo')->name('demo');

// Právne stránky (odkazujú na ne aj appka, Google prihlásenie a App Store).
Route::inertia('ochrana-osobnych-udajov', 'Legal/Privacy')->name('legal.privacy');
Route::inertia('obchodne-podmienky', 'Legal/Terms')->name('legal.terms');
Route::inertia('zmazanie-uctu', 'Legal/AccountDeletion')->name('legal.account-deletion');

// Starter kit presmerúva po prihlásení na „dashboard“ – to je panel podniku.
// Správca bez vlastného podniku ide rovno do administrácie.
Route::get('dashboard', fn (Request $request) => redirect()->route(
    $request->user()->is_admin && ! $request->user()->memberships()->exists() ? 'admin.businesses' : 'panel.overview',
))->middleware('auth')->name('dashboard');

// Odkaz z e‑mailu na overenie univerzitného e‑mailu otvorí appku. Token sa tu nespotrebuje – použije ho až appka.
Route::get('app/odkaz/{purpose}/{token}', fn (string $purpose, string $token) => response()
    ->view('app.link', ['purpose' => $purpose, 'deepLink' => config('campusbox.app_scheme').'://verify?token='.$token])
    ->header('Cache-Control', 'no-store'))
    ->whereIn('purpose', ['student'])->where('token', '[A-Za-z0-9]{48}')->name('app.link');

require __DIR__.'/panel.php';
require __DIR__.'/admin.php';

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
