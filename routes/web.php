<?php

use Illuminate\Support\Facades\Route;

// The panel is one page. Its own router reads the address.
Route::view('/{path?}', 'panel')->where('path', '(login|orders(/.*)?)?');
