@extends('layouts.menu')

@section('content')

<h2 class="mb-6 text-2xl font-extrabold text-gray-800">Finaliser ma commande</h2>

@if($errors->any())
    <div class="mb-6 rounded-lg bg-red-100 px-4 py-3 text-red-800">
        <ul class="list-inside list-disc">
            @foreach($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="grid gap-8 md:grid-cols-3">

    <form method="POST" action="{{ route('commande.store') }}" class="space-y-5 md:col-span-2">
        @csrf

        <div>
            <label for="customer_name" class="mb-1 block font-semibold text-gray-700">Nom</label>
            <input type="text" id="customer_name" name="customer_name" required maxlength="255"
                   value="{{ old('customer_name') }}"
                   class="w-full rounded-lg border px-4 py-2 focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>

        <div>
            <label for="customer_phone" class="mb-1 block font-semibold text-gray-700">Téléphone</label>
            <input type="tel" id="customer_phone" name="customer_phone" required maxlength="20"
                   value="{{ old('customer_phone') }}"
                   class="w-full rounded-lg border px-4 py-2 focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>

        <fieldset>
            <legend class="mb-2 font-semibold text-gray-700">Comment récupérer la commande ?</legend>
            <label class="mr-6 inline-flex items-center gap-2">
                <input type="radio" name="mode" value="emporter" data-mode
                       @checked(old('mode', 'emporter') === 'emporter')>
                <span>Retrait sur place</span>
            </label>
            <label class="inline-flex items-center gap-2">
                <input type="radio" name="mode" value="livraison" data-mode
                       @checked(old('mode') === 'livraison')>
                <span>Livraison</span>
            </label>
        </fieldset>

        <div id="bloc-adresse" class="{{ old('mode') === 'livraison' ? '' : 'hidden' }}">
            <label for="address" class="mb-1 block font-semibold text-gray-700">Adresse de livraison</label>
            <textarea id="address" name="address" rows="3" maxlength="500"
                      class="w-full rounded-lg border px-4 py-2 focus:outline-none focus:ring-2 focus:ring-orange-500">{{ old('address') }}</textarea>
        </div>

        <fieldset>
            <legend class="mb-2 font-semibold text-gray-700">Mode de paiement</legend>
            @foreach($paiements as $cle => $paiement)
                <label class="mb-2 flex items-center gap-2">
                    <input type="radio" name="payment_method" value="{{ $cle }}"
                           data-paiement data-numero="{{ $paiement['numero'] }}"
                           @checked(old('payment_method') === $cle)>
                    <span>{{ $paiement['libelle'] }}</span>
                    @if($paiement['numero'])
                        <span class="text-sm text-gray-500">— {{ $paiement['numero'] }}</span>
                    @endif
                </label>
            @endforeach
        </fieldset>

        <div id="bloc-reference"
             class="{{ old('payment_method') && old('payment_method') !== 'especes' ? '' : 'hidden' }} rounded-lg bg-orange-50 px-4 py-3">
            <p class="mb-2 text-sm text-gray-700">
                Envoyez <strong>{{ number_format($total, 0, ',', ' ') }} Ar</strong> au
                <strong id="numero-paiement">{{ data_get($paiements, old('payment_method').'.numero') }}</strong>, puis saisissez la référence reçue par SMS.
            </p>
            <label for="payment_reference" class="mb-1 block font-semibold text-gray-700">Référence de la transaction</label>
            <input type="text" id="payment_reference" name="payment_reference" maxlength="50"
                   value="{{ old('payment_reference') }}"
                   class="w-full rounded-lg border px-4 py-2 focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>

        <button type="submit"
                class="w-full rounded-lg bg-orange-600 py-3 font-semibold text-white transition hover:bg-orange-700">
            Valider ma commande
        </button>
    </form>

    <aside class="h-fit rounded-xl bg-white p-5 shadow">
        <h3 class="mb-4 font-bold text-gray-800">Récapitulatif</h3>

        @foreach($items as $item)
            <div class="mb-3 flex justify-between text-sm">
                <span class="text-gray-700">{{ $item->quantity }} × {{ $item->name }}</span>
                <span class="whitespace-nowrap font-semibold">{{ number_format($item->subtotal, 0, ',', ' ') }} Ar</span>
            </div>
        @endforeach

        <div class="mt-4 flex justify-between border-t pt-4">
            <span class="font-semibold text-gray-700">Total</span>
            <span class="text-xl font-extrabold text-orange-600">{{ number_format($total, 0, ',', ' ') }} Ar</span>
        </div>
    </aside>
</div>

<script>
(function () {
    const blocAdresse = document.getElementById('bloc-adresse');
    const blocReference = document.getElementById('bloc-reference');
    const numero = document.getElementById('numero-paiement');

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-mode]')) {
            blocAdresse.classList.toggle('hidden', event.target.value !== 'livraison');
            return;
        }

        if (event.target.matches('[data-paiement]')) {
            const valeur = event.target.dataset.numero;
            blocReference.classList.toggle('hidden', !valeur);
            numero.textContent = valeur || '';
        }
    });
})();
</script>

@endsection
