@extends('layouts.admin')

@section('content')

<div class="mb-6 flex items-center justify-between">
    <h2 class="text-2xl font-bold">Commandes</h2>
</div>

<table class="w-full rounded bg-white shadow">
    <thead class="bg-gray-200">
        <tr>
            <th class="px-4 py-2 text-left">Référence</th>
            <th class="px-4 py-2 text-left">Client</th>
            <th class="px-4 py-2 text-center">Articles</th>
            <th class="px-4 py-2 text-right">Total</th>
            <th class="px-4 py-2 text-center">Statut</th>
            <th class="px-4 py-2 text-center">Paiement</th>
            <th class="px-4 py-2 text-center">Actions</th>
        </tr>
    </thead>
    <tbody>
        @forelse($orders as $order)
            <tr class="border-t">
                <td class="px-4 py-2 font-semibold">{{ $order->reference }}</td>
                <td class="px-4 py-2">{{ $order->customer_name }}</td>
                <td class="px-4 py-2 text-center">{{ $order->items_count }}</td>
                <td class="px-4 py-2 text-right">{{ number_format($order->total, 0, ',', ' ') }} Ar</td>
                <td class="px-4 py-2 text-center">
                    @switch($order->status)
                        @case('recue') Reçue @break
                        @case('en_preparation') En préparation @break
                        @case('prete') Prête @break
                        @case('terminee') Terminée @break
                        @case('annulee') Annulée @break
                    @endswitch
                </td>
                <td class="px-4 py-2 text-center">
                    @if($order->isPaid())
                        <span class="text-green-700">Payée</span>
                    @else
                        <span class="font-semibold text-red-600">Non payée</span>
                    @endif
                </td>
                <td class="px-4 py-2 text-center">
                    <a href="{{ route('admin.orders.show', $order->id) }}"
                       class="text-blue-600 hover:underline">Voir</a>
                </td>
            </tr>
        @empty
            <tr class="border-t">
                <td colspan="7" class="px-4 py-6 text-center text-gray-500">Aucune commande.</td>
            </tr>
        @endforelse
    </tbody>
</table>

@endsection
