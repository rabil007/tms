<?php

use App\Http\Controllers\Admin\CountryController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\WebManifestController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

Route::get('/manifest.webmanifest', WebManifestController::class)->name('manifest');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::get('overview', OverviewController::class)->name('overview');

    Route::get('schedules/export', [ScheduleController::class, 'export'])
        ->middleware('admin')
        ->name('schedules.export');
    Route::resource('schedules', ScheduleController::class);
    Route::post('schedules/{schedule}/approve', [ScheduleController::class, 'approve'])
        ->middleware('admin')
        ->name('schedules.approve');

    Route::post('notifications/test', [NotificationController::class, 'sendTest'])
        ->name('notifications.test');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])
        ->name('notifications.read');

    Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])
        ->name('push-subscriptions.store');
    Route::post('push-subscriptions/{pushSubscription}/test', [PushSubscriptionController::class, 'sendTest'])
        ->name('push-subscriptions.test');
    Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy'])
        ->name('push-subscriptions.destroy');
});

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::resource('countries', CountryController::class);
    Route::resource('projects', ProjectController::class);
    Route::resource('roles', RoleController::class);
    Route::resource('users', UserController::class);
});

require __DIR__.'/settings.php';
