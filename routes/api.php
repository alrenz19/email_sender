<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MrbsNotificationController;

// MRBS Notification Endpoint
Route::post('mrbs-notify', [MrbsNotificationController::class, 'handleNotification']);


Route::get('/health', [EmailController::class, 'healthCheck']);
Route::get('/queue-status', [EmailController::class, 'getQueueStatus']);
Route::get('/failed-emails', [EmailController::class, 'getFailedEmails']);

Route::post('/send-emails', [EmailController::class, 'sendEmails']);
Route::post('/send-emails-immediately', [EmailController::class, 'sendEmailsImmediately']);
Route::post('/retry-emails', [EmailController::class, 'retryEmails']);
Route::post('/cleanup-emails', [EmailController::class, 'cleanupEmails']);
Route::post('/test-email', [EmailController::class, 'testEmail']);