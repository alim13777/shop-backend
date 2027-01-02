<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/otp/send', [AuthController::class, 'sendOtp'])->middleware('throttle:5,1');
Route::post('/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');

Route::get('/categories', [CatalogController::class, 'categories']);
Route::get('/products', [CatalogController::class, 'products']);
Route::get('/launch-product', [CatalogController::class, 'launchProduct']);
Route::get('/products/{slug}', [CatalogController::class, 'product']);
Route::get('/provinces', [AddressController::class, 'provinces']);
Route::match(['get', 'post'], '/payments/callback', [PaymentController::class, 'callback'])->name('payments.callback');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/cart', [CartController::class, 'index']);
    Route::post('/cart', [CartController::class, 'store']);
    Route::patch('/cart/{item}', [CartController::class, 'update']);
    Route::delete('/cart/{item}', [CartController::class, 'destroy']);
    Route::apiResource('addresses', AddressController::class)->except('show');
    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::get('/orders/{order}/invoice', [OrderController::class, 'invoice']);
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::post('/orders/{order}/pay', [PaymentController::class, 'start'])->middleware('throttle:10,1');

    Route::middleware(EnsureAdmin::class)->prefix('admin')->group(function () {
        Route::apiResource('products', Admin\ProductController::class)->except('show');
        Route::delete('/product-images/{image}', [Admin\ProductController::class, 'destroyImage']);
        Route::delete('/products/{product}/cover', [Admin\ProductController::class, 'destroyCover']);
        Route::apiResource('categories', Admin\CategoryController::class)->only(['store', 'update', 'destroy']);
        Route::get('/dashboard', [Admin\DashboardController::class, 'index']);
        Route::apiResource('users', Admin\UserController::class)->except('show');
        Route::get('/provinces', [Admin\LocationController::class, 'index']);
        Route::post('/provinces', [Admin\LocationController::class, 'storeProvince']);
        Route::put('/provinces/{province}', [Admin\LocationController::class, 'updateProvince']);
        Route::delete('/provinces/{province}', [Admin\LocationController::class, 'destroyProvince']);
        Route::post('/provinces/{province}/cities', [Admin\LocationController::class, 'storeCity']);
        Route::put('/cities/{city}', [Admin\LocationController::class, 'updateCity']);
        Route::delete('/cities/{city}', [Admin\LocationController::class, 'destroyCity']);
        Route::get('/orders', [Admin\OrderController::class, 'index']);
        Route::patch('/orders/{order}', [Admin\OrderController::class, 'update']);
    });
});
