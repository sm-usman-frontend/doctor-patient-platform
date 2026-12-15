<?php

use App\Http\Controllers\PublicMediaController;
use App\Http\Controllers\SeoController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Search engines ke liye. Production mein frontend domain ke
// /sitemap.xml aur /robots.txt inhi routes par proxy karein.
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');

// Public media fallback: storage symlink na ho (Windows/XAMPP par aksar
// nahi banta) to bhi /storage/... se image/video mil jaye. Symlink ho
// to web server file seedha deta hai, ye route chalta hi nahi.
Route::get('/storage/{path}', [PublicMediaController::class, 'show'])
    ->where('path', '.+')
    ->name('public-media');
