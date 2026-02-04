@extends('layouts.admin')

@section('content')
<h1 class="text-2xl font-bold mb-4">Modifier le produit</h1>

<form method="POST"
      action="{{ route('admin.products.update', $product) }}"
      enctype="multipart/form-data"
      class="bg-white p-6 rounded shadow max-w-xl">

    @csrf
    @method('PUT')

    <div class="mb-4">
        <label class="block font-semibold mb-1">Nom</label>
        <input type="text" name="name"
               value="{{ old('name', $product->name) }}"
               class="w-full border rounded px-3 py-2">
    </div>

    <div class="mb-4">
        <label class="block font-semibold mb-1">Catégorie</label>
        <select name="category_id" class="w-full border rounded px-3 py-2">
            @foreach($categories as $category)
                <option value="{{ $category->id }}"
                    @selected($category->id === $product->category_id)>
                    {{ $category->name }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="mb-4">
        <label class="block font-semibold mb-1">Prix (Ar)</label>
        <input type="number" name="price"
               value="{{ $product->price }}"
               class="w-full border rounded px-3 py-2">
    </div>

    <div class="mb-4">
        <label class="block font-semibold mb-1">Image</label>
        <input type="file" name="image"
               class="w-full border rounded px-3 py-2">
    </div>

    <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Mettre à jour
    </button>
</form>
@endsection
