<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\SystemConfigurationController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Roles and users: the permission for each action (view roles, create roles, ...) is declared in
    // the controller's middleware(), not here. Ids are raw integers (`{id}` + whereNumber).
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::get('/roles/{id}/edit', [RoleController::class, 'edit'])
        ->whereNumber('id')->name('roles.edit');
    Route::put('/roles/{id}', [RoleController::class, 'update'])
        ->whereNumber('id')->name('roles.update');
    Route::delete('/roles/{id}', [RoleController::class, 'destroy'])
        ->whereNumber('id')->name('roles.destroy');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::post('/users/{id}/invite', [UserController::class, 'invite'])
        ->whereNumber('id')->name('users.invite');
    Route::get('/users/{id}/edit', [UserController::class, 'edit'])
        ->whereNumber('id')->name('users.edit');
    Route::put('/users/{id}', [UserController::class, 'update'])
        ->whereNumber('id')->name('users.update');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])
        ->whereNumber('id')->name('users.destroy');

    Route::get('/syncs', [SyncController::class, 'index'])->name('syncs.index');
    Route::get('/syncs/farm-planning', [SyncController::class, 'farmPlanning'])->name('syncs.farm-planning');
    Route::get('/syncs/daily-farm', [SyncController::class, 'dailyFarm'])->name('syncs.daily-farm');
    Route::get('/syncs/data-updates',[SyncController::class, 'dataUpdates'])->name('syncs.data-updates');
    Route::get('/syncs/log', [SyncController::class, 'log'])->name('syncs.log');
    Route::post('/syncs', [SyncController::class, 'store'])->name('syncs.store');
    Route::post('/syncs/{id}/cancel', [SyncController::class, 'cancel'])
        ->whereNumber('id')->name('syncs.cancel');

    Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules.index');
    Route::put('/schedules', [ScheduleController::class, 'update'])->name('schedules.update');
    Route::get('/schedules/log', [ScheduleController::class, 'log'])->name('schedules.log');

    // Read only: no route changes or deletes an entry.
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

    Route::get('/system-configuration', [SystemConfigurationController::class, 'index'])->name('system-configuration.index');
    Route::put('/system-configuration', [SystemConfigurationController::class, 'update'])->name('system-configuration.update');
});

require __DIR__.'/auth.php';
