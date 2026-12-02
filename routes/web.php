<?php

use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\RestaurantController;
use App\Http\Middleware\RestaurantStaff;
use Illuminate\Support\Facades\Route;

Route::get('/', [RestaurantController::class, 'menu'])->name('home');
Route::get('/table/{table:token}', [RestaurantController::class, 'menu'])->name('restaurant.menu');
Route::post('/table/{table:token}/orders', [RestaurantController::class, 'order'])->middleware('throttle:table-orders');
Route::post('/table/{table:token}/requests', [RestaurantController::class, 'requestService'])->middleware('throttle:table-requests');
Route::get('/table/{table:token}/receipt/{submission}', [RestaurantController::class, 'receipt'])->name('restaurant.receipt');

Route::middleware(['auth', 'verified', RestaurantStaff::class])->group(function () {
    Route::get('/staff', [RestaurantController::class, 'staff'])->name('restaurant.staff');
    Route::get('/staff/kitchen', [RestaurantController::class, 'kitchen'])->name('restaurant.kitchen');
    Route::post('/staff/tables', [RestaurantController::class, 'table']);
    Route::post('/staff/tables/{table}/new-link', [RestaurantController::class, 'newLink']);
    Route::patch('/staff/orders/{order}', [RestaurantController::class, 'status']);
    Route::patch('/staff/requests/{serviceRequest}', [RestaurantController::class, 'resolveRequest']);

    Route::get('/staff/menu', [MenuItemController::class, 'index'])->name('restaurant.menu-items');
    Route::post('/staff/menu', [MenuItemController::class, 'store']);
    // POST (not PUT) so photo uploads work as ordinary multipart form submissions.
    Route::post('/staff/menu/{menuItem}', [MenuItemController::class, 'update']);
    Route::patch('/staff/menu/{menuItem}/sold-out', [MenuItemController::class, 'soldOut']);
    Route::delete('/staff/menu/{menuItem}', [MenuItemController::class, 'destroy']);
});

Route::get('/dashboard', static fn () => auth()->user()->restaurant_staff ? to_route('restaurant.staff') : inertia('dashboard'))->middleware(['auth', 'verified'])->name('dashboard');

require __DIR__.'/settings.php';
