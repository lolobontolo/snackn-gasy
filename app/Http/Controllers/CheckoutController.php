<?php

namespace App\Http\Controllers;

use App\Services\Cart;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(private readonly Cart $cart) {}

    public function create(): View|RedirectResponse
    {
        if ($this->cart->isEmpty()) {
            return redirect()->route('menu')
                ->with('error', 'Votre panier est vide.');
        }

        return view('checkout.create', [
            'items' => $this->cart->items(),
            'total' => $this->cart->total(),
            'paiements' => config('snack.paiements'),
        ]);
    }
}
