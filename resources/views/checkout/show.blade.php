@extends('layouts.menu')

@section('content')

<div class="mx-auto max-w-2xl">

    <div class="mb-6 rounded-xl bg-green-100 px-5 py-4 text-green-800">
        <p class="font-bold">Commande enregistrée</p>
        <p class="text-sm">Conservez ce lien pour suivre votre commande.</p>
    </div>

    <div class="rounded-xl bg-white p-6 shadow">

        <div class="mb-5 flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Référence</p>
                <p class="text-xl font-extrabold text-gray-800">{{ $order->reference }}</p>
            </div>
            <div class="text-right">
                <span class="inline-block rounded-full bg-orange-100 px-3 py-1 text-sm font-semibold text-orange-800">
                    @switch($order->status)
                        @case('recue') Reçue @break
                        @case('en_preparation') En préparation @break
                        @case('prete') Prête @break
                        @case('terminee') Terminée @break
                        @case('annulee') Annulée @break
                    @endswitch
                </span>
                @unless($order->isPaid())
                    <p class="mt-1 text-sm font-semibold text-red-600">Non payée</p>
                @endunless
                @if($order->paiementDeDemonstration())
                    <p class="mt-1 text-sm font-semibold text-amber-700">
                        Paiement de démonstration — aucun argent n’a été débité
                    </p>
                @endif
            </div>
        </div>

        <div class="mb-5 border-t pt-4 text-sm text-gray-700">
            <p><span class="text-gray-500">Nom :</span> {{ $order->customer_name }}</p>
            <p><span class="text-gray-500">Téléphone :</span> {{ $order->customer_phone }}</p>
            <p>
                <span class="text-gray-500">Mode :</span>
                {{ $order->mode === 'livraison' ? 'Livraison' : 'Retrait sur place' }}
            </p>
            @if($order->address)
                <p><span class="text-gray-500">Adresse :</span> {{ $order->address }}</p>
            @endif
            <p>
                <span class="text-gray-500">Paiement :</span>
                {{ config('snack.paiements.'.$order->payment_method.'.libelle', $order->payment_method) }}
                @if($order->payment_reference)
                    — référence {{ $order->payment_reference }}
                @endif
            </p>
        </div>

        <div class="border-t pt-4">
            @foreach($order->items as $ligne)
                <div class="mb-2 flex justify-between text-sm">
                    <span class="text-gray-700">{{ $ligne->quantity }} × {{ $ligne->product_name }}</span>
                    <span class="whitespace-nowrap font-semibold">{{ number_format($ligne->subtotal, 0, ',', ' ') }} Ar</span>
                </div>
            @endforeach

            <div class="mt-4 flex justify-between border-t pt-4">
                <span class="font-semibold text-gray-700">Total</span>
                <span class="text-xl font-extrabold text-orange-600">{{ number_format($order->total, 0, ',', ' ') }} Ar</span>
            </div>
        </div>
    </div>

    @if(! $order->isPaid() && in_array($order->payment_method, config('snack.modes_en_ligne'), true))
        <form method="POST" action="{{ route('paiement.initier', $order) }}" class="mt-6">
            @csrf
            <button class="w-full rounded-lg bg-orange-600 py-3 font-semibold text-white transition hover:bg-orange-700">
                Payer maintenant
            </button>
        </form>
    @endif

    <a href="{{ route('menu') }}" class="mt-6 inline-block text-orange-600 hover:underline">
        Retour au menu
    </a>
</div>

@endsection
