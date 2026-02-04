@extends('layouts.admin')

@section('content')
<h2 class="text-2xl font-bold mb-6">Modifier la catégorie</h2>

<form method="POST"
      action="{{ route('admin.categories.update', $category) }}"
      class="bg-white p-6 rounded shadow max-w-md">
    @csrf
    @method('PUT')

    <label class="block mb-2 font-semibold">Nom</label>
    <input type="text" name="name"
           value="{{ old('name', $category->name) }}"
           class="w-full border rounded px-3 py-2">

    @error('name')
        <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
    @enderror

    <button class="mt-4 bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Mettre à jour
    </button>
</form>
@endsection
