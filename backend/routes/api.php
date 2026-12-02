<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\ExploreController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\SwipeController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::patch('me', [AuthController::class, 'updateProfile']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('explore', [ExploreController::class, 'index']);
    Route::get('feed', [FeedController::class, 'index']);

    Route::post('uploads/signature', [UploadController::class, 'signature'])->middleware('throttle:30,1');
    Route::post('items', [ItemController::class, 'store'])->middleware('throttle:20,1');
    Route::get('me/items', [ItemController::class, 'mine']);
    Route::get('items/{item}', [ItemController::class, 'show'])->whereUuid('item');
    Route::patch('items/{item}', [ItemController::class, 'update'])->whereUuid('item');
    Route::delete('items/{item}', [ItemController::class, 'destroy'])->whereUuid('item');

    Route::post('swipes', [SwipeController::class, 'store'])->middleware('throttle:240,1');
    Route::delete('swipes/last', [SwipeController::class, 'destroyLast']);
    Route::get('wishlist', [SwipeController::class, 'wishlist']);

    Route::post('conversations', [ConversationController::class, 'store'])->middleware('throttle:60,1');
    Route::get('conversations', [ConversationController::class, 'index']);
    Route::get('conversations/unread', [ConversationController::class, 'unread']);
    Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->whereUuid('conversation');
    Route::get('conversations/{conversation}/messages', [ConversationController::class, 'messages'])->whereUuid('conversation');
    Route::post('conversations/{conversation}/messages', [ConversationController::class, 'sendMessage'])
        ->whereUuid('conversation')->middleware('throttle:120,1');
    Route::get('orders/quote', [OrderController::class, 'quote']);
    Route::post('orders/checkout', [OrderController::class, 'checkout'])->middleware('throttle:10,1');
    Route::get('orders', [OrderController::class, 'index']);
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereUuid('order');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->whereUuid('order')->middleware('throttle:10,1');
    Route::post('orders/{order}/dispute', [OrderController::class, 'dispute'])->whereUuid('order')->middleware('throttle:10,1');
    Route::post('orders/{order}/confirm-delivery', [OrderController::class, 'confirmDelivery'])
        ->whereUuid('order')->middleware('throttle:30,1');

    Route::post('conversations/{conversation}/read', [ConversationController::class, 'markRead'])->whereUuid('conversation');
    Route::patch('messages/{message}/offer', [OfferController::class, 'respond'])->whereUuid('message');
});

// Webhook Paystack : pas de token, la signature HMAC-SHA512 fait foi
Route::post('webhooks/paystack', [WebhookController::class, 'paystack'])->middleware('paystack.signature');

Route::middleware('auth:sanctum')->get('/user', fn (\Illuminate\Http\Request $request) => $request->user());
