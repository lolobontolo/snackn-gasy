<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Cart;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private readonly Cart $cart) {}

    public function store(Product $product): View
    {
        $this->cart->add($product->id);

        return view('cart._drawer');
    }

    public function update(Request $request, Product $product): View
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:0|max:99',
        ]);

        $this->cart->update($product->id, $validated['quantity']);

        return view('cart._drawer');
    }

    public function destroy(Product $product): View
    {
        $this->cart->remove($product->id);

        return view('cart._drawer');
    }

    public function clear(): View
    {
        $this->cart->clear();

        return view('cart._drawer');
    }
}
