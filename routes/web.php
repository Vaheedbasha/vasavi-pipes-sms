<?php

use App\Http\Controllers\OutwardAttachmentController;
use App\Support\LegacyUrl;
use Illuminate\Support\Facades\Route;

// Private internal application: no public pages. Visitors go to the application, which sends guests to its sign-in page.
Route::redirect('/', '/app');

// Bookmarks and links from the earlier admin panel (/admin/...) keep working: they land on the application.
Route::redirect('/admin', '/app');
Route::get('/admin/{path}', fn (string $path) => redirect(LegacyUrl::translate('/admin/'.$path)))->where('path', '.*');

// Web app manifest (installable app). Public and static: it holds only the app name, colours and icon URLs.
// Built from url() so it stays correct wherever the application is hosted (root domain or sub-folder).
Route::get('/manifest.webmanifest', function () {
    $icon = fn (string $file, string $size, string $purpose = 'any') => [
        'src' => url('icons/'.$file), 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose,
    ];

    return response()->json([
        'name' => 'Vasavi Pipes Stores Management System',
        'short_name' => 'Vasavi SMS',
        'description' => 'Stores and inventory management for Vasavi Pipes Private Limited.',
        'id' => url('/app'),
        'start_url' => url('/app'),
        'scope' => url('/'),
        'display' => 'standalone',
        'orientation' => 'any',
        'background_color' => '#f4f6fa',
        'theme_color' => '#142b4a',
        'icons' => [
            $icon('icon-192.png', '192x192'),
            $icon('icon-512.png', '512x512'),
            $icon('icon-maskable-512.png', '512x512', 'maskable'),
        ],
    ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES)
        ->header('Cache-Control', 'public, max-age=3600');
})->name('pwa.manifest');

Route::get('/outward-attachments/{attachment}', [OutwardAttachmentController::class, 'show'])
    ->middleware('web')
    ->name('outward-attachments.show');

require __DIR__.'/sms.php';
