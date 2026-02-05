@extends('layouts.admin')

@section('content')
<h1 class="text-2xl font-bold mb-4">Ajouter un produit</h1>

<form method="POST"
      action="{{ route('admin.products.store') }}"
      enctype="multipart/form-data"
      class="bg-white p-6 rounded shadow max-w-xl">

    @csrf

    <div class="mb-4">
        <label class="block font-semibold mb-1">Nom</label>
        <input type="text" name="name"
               value="{{ old('name') }}"
               class="w-full border rounded px-3 py-2">
        @error('name')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div class="mb-4">
        <label class="block font-semibold mb-1">Catégorie</label>
        <select name="category_id" class="w-full border rounded px-3 py-2">
            @foreach($categories as $category)
                <option value="{{ $category->id }}">
                    {{ $category->name }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="mb-4">
        <label class="block font-semibold mb-1">Prix (Ar)</label>
        <input type="number" name="price"
               class="w-full border rounded px-3 py-2">
        @error('price')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div class="mb-4">
        <label class="block font-semibold mb-1">Description</label>
        <textarea name="description"
                  class="w-full border rounded px-3 py-2">
        @error('description')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
        @enderror</textarea>
    </div>

    <div class="mb-4">
        <label class="block font-semibold mb-1">Image</label>
        <input type="file" name="image"
               class="w-full border rounded px-3 py-2">
        @error('image')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
        @enderror
    </div>

    <button class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
        Enregistrer
    </button>
</form>
@endsection
