<?php


use App\Http\Controllers\sub\ReportController;
use App\Http\Controllers\sub\SubscribeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Health check — не JSON, просто строка "ok".
Route::get('/', function () {
    return 'ok';
});


// Те же контроллеры, что /api/sub/delivery и /api/sub/notification в routes/api.php —
// без /api-префикса и без middleware NormalizesMoDelivery/NormalizesMoNotification.
// Похоже на остаток от шаблона другой гео-интеграции.
//MO delivery URL
    Route::post('/cz/mo', [SubscribeController::class, 'smsDeliveryAction']);
//MO notification URL
    Route::post('/cz/mo/report',[ReportController::class, 'notification']);


// Project documentation
Route::get('/docs', fn () => view('docs.index'));
Route::get('/docs/api-reference', fn () => view('docs.api-reference'));
Route::get('/docs/mediapayplus-api', fn () => view('docs.mediapayplus-api'));




