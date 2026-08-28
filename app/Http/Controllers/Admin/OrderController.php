<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(): View
    {
        return view('admin.orders.index', [
            'orders' => Order::withCount('items')->latest()->get(),
        ]);
    }

    public function show(Order $order): View
    {
        return view('admin.orders.show', [
            'order' => $order->load('items'),
        ]);
    }

    public function paiement(Order $order): RedirectResponse
    {
        // Confirmer un paiement deja confirme est sans effet plutot qu'une
        // erreur : l'admin peut cliquer deux fois sans consequence.
        if (! $order->isPaid()) {
            $order->update(['paid_at' => now()]);
        }

        return redirect()->route('admin.orders.show', $order->id)
            ->with('success', 'Paiement confirmé');
    }

    public function statut(Request $request, Order $order): RedirectResponse
    {
        $valide = $request->validate([
            'status' => ['required', Rule::in([...Order::STATUTS, 'annulee'])],
        ], [
            'status.required' => 'Aucun statut fourni.',
            'status.in' => 'Statut inconnu.',
        ]);

        if (! $order->peutPasserA($valide['status'])) {
            return redirect()->route('admin.orders.show', $order->id)
                ->with('error', 'Transition de statut impossible');
        }

        $order->update(['status' => $valide['status']]);

        return redirect()->route('admin.orders.show', $order->id)
            ->with('success', 'Statut mis à jour');
    }
}
