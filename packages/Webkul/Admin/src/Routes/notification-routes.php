<?php

use Illuminate\Support\Facades\Route;
use Webkul\Admin\Http\Controllers\NotificationController;
use Webkul\Admin\Http\Controllers\PushSubscriptionController;

/**
 * Notification routes.
 */
Route::controller(NotificationController::class)->group(function () {
    Route::get('notifications', 'index')->name('admin.notification.index');

    Route::get('get-notifications', 'getNotifications')->name('admin.notification.get_notification');

    Route::get('viewed-notifications/{orderId}', 'viewedNotifications')->name('admin.notification.viewed_notification');

    Route::post('read-all-notifications', 'readAllNotifications')->name('admin.notification.read_all');
});

/**
 * Web Push subscription routes.
 */
Route::controller(PushSubscriptionController::class)->prefix('push-subscriptions')->group(function () {
    Route::get('status', 'status')->name('admin.push_subscriptions.status');

    Route::post('', 'store')->name('admin.push_subscriptions.store');

    Route::delete('', 'destroy')->name('admin.push_subscriptions.destroy');

    Route::post('test', 'sendTest')->name('admin.push_subscriptions.test');
});
