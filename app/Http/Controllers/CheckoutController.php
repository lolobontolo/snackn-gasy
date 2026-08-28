<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Cart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

    public function store(Request $request): RedirectResponse
    {
        if ($this->cart->isEmpty()) {
            return redirect()->route('menu')
                ->with('error', 'Votre panier est vide.');
        }

        $valide = $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:20',
            'mode' => 'required|in:livraison,emporter',
            'address' => 'required_if:mode,livraison|nullable|string|max:500',
            // Restreint aux modes reellement configures : masquer un bouton ne
            // suffit pas, un POST direct citerait sinon un numero vide.
            'payment_method' => ['required', Rule::in(array_keys(config('snack.paiements')))],
            'payment_reference' => 'required_unless:payment_method,especes|nullable|string|max:50',
        ], [
            'customer_name.required' => 'Le nom est obligatoire.',
            'customer_phone.required' => 'Le numéro de téléphone est obligatoire.',
            'mode.required' => 'Choisissez la livraison ou le retrait sur place.',
            'mode.in' => 'Mode de récupération invalide.',
            'address.required_if' => 'L’adresse est obligatoire pour une livraison.',
            'payment_method.required' => 'Choisissez un mode de paiement.',
            'payment_method.in' => 'Ce mode de paiement n’est pas disponible.',
            'payment_reference.required_unless' => 'Saisissez la référence de la transaction.',
        ], [
            'customer_name' => 'nom',
            'customer_phone' => 'téléphone',
            'address' => 'adresse',
            'payment_method' => 'mode de paiement',
            'payment_reference' => 'référence',
        ]);

        $items = $this->cart->items();
        $total = $this->cart->total();

        $order = DB::transaction(function () use ($valide, $items, $total) {
            $order = Order::create([
                ...$valide,
                'address' => $valide['mode'] === 'livraison' ? $valide['address'] : null,
                'payment_reference' => $valide['payment_method'] === 'especes' ? null : $valide['payment_reference'],
                'public_token' => Str::random(32),
                'status' => 'recue',
                'total' => $total,
            ]);

            foreach ($items as $item) {
                $order->items()->create([
                    'product_id' => $item->id,
                    'product_name' => $item->name,
                    'unit_price' => $item->price,
                    'quantity' => $item->quantity,
                    'subtotal' => $item->subtotal,
                ]);
            }

            // Derivee de l'id, donc calculable seulement apres l'insertion.
            // Deux commandes simultanees ne peuvent pas collisionner.
            $order->update([
                'reference' => 'SG-'.now()->year.'-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT),
            ]);

            return $order;
        });

        $this->cart->clear();

        return redirect()->route('commande.show', $order);
    }

    public function show(Order $order): View
    {
        return view('checkout.show', [
            'order' => $order->load('items'),
        ]);
    }
}
