<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CatalogFeedProxyController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromoCodeController;
use App\Http\Controllers\SettingsController;
use App\Http\Middleware\AuthenticateCatalogFeedProxy;
use Illuminate\Support\Facades\Route;

// Auth (phone OTP)
Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
    Route::post('otp/request', 'requestOtp')->middleware('throttle:otp-request')->name('otp.request');
    Route::post('otp/verify', 'verifyOtp')->name('otp.verify');
    Route::post('logout', 'logout')->middleware('auth:sanctum')->name('logout');
});

// Public storefront
Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');

Route::middleware('throttle:120,1')->group(function () {
    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('brands', [BrandController::class, 'index'])->name('brands.index');
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::get('products/{visibleProduct}', [ProductController::class, 'show'])->whereNumber('visibleProduct')->name('products.show');

    Route::get('promo-codes/{code}', [PromoCodeController::class, 'show'])->name('promo-codes.show');
    Route::post('promo-codes/{code}/visit', [PromoCodeController::class, 'visit'])->name('promo-codes.visit');
});

// Signed-in customer
Route::middleware('auth:sanctum')->group(function () {
    Route::get('user', [ProfileController::class, 'show'])->name('user.show');
    Route::patch('user', [ProfileController::class, 'update'])->name('user.update');

    Route::prefix('orders')->name('orders.')->controller(OrderController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{order}', 'show')->whereNumber('order')->can('view', 'order')->name('show');
        Route::get('{order}/attachment', 'attachment')->whereNumber('order')->can('view', 'order')->name('attachment');
    });
});

// Catalog feed relay for local syncs (basic auth)
Route::middleware([AuthenticateCatalogFeedProxy::class, 'throttle:30,1'])
    ->prefix('catalog-feed')
    ->name('catalog-feed.')
    ->controller(CatalogFeedProxyController::class)
    ->group(function () {
        Route::get('categories', 'categories')->name('categories');
        Route::get('products', 'products')->name('products');
    });

// Admin
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('dashboard', Admin\DashboardController::class)->name('dashboard');
    Route::post('catalog/sync', Admin\CatalogSyncController::class)->name('catalog.sync');

    Route::prefix('settings')->name('settings.')->controller(Admin\SettingsController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'update')->name('update');
        Route::post('upload-logo', 'uploadLogo')->name('upload-logo');
        Route::post('upload-favicon', 'uploadFavicon')->name('upload-favicon');
    });

    Route::prefix('products')->name('products.')->controller(Admin\ProductController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{product}', 'show')->whereNumber('product')->name('show');
        Route::put('{product}', 'update')->whereNumber('product')->name('update');
    });

    Route::prefix('categories')->name('categories.')->controller(Admin\CategoryController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('{category}', 'update')->whereNumber('category')->name('update');
    });

    Route::prefix('orders')->name('orders.')->controller(Admin\OrderController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{order}', 'show')->whereNumber('order')->name('show');
        Route::patch('{order}', 'update')->whereNumber('order')->name('update');
        Route::get('{order}/attachment', 'attachment')->whereNumber('order')->name('attachment');
    });

    Route::prefix('messages')->name('messages.')->controller(Admin\MessageController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::patch('{message}', 'update')->whereNumber('message')->name('update');
    });

    Route::prefix('promotions')->name('promotions.')->controller(Admin\BrandPromotionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::patch('{promotion}/end', 'end')->whereNumber('promotion')->name('end');
    });

    Route::prefix('promo-codes')->name('promo-codes.')->controller(Admin\PromoCodeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::patch('{promoCode}/end', 'end')->whereNumber('promoCode')->name('end');
    });
});
