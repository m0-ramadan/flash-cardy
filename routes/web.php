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

// Route::get('/', function () {
//     return view('welcome');
// })->name('website.home');

// Route::get('/privacy-police', function () {
//     return view('website.pages.privacy');
// })->name('website.privacy');

// Route::get('/products', function () {
//     return view('website.pages.privacy');
// })->name('website.products');

// Route::get('/product/{id}', function () {
//     return view('website.pages.product.product');
// })->name('website.product');

// Route::get('/unreachable-product', function () {
//     return view('website.pages.product.unreachable');
// })->name('website.product.unreachable');

// Route::get('/f-a-q', function () {
//     return view('website.pages.faq');
// })->name('website.faq');


// EZYAI:ROUTES:START
Route::prefix('ezyai')->middleware(['auth:admin'])->group(function () {
    Route::view('/settings', 'ezyai.settings')->name('ezyai.settings');
    Route::view('/sales-reports', 'ezyai.sales-reports')->name('ezyai.reports');
    Route::view('/assistant', 'ezyai.assistant')->name('ezyai.assistant');
    Route::view('/geo', 'ezyai.geo')->name('ezyai.geo');
    Route::view('/modules', 'ezyai.modules')->name('ezyai.modules');
    Route::view('/updates', 'ezyai.updates')->name('ezyai.updates');
    Route::post('/updates/apply', [\App\Http\Controllers\EzyAiCopilotController::class, 'applyUpdate'])->name('ezyai.updates.apply');
    Route::post('/updates/rollback', [\App\Http\Controllers\EzyAiCopilotController::class, 'rollbackUpdate'])->name('ezyai.updates.rollback');
    Route::post('/copilot/chat', [\App\Http\Controllers\EzyAiCopilotController::class, 'chat'])->name('ezyai.copilot.chat');
    Route::post('/copilot/confirm', [\App\Http\Controllers\EzyAiCopilotController::class, 'confirmAction'])->name('ezyai.copilot.confirm');
    Route::get('/copilot/conversations', [\App\Http\Controllers\EzyAiCopilotController::class, 'listConversations'])->name('ezyai.copilot.conversations');
    Route::post('/copilot/conversations', [\App\Http\Controllers\EzyAiCopilotController::class, 'createConversation'])->name('ezyai.copilot.conversations.create');
    Route::patch('/copilot/conversations/{id}', [\App\Http\Controllers\EzyAiCopilotController::class, 'updateConversation'])->name('ezyai.copilot.conversations.update');
    Route::delete('/copilot/conversations/{id}', [\App\Http\Controllers\EzyAiCopilotController::class, 'deleteConversation'])->name('ezyai.copilot.conversations.delete');
    Route::get('/copilot/conversations/{id}/messages', [\App\Http\Controllers\EzyAiCopilotController::class, 'getMessages'])->name('ezyai.copilot.messages');
    Route::get('/copilot/export', [\App\Http\Controllers\EzyAiCopilotController::class, 'exportReport'])->name('ezyai.copilot.export');
    Route::get('/copilot/settings', [\App\Http\Controllers\EzyAiCopilotController::class, 'getSettings'])->name('ezyai.copilot.settings.get');
    Route::post('/copilot/settings', [\App\Http\Controllers\EzyAiCopilotController::class, 'saveSettings'])->name('ezyai.copilot.settings.save');
    Route::get('/copilot/audit', [\App\Http\Controllers\EzyAiCopilotController::class, 'getAuditLogs'])->name('ezyai.copilot.audit');
    Route::get('/copilot/reports-data', [\App\Http\Controllers\EzyAiCopilotController::class, 'getReportsData'])->name('ezyai.copilot.reports.data');
    Route::post('/copilot/write', [\App\Http\Controllers\EzyAiCopilotController::class, 'writeField'])->name('ezyai.copilot.write');
});
// EZYAI:ROUTES:END
\Illuminate\Support\Facades\Route::match(['get','post'],'/ezyai/geo',\App\Http\Controllers\EzyGeoController::class)->middleware(['auth:admin','throttle:90,1'])->name('ezyai.geo');
