<?php

use App\Http\Controllers\OutwardAttachmentController;
use Illuminate\Support\Facades\Route;

// Private internal application: no public pages. Send visitors to the panel login.
Route::redirect('/', '/admin');

Route::get('/outward-attachments/{attachment}', [OutwardAttachmentController::class, 'show'])
    ->middleware('web')
    ->name('outward-attachments.show');

require __DIR__.'/sms.php';
