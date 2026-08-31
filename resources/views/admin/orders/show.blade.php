@extends('layouts.admin')

@section('content')

<div class="mb-6 flex items-center justify-between">
    <h2 class="text-2xl font-bold">Commande {{ $order->reference }}</h2>
    <a href="{{ route('admin.orders.index') }}" class="text-blue-600 hover:underline">Retour à la liste</a>
</div>

<div class="grid gap-6 md:grid-cols-2">

    <div class="rounded bg-white p-5 shadow">
        <h3 class="mb-3 font-bold">Client</h3>
        <p>{{ $order->customer_name }}</p>
        <p>{{ $order->customer_phone }}</p>
        <p class="mt-2 text-sm text-gray-600">
            {{ $order->mode === 'livraison' ? 'Livraison' : 'Retrait sur place' }}
        </p>
        @if($order->address)
            <p class="text-sm text-gray-600">{{ $order->address }}</p>
        @endif
    </div>

    <div class="rounded bg-white p-5 shadow">
        <h3 class="mb-3 font-bold">Paiement</h3>
        <p>{{ config('snack.paiements.'.$order->payment_method.'.libelle', $order->payment_method) }}</p>

        @if($order->payment_reference)
            <p class="mt-1 text-sm">Référence à vérifier : <strong>{{ $order->payment_reference }}</strong></p>
        @endif

        @if($order->isPaid())
            <p class="mt-3 text-green-700">Payée le {{ $order->paid_at->format('d/m/Y à H:i') }}</p>

            @if($order->paiementDeDemonstration())
                <p class="mt-2 rounded border-2 border-dashed border-amber-500 bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-900">
                    DÉMONSTRATION — aucun argent n’a été débité. Ne remettez pas la commande
                    sans encaisser.
                </p>
            @endif
        @elseif(in_array($order->payment_method, config('snack.modes_en_ligne'), true))
            <p class="mt-3 text-gray-600">
                Paiement en ligne non abouti. Le client peut réessayer depuis son lien de suivi.
            </p>
        @else
            <form method="POST" action="{{ route('admin.orders.paiement', $order->id) }}" class="mt-3">
                @csrf
                @method('PATCH')
                <button class="rounded bg-green-600 px-4 py-2 text-white hover:bg-green-700">
                    Confirmer le paiement
                </button>
            </form>
        @endif
    </div>
</div>

<div class="mt-6 rounded bg-white p-5 shadow">
    <h3 class="mb-3 font-bold">Lignes</h3>
    @foreach($order->items as $ligne)
        <div class="flex justify-between border-b py-2">
            <span>{{ $ligne->quantity }} × {{ $ligne->product_name }}</span>
            <span class="font-semibold">{{ number_format($ligne->subtotal, 0, ',', ' ') }} Ar</span>
        </div>
    @endforeach
    <div class="mt-3 flex justify-between text-lg font-bold">
        <span>Total</span>
        <span>{{ number_format($order->total, 0, ',', ' ') }} Ar</span>
    </div>
</div>

<div class="mt-6 rounded bg-white p-5 shadow">
    <h3 class="mb-3 font-bold">Statut</h3>

    @if(in_array($order->status, App\Models\Order::STATUTS_TERMINAUX, true))
        <p class="text-gray-600">Cette commande est close, son statut n'évolue plus.</p>
    @else
        <div class="flex flex-wrap gap-2">
            @foreach([...App\Models\Order::STATUTS, 'annulee'] as $statut)
                @if($order->peutPasserA($statut))
                    <form method="POST" action="{{ route('admin.orders.statut', $order->id) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $statut }}">
                        <button class="rounded bg-blue-600 px-4 py-2 text-white hover:bg-blue-700">
                            @switch($statut)
                                @case('en_preparation') Passer en préparation @break
                                @case('prete') Marquer prête @break
                                @case('terminee') Marquer terminée @break
                                @case('annulee') Annuler @break
                            @endswitch
                        </button>
                    </form>
                @endif
            @endforeach
        </div>
    @endif
</div>

@endsection
