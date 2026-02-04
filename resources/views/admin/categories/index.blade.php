@extends('layouts.admin')

@section('content')
<div class="flex justify-between items-center mb-6">
    <h2 class="text-2xl font-bold">Catégories</h2>
    <a href="{{ route('admin.categories.create') }}"
       class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        + Ajouter
    </a>
    <a href="{{ route('admin.products.index') }}"
       class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Produits
    </a>
    <a href="{{ route('admin.categories.index') }}"
       class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Catégories
    </a>
</div>

<table class="w-full bg-white rounded shadow">
    <thead class="bg-gray-200">
        <tr>
            <th class="text-left px-4 py-2">Nom</th>
            <th class="text-center px-4 py-2">Actions</th>
        </tr>
    </thead>
    <tbody>
        @foreach($categories as $category)
            <tr class="border-t">
                <td class="px-4 py-2">{{ $category->name }}</td>
                <td class="text-center space-x-2">
                    <a href="{{ route('admin.categories.edit', $category) }}"
                       class="text-blue-600 hover:underline">Modifier</a>

                    <form action="{{ route('admin.categories.destroy', $category) }}"
                          method="POST" class="inline"
                          onsubmit="return confirm('Supprimer cette catégorie ?')">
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
@endsection
