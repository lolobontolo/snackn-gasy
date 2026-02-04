@extends('layouts.admin')

@section('content')
<div class="flex justify-between items-center mb-4">
    <h1 class="text-2xl font-bold">Produits</h1>

    <a href="{{ route('admin.products.create') }}"
       class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
        + Ajouter produit
    </a>
</div>

<div class="bg-white rounded shadow overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-800 text-white">
            <tr>
                <th class="px-4 py-2">Image</th>
                <th class="px-4 py-2 text-left">Nom</th>
                <th class="px-4 py-2 text-left">Catégorie</th>
                <th class="px-4 py-2">Prix (Ar)</th>
                <th class="px-4 py-2">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach($products as $product)
                <tr class="border-b">
                    <td class="px-4 py-2 text-center">
                        @if($product->image)
                            <img src="{{ asset('storage/'.$product->image) }}"
                                 class="w-16 h-16 object-cover rounded mx-auto">
                        @endif
                    </td>

                    <td class="px-4 py-2">{{ $product->name }}</td>
                    <td class="px-4 py-2">{{ $product->category->name }}</td>
                    <td class="px-4 py-2 text-center">
                        {{ number_format($product->price, 0, ',', ' ') }}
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
