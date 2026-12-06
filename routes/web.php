<?php

use Illuminate\Support\Facades\Route;

// Private internal application: no public pages. Send visitors to the panel login.
Route::redirect('/', '/admin');
