<?php

use App\Http\Controllers\OutwardAttachmentController;
use App\Http\Controllers\ReturnAttachmentController;
use Illuminate\Support\Facades\Route;

// Private internal application: no public pages. Send visitors to the panel login.
Route::redirect('/', '/admin');

Route::get('/outward-attachments/{attachment}', [OutwardAttachmentController::class, 'show'])
    ->middleware('web')
    ->name('outward-attachments.show');

Route::get('/return-attachments/{attachment}', [ReturnAttachmentController::class, 'show'])
    ->middleware('web')
    ->name('return-attachments.show');

require __DIR__.'/sms.php';
