@extends('layouts.menu')

@section('content')

<div class="mx-auto max-w-lg">

    @if($estDemo)
        <div class="mb-6 rounded-xl border-2 border-dashed border-amber-500 bg-amber-50 px-5 py-4 text-amber-900">
            <p class="font-extrabold">DÉMONSTRATION</p>
            <p class="text-sm">
                Aucun argent n’est débité. Cet écran simule le paiement en attendant
                l’ouverture des comptes marchands.
            </p>
        </div>
    @endif

    <div class="rounded-xl bg-white p-6 text-center shadow">
        <p class="text-sm text-gray-500">Paiement</p>
        <p class="text-xl font-extrabold text-gray-800">
            {{ config('snack.paiements.'.$paiement->payment_method.'.libelle', $paiement->payment_method) }}
        </p>

        <p class="my-6 text-3xl font-extrabold text-orange-600">
            {{ number_format($paiement->amount, 0, ',', ' ') }} Ar
        </p>

        <div class="mb-2 flex justify-center">
            <span class="h-8 w-8 animate-spin rounded-full border-4 border-orange-200 border-t-orange-600"></span>
        </div>

        <div class="text-gray-700">
            @include('paiement._statut')
        </div>

        <p class="mt-4 text-sm text-gray-500">
            Commande {{ $order->reference }}
        </p>
    </div>

    @if($estDemo)
        <div class="mt-6 rounded-xl border border-gray-300 bg-white p-5">
            <p class="mb-3 text-sm font-semibold text-gray-700">
                Panneau de démonstration — choisissez l’issue
            </p>
            <div class="flex flex-wrap gap-3">
                @foreach(['reussi' => 'Valider le paiement', 'echoue' => 'Refuser', 'expire' => 'Faire expirer'] as $issue => $libelle)
                    <form method="POST" action="{{ route('paiement.demo', $paiement) }}">
                        @csrf
                        <input type="hidden" name="issue" value="{{ $issue }}">
                        <button class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 transition hover:bg-gray-100">
                            {{ $libelle }}
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    @endif
</div>

<script>
(function () {
    const url = @json(route('paiement.statut', $paiement));

    // Le serveur renvoie un fragment deja rendu : on remplace, on ne
    // reconstruit pas. Meme motif que le panneau du panier.
    const intervalle = setInterval(async function () {
        const reponse = await fetch(url, { headers: { 'Accept': 'text/html' } });

        if (!reponse.ok) {
            return;
        }

        const zone = document.getElementById('paiement-statut');
        zone.outerHTML = await reponse.text();

        const frais = document.getElementById('paiement-statut');
        if (frais.dataset.statut !== 'en_attente') {
            clearInterval(intervalle);
            window.location.href = frais.dataset.suivi;
        }
    }, 2000);
})();
</script>

@endsection
