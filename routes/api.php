<?php

use App\Http\Controllers\CheckDataController;
use App\Http\Controllers\ClickIdController;
use App\Http\Controllers\ot\ReportOtController;
use App\Http\Controllers\ot\SubscribeOtController;
use App\Http\Controllers\StatasticController;
use App\Http\Controllers\sub\PinSubscribeController;
use App\Http\Controllers\sub\RebillController;
use App\Http\Controllers\sub\ReportController;
use App\Http\Controllers\sub\SubscribeController;
use App\Http\Controllers\TestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Дефолтный scaffold-роут Laravel/Sanctum — к самому сервису отношения не имеет.
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

//Add clickid log url
Route::post('/addData', [ClickIdController::class, 'insertClickID']);
//Add API data clickid log url
Route::post('/addDataWRAPI', [ClickIdController::class, 'insertClickIdAPI']);

// MediaPayPlus MO/DN-коллбэки (флоу подписки)
Route::match(['get', 'post'],'/sub/notification',  [ReportController::class, 'notification'])->middleware('mo.notification');
Route::match(['get', 'post'],'/sub/delivery',[SubscribeController::class, 'smsDeliveryAction'])->middleware('mo.delivery');

//check number url
Route::post('/checkMsisdn', [CheckDataController::class, 'checkMsisdn']);

//check msisdn in admin
Route::post('/checkNumber',[StatasticController::class, 'checkApiNumber'])->middleware('api.key');

//download data to admin
Route::post('/rawAdmin',[StatasticController::class, 'getRawDataAPIAdmin'])->middleware('api.key');;
Route::post('/admin-raw-csv',[StatasticController::class, 'getRawDataAPICSV'])->middleware('api.key');

// Вход в флоу подписки: приём MSISDN с лендинга (первый шаг, до MO/DN выше)
Route::post('/confirm-mo-generation',[PinSubscribeController::class, 'addNumber'])->middleware('add.number', 'api.key');
// Alias for the old path — keep working until landing pages are confirmed switched to /confirm-mo-generation.
Route::post('/confirm-pin-generation',[PinSubscribeController::class, 'addNumber'])->middleware(['add.number', 'api.key']);

// check user flag in service access
Route::post('/checkUnqId', [CheckDataController::class, 'checkUniqueId'])->middleware('api.key');
Route::post('/addBlackList', [CheckDataController::class, 'addBlackList']);

Route::post('/events', [CheckDataController::class, 'insertEvents']);

//test url — dev/debug-эндпоинт, не для продакшена.
Route::match(['get', 'post'],'/test', [TestController::class, 'test']);

//update landing clickbutton Data
Route::post('/updateDataWR', [CheckDataController::class, 'updateClickButton']);

Route::get('/insertClickLogTemp',[ClickIdController::class, 'insertClickLogTemp']);

Route::get('/delClickLog',[ClickIdController::class, 'delClickLog']);

// Ежедневный cron-вход ребилла (последний шаг флоу подписки)
Route::get('/rebill', [RebillController::class, 'smsRebill']);


Route::post('/blockNumber',[CheckDataController::class, 'blockNumber']);

Route::post('/getLookupData',[StatasticController::class, 'getLookupData']);

Route::post('/report-data', [StatasticController::class, 'getReportDailyData'])->middleware('api.key');
Route::post('/report-rebills', [StatasticController::class, 'getReportDataWithRebills'])->middleware('api.key');

