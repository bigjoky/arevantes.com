<?php

use App\Http\Controllers\Storefront\BuyerController;
use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CatalogController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\LegalController;
use App\Http\Controllers\Storefront\OrderInvoiceController;
use App\Http\Controllers\Storefront\PaymentController;
use App\Http\Controllers\Storefront\SitemapController;
use App\Http\Controllers\Storefront\WithdrawalController;
use Illuminate\Support\Facades\Route;

/*
| Escaparate público de «Suministros Arevantes». Se registra en el dominio de la
| tienda (STORE_DOMAIN) o, sin dominio, bajo STORE_PATH en la misma instancia.
*/

Route::get('/', [CatalogController::class, 'index'])->name('home');
Route::get('productos/{lunarProduct}', [CatalogController::class, 'show'])->whereNumber('lunarProduct')->name('product');

Route::get('carrito', [CartController::class, 'show'])->name('cart');
Route::post('carrito/lineas', [CartController::class, 'store'])->middleware('throttle:60,1')->name('cart.lines.store');
Route::patch('carrito/lineas/{line}', [CartController::class, 'update'])->whereNumber('line')->name('cart.lines.update');
Route::delete('carrito/lineas/{line}', [CartController::class, 'destroy'])->whereNumber('line')->name('cart.lines.destroy');

Route::get('pedido', [CheckoutController::class, 'show'])->name('checkout');
Route::post('pedido', [CheckoutController::class, 'update'])->middleware('throttle:30,1')->name('checkout.update');
Route::post('pedido/pago', [PaymentController::class, 'start'])->middleware('throttle:20,1')->name('payment.start');
Route::get('pedido/pago/ok', [PaymentController::class, 'ok'])->name('payment.ok');
Route::get('pedido/pago/ko', [PaymentController::class, 'ko'])->name('payment.ko');
Route::get('pedido/pago/stripe', [PaymentController::class, 'stripeReturn'])->name('payment.stripe');
Route::get('pedido/confirmado', [PaymentController::class, 'complete'])->name('payment.complete');
Route::get('pedido/{order}/factura', [OrderInvoiceController::class, 'show'])->whereNumber('order')->middleware(['signed', 'throttle:30,1'])->name('order.invoice');
Route::get('pedido/{order}/rectificativa', [OrderInvoiceController::class, 'creditNote'])->whereNumber('order')->middleware(['signed', 'throttle:30,1'])->name('order.credit-note');

Route::get('entrar', [BuyerController::class, 'login'])->name('login');
Route::post('entrar', [BuyerController::class, 'authenticate'])->middleware('throttle:10,1')->name('login.store');
Route::get('registro', [BuyerController::class, 'register'])->name('register');
Route::post('registro', [BuyerController::class, 'store'])->middleware('throttle:10,1')->name('register.store');
Route::post('salir', [BuyerController::class, 'logout'])->name('logout');
Route::get('cuenta', [BuyerController::class, 'account'])->name('account');
Route::get('cuenta/pedidos/{reference}', [BuyerController::class, 'order'])->where('reference', '[A-Za-z0-9-]+')->name('account.order');

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('condiciones', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('desistimiento', [LegalController::class, 'withdrawal'])->name('legal.withdrawal');
Route::get('desistir', [WithdrawalController::class, 'create'])->name('withdrawal.create');
// Contador propio: los límites sin prefijo comparten el del visitante en toda la web.
Route::post('desistir', [WithdrawalController::class, 'store'])->middleware('throttle:20,10,store-withdrawal')->name('withdrawal.store');
Route::get('desistir/recibido', [WithdrawalController::class, 'received'])->name('withdrawal.received');
Route::get('desistir/justificante', [WithdrawalController::class, 'receipt'])->name('withdrawal.receipt');
