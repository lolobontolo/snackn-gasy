@extends('layouts.menu')

@section('content')

<!-- RECHERCHE -->
<div class="mt-6 mb-10">
    <input
        type="text"
        id="searchInput"
        placeholder="Rechercher un produit..."
        class="w-full md:w-1/2 px-4 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500"
    >
</div>

<!-- FILTRES -->
<div class="mb-8 flex flex-wrap gap-3">
    <a href="{{ route('menu') }}"
       class="px-4 py-2 rounded-full text-sm font-semibold transition
       {{ !$currentCategory ? 'bg-orange-600 text-white' : 'bg-white text-gray-700 border' }}">
        Tout
    </a>

    @foreach($categories as $category)
        <a href="{{ route('menu.filter', $category->id) }}"
           class="px-4 py-2 rounded-full text-sm font-semibold transition
           {{ $currentCategory == $category->id ? 'bg-orange-600 text-white' : 'bg-white text-gray-700 border' }}">
            {{ $category->name }} ({{ $category->products_count }})
        </a>
    @endforeach
</div>

<!-- PRODUITS -->
<div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-6">

@forelse($products as $product)
    <div class="bg-white rounded-xl shadow overflow-hidden product-card"
         data-name="{{ strtolower($product->name) }}">

        <!-- IMAGE -->
        @if($product->image)
            <img src="{{ asset('storage/'.$product->image) }}"
                 alt="{{ $product->name }}"
                 class="h-48 w-full object-cover">
        @else
            <div class="h-48 bg-gray-200 flex items-center justify-center">
                <span class="text-gray-500">Pas d’image</span>
            </div>
        @endif

        <!-- TEXTE -->
        <div class="p-4">
            <h3 class="font-bold text-lg text-gray-800">
                {{ $product->name }}
            </h3>

            <p class="text-sm text-gray-500 mt-1">
                {{ $product->category->name ?? '' }}
            </p>

            <p class="text-orange-600 font-bold text-lg mt-2">
                {{ number_format($product->price, 0, ',', ' ') }} Ar
            </p>

            <button type="button"
                    data-cart-add="{{ $product->id }}"
                    class="mt-4 w-full bg-orange-600 hover:bg-orange-700 text-white py-2 rounded-lg transition">
                Ajouter au panier
            </button>
        </div>
    </div>
@empty
    <p class="text-gray-500">Aucun produit trouvé.</p>
@endforelse

</div>

<!-- SCRIPT RECHERCHE -->
<script>
document.getElementById('searchInput').addEventListener('keyup', function () {
    const search = this.value.toLowerCase();
    const products = document.querySelectorAll('.product-card');

    products.forEach(product => {
        const name = product.getAttribute('data-name');
        product.style.display = name.includes(search) ? 'block' : 'none';
    });
});
</script>

@endsection
