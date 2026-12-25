<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    $frontendUrl = rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/');
    return redirect()->away($frontendUrl);
});

// Only reached when the photo is not on disk (public/storage serves it otherwise):
// put it back from the database copy.
Route::get('/storage/{path}', function (string $path) {
    abort_if(str_contains($path, '..'), 404);
    $file = \App\Models\StoredFile::where('path', $path)->first();
    abort_if(!$file || !str_starts_with($file->mime, 'image/'), 404);
    \Illuminate\Support\Facades\Storage::disk('public')->put($path, $file->data);

    return response($file->data, 200, [
        'Content-Type' => $file->mime,
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('path', '.*')->withoutMiddleware('web');
