<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', function () {
    return redirect('/');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::resource('categories', CategoryController::class);
    Route::resource('products', ProductController::class);
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order:id}', [OrderController::class, 'show'])->name('orders.show');
    Route::patch('orders/{order:id}/paiement', [OrderController::class, 'paiement'])->name('orders.paiement');
    Route::patch('orders/{order:id}/statut', [OrderController::class, 'statut'])->name('orders.statut');
});

Route::get('/', [MenuController::class, 'index'])->name('home');
Route::get('/menu', [MenuController::class, 'index'])->name('menu');
Route::get('/menu/category/{id}', [MenuController::class, 'filter'])->name('menu.filter');

Route::prefix('panier')->name('panier.')->whereNumber('product')->group(function () {
    Route::post('ajouter/{product}', [CartController::class, 'store'])->name('store');
    Route::patch('{product}', [CartController::class, 'update'])->name('update');
    Route::delete('{product}', [CartController::class, 'destroy'])->name('destroy');
    Route::delete('/', [CartController::class, 'clear'])->name('clear');
});

Route::get('commande', [CheckoutController::class, 'create'])->name('commande.create');
Route::post('commande', [CheckoutController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('commande.store');
Route::get('commande/{order}', [CheckoutController::class, 'show'])->name('commande.show');

// Deux verbes : le GET est la redirection que le navigateur suit apres la
// validation de commande, le POST est le bouton « Payer maintenant » de la
// page de suivi. La methode est idempotente — elle reprend une tentative en
// cours plutot que d'en creer une seconde.
Route::match(['get', 'post'], 'paiement/{order}/initier', [PaymentController::class, 'initier'])
    ->middleware('throttle:20,1')
    ->name('paiement.initier');
Route::get('paiement/{paiement}/attente', [PaymentController::class, 'attente'])->name('paiement.attente');
Route::get('paiement/{paiement}/statut', [PaymentController::class, 'statut'])->name('paiement.statut');

// Le panneau de demonstration n'existe pas hors du pilote demo : c'est une
// route qui marque des commandes payees sans qu'aucun argent ne circule.
if (config('snack.paiement_driver') === 'demo') {
    Route::post('paiement/{paiement}/demo', [PaymentController::class, 'demo'])
        ->middleware('throttle:20,1')
        ->name('paiement.demo');
}
