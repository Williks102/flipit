<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['name' => 'Flipit API', 'status' => 'ok']));

// Page affichée à l'acheteur quand Paystack le renvoie après le paiement. Le paiement est confirmé
// par le webhook, pas par cette page : elle explique seulement comment revenir dans l'application.
Route::get('/payment/return', fn () => response()->view('payment-return'));
