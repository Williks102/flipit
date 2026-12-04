<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\WithdrawalController;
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
        Route::delete('me', [AccountController::class, 'destroy'])->middleware('throttle:5,1');
    });
});

Route::middleware(['auth:sanctum', 'not.blocked'])->group(function () {
    Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:10,1');
    Route::post('me/verification', [VerificationController::class, 'store'])->middleware('throttle:5,1');
    Route::get('users/{user}/reviews', [ReviewController::class, 'forUser'])->whereUuid('user');
    Route::post('orders/{order}/review', [ReviewController::class, 'store'])->whereUuid('order')->middleware('throttle:10,1');
    Route::post('devices', [DeviceController::class, 'store'])->middleware('throttle:30,1');
    Route::delete('devices', [DeviceController::class, 'destroy']);
    Route::get('withdrawals', [WithdrawalController::class, 'index']);
    Route::post('withdrawals', [WithdrawalController::class, 'store'])->middleware('throttle:10,1');
    Route::post('withdrawals/{withdrawal}/cancel', [WithdrawalController::class, 'cancel'])->whereUuid('withdrawal')->middleware('throttle:10,1');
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
// Webhook FeexPay : signature HMAC-SHA256 + horodatage, vérifiés avant toute logique
Route::post('webhooks/feexpay', [WebhookController::class, 'feexpay'])->middleware('feexpay.signature');

Route::middleware('auth:sanctum')->get('/user', fn (\Illuminate\Http\Request $request) => $request->user());

// Administration : réservée aux comptes is_admin (voir AdminSeeder), journalisée
Route::middleware(['auth:sanctum', 'not.blocked', 'admin'])->prefix('admin')->group(function () {
    Route::get('stats', [Admin\DashboardController::class, 'stats']);

    Route::get('orders', [Admin\OrderAdminController::class, 'index']);
    Route::get('orders/{order}', [Admin\OrderAdminController::class, 'show'])->whereUuid('order');
    Route::post('orders/{order}/refund', [Admin\OrderAdminController::class, 'refund'])->whereUuid('order');
    Route::post('orders/{order}/decline-cancellation', [Admin\OrderAdminController::class, 'declineCancellation'])->whereUuid('order');
    Route::post('orders/{order}/release', [Admin\OrderAdminController::class, 'release'])->whereUuid('order');
    Route::post('orders/{order}/unlock-pin', [Admin\OrderAdminController::class, 'unlockPin'])->whereUuid('order');

    Route::get('users', [Admin\UserAdminController::class, 'index']);
    Route::post('users/{user}/block', [Admin\UserAdminController::class, 'block'])->whereUuid('user');
    Route::post('users/{user}/unblock', [Admin\UserAdminController::class, 'unblock'])->whereUuid('user');

    Route::get('items', [Admin\ItemAdminController::class, 'index']);
    Route::post('items', [Admin\ItemAdminController::class, 'store'])->middleware('throttle:30,1');
    Route::get('items/{item}', [Admin\ItemAdminController::class, 'show'])->whereUuid('item');
    Route::patch('items/{item}', [Admin\ItemAdminController::class, 'update'])->whereUuid('item');
    Route::delete('items/{item}', [Admin\ItemAdminController::class, 'destroy'])->whereUuid('item');

    Route::get('collections', [Admin\CollectionAdminController::class, 'index']);
    Route::post('collections', [Admin\CollectionAdminController::class, 'store']);
    Route::patch('collections/{collection}', [Admin\CollectionAdminController::class, 'update'])->whereNumber('collection');
    Route::delete('collections/{collection}', [Admin\CollectionAdminController::class, 'destroy'])->whereNumber('collection');

    Route::get('categories', [Admin\CategoryAdminController::class, 'index']);
    Route::post('categories', [Admin\CategoryAdminController::class, 'store']);
    Route::patch('categories/{category}', [Admin\CategoryAdminController::class, 'update'])->whereNumber('category');

    Route::get('withdrawals', [Admin\WithdrawalAdminController::class, 'index']);
    Route::post('withdrawals/{withdrawal}/pay', [Admin\WithdrawalAdminController::class, 'pay'])->whereUuid('withdrawal');
    Route::post('withdrawals/{withdrawal}/reject', [Admin\WithdrawalAdminController::class, 'reject'])->whereUuid('withdrawal');

    Route::get('reports', [Admin\ReportAdminController::class, 'index']);
    Route::post('reports/{report}/handle', [Admin\ReportAdminController::class, 'handle'])->whereUuid('report');

    Route::get('verifications', [Admin\VerificationAdminController::class, 'index']);
    Route::get('verifications/{user}/document', [Admin\VerificationAdminController::class, 'document'])->whereUuid('user');
    Route::post('verifications/{user}/approve', [Admin\VerificationAdminController::class, 'approve'])->whereUuid('user');
    Route::post('verifications/{user}/reject', [Admin\VerificationAdminController::class, 'reject'])->whereUuid('user');

    Route::get('audit', [Admin\AuditController::class, 'index']);
});
