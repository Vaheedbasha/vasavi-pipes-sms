<?php

use App\Http\Controllers\OutwardAttachmentController;
use App\Support\LegacyUrl;
use Illuminate\Support\Facades\Route;

// Private internal application: no public pages. Visitors go to the application, which sends guests to its sign-in page.
Route::redirect('/', '/app');

// Bookmarks and links from the earlier admin panel (/admin/...) keep working: they land on the application.
Route::redirect('/admin', '/app');
Route::get('/admin/{path}', fn (string $path) => redirect(LegacyUrl::translate('/admin/'.$path)))->where('path', '.*');

Route::get('/outward-attachments/{attachment}', [OutwardAttachmentController::class, 'show'])
    ->middleware('web')
    ->name('outward-attachments.show');

require __DIR__.'/sms.php';
