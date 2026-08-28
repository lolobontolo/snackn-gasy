@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto px-4 py-6">

    <!-- STATS -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

        <!-- Catégories -->
        <div class="bg-white rounded-xl shadow p-6 border-l-4 border-orange-500">
            <p class="text-sm text-gray-500">Total catégories</p>
            <p class="text-3xl font-bold text-gray-800 mt-2">
                {{ $totalCategories }}
            </p>
        </div>

        <!-- Produits -->
        <div class="bg-white rounded-xl shadow p-6 border-l-4 border-green-500">
            <p class="text-sm text-gray-500">Total produits</p>
            <p class="text-3xl font-bold text-gray-800 mt-2">
                {{ $totalProducts }}
            </p>
        </div>

        <!-- Commandes du jour -->
        <a href="{{ route('admin.orders.index') }}"
           class="block bg-white rounded-xl shadow p-6 border-l-4 border-blue-500 transition hover:shadow-lg">
            <p class="text-sm text-gray-500">Commandes aujourd’hui</p>
            <p class="text-3xl font-bold text-gray-800 mt-2">
                {{ $todayOrders }}
            </p>
        </a>

    </div><br>



    <div class="flex justify-between items-center mb-4">
        <h1 class="text-2xl font-bold">Gestion des Catégorie</h1>

        <a href="{{ route('admin.categories.index') }}"
        class="bg-orange-600 text-white px-4 py-2 rounded hover:bg-orange-700">
            Nouvelle Catégorie
        </a>
    </div>

<!-- Cartes Catégories -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
    @foreach($categories as $category)
        <div class="bg-white rounded-xl shadow p-6">

            <!-- Ligne 1 : Nom + Produits -->
            <div class="flex items-center gap-3">
                <p class="text-xl font-bold text-gray-800">
                    {{ $category->name }}
                </p>
                <span class="text-sm text-gray-600">
                    {{ $category->products_count }} produits
                </span>
            </div>

            <!-- Ligne 2 : Actions -->
            <div class="flex items-center gap-6 mt-4">
                <a href="{{ route('admin.categories.edit', $category) }}"
                   class="text-blue-600 hover:underline">
                    Modifier
                </a>

                <form action="{{ route('admin.categories.destroy', $category) }}"
                      method="POST"
                      onsubmit="return confirm('Supprimer cette catégorie ?')">
                    @csrf
                    @method('DELETE')
                    <button class="text-red-600 hover:underline">
                        Supprimer
                    </button>
                </form>
            </div>

        </div>
    @endforeach
</div>









    <div class="flex justify-between items-center mb-4">
        <h1 class="text-2xl font-bold">Gestion des Produits</h1>

        <a href="{{ route('admin.products.index') }}"
        class="bg-orange-600 text-white px-4 py-2 rounded hover:bg-orange-700">
            Nouveau Produit
        </a>
    </div>

    <div class="bg-white rounded shadow overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-white-800 text-gray">
            <tr>
                <th class="px-4 py-2 text-left">Nom</th>
                <th class="px-4 py-2 text-left">Catégorie</th>
                <th class="px-4 py-2">Prix</th>
                <th class="px-4 py-2">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach($products as $product)
                <tr class="border-b">
                    <td class="px-4 py-2">{{ $product->name }}</td>
                    <td class="px-4 py-2">{{ $product->category->name }}</td>
                    <td class="px-4 py-2 text-center">
                        {{ number_format($product->price, 0, ',', ' ') }} Ar
                    </td>

                    <td class="px-4 py-2 text-center space-x-2">
                        <a href="{{ route('admin.products.edit', $product) }}"
                           class="text-blue-600 hover:underline">
                            Modifier
                        </a>

                        <form method="POST"
                              action="{{ route('admin.products.destroy', $product) }}"
                              class="inline"
                              onsubmit="return confirm('Supprimer ce produit ?')">
                            @csrf
                            @method('DELETE')
                            <button class="text-red-600 hover:underline">
                                Supprimer
                            </button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

</div>
@endsection
