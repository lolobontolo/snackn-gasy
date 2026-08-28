<div id="cart-drawer-content" data-cart-count="{{ $cartCount }}" class="flex h-full flex-col">

    <div class="flex items-center justify-between border-b px-5 py-4">
        <h2 class="text-lg font-extrabold text-gray-800">Mon panier</h2>
        <button type="button" data-cart-close aria-label="Fermer le panier"
                class="text-3xl leading-none text-gray-400 hover:text-gray-700">&times;</button>
    </div>

    @if($cartItems->isEmpty())
        <div class="flex flex-1 items-center justify-center px-5 text-center text-gray-500">
            Votre panier est vide.
        </div>
    @else
        <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
            @foreach($cartItems as $item)
                <div class="flex gap-3">
                    @if($item->image)
                        <img src="{{ asset('storage/'.$item->image) }}" alt="{{ $item->name }}"
                             class="h-16 w-16 rounded-lg object-cover">
                    @else
                        <div class="flex h-16 w-16 items-center justify-center rounded-lg bg-gray-200 text-center text-xs text-gray-500">
                            Pas d’image
                        </div>
                    @endif

                    <div class="flex-1">
                        <p class="font-semibold text-gray-800">{{ $item->name }}</p>
                        <p class="text-sm text-gray-500">
                            {{ number_format($item->price, 0, ',', ' ') }} Ar
                        </p>

                        <div class="mt-2 flex items-center gap-2">
                            <button type="button"
                                    data-cart-quantity="{{ $item->id }}"
                                    data-quantity="{{ $item->quantity - 1 }}"
                                    aria-label="Diminuer la quantité"
                                    class="h-7 w-7 rounded border text-gray-600 hover:bg-gray-100">&minus;</button>

                            <span class="w-6 text-center text-sm font-semibold">{{ $item->quantity }}</span>

                            <button type="button"
                                    data-cart-quantity="{{ $item->id }}"
                                    data-quantity="{{ $item->quantity + 1 }}"
                                    aria-label="Augmenter la quantité"
                                    class="h-7 w-7 rounded border text-gray-600 hover:bg-gray-100">+</button>

                            <button type="button" data-cart-remove="{{ $item->id }}"
                                    class="ml-auto text-sm text-red-600 hover:underline">Retirer</button>
                        </div>
                    </div>

                    <p class="whitespace-nowrap font-bold text-orange-600">
                        {{ number_format($item->subtotal, 0, ',', ' ') }} Ar
                    </p>
                </div>
            @endforeach
        </div>

        <div class="border-t px-5 py-4">
            <div class="mb-4 flex items-center justify-between">
                <span class="font-semibold text-gray-700">Total</span>
                <span class="text-xl font-extrabold text-orange-600">
                    {{ number_format($cartTotal, 0, ',', ' ') }} Ar
                </span>
            </div>

            <a href="{{ route('commande.create') }}"
               class="mb-3 block rounded-lg bg-orange-600 py-3 text-center font-semibold text-white transition hover:bg-orange-700">
                Commander
            </a>

            <div class="flex gap-3">
                <button type="button" data-cart-clear
                        class="flex-1 rounded-lg border border-gray-300 py-2 text-sm text-gray-700 transition hover:bg-gray-100">
                    Vider
                </button>
                <button type="button" data-cart-close
                        class="flex-1 rounded-lg border border-gray-300 py-2 text-sm text-gray-700 transition hover:bg-gray-100">
                    Continuer mes achats
                </button>
            </div>
        </div>
    @endif
</div>
