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
        <div class="bg-white rounded-xl shadow p-6 border-l-4 border-blue-500">
            <p class="text-sm text-gray-500">Commandes aujourd’hui</p>
            <p class="text-3xl font-bold text-gray-800 mt-2">
                {{ $todayOrders }}
            </p>
        </div>

        <a href="{{ route('admin.categories.index') }}">Nouvelle Catégorie</a>
        <a href="{{ route('admin.products.index') }}">Nouveau Produit</a>

    </div>

</div>
@endsection
