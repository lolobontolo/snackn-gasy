@extends('layouts.admin')

@section('content')
<h2 class="text-2xl font-bold mb-6">Ajouter une catégorie</h2>

<form method="POST" action="{{ route('admin.categories.store') }}"
      class="bg-white p-6 rounded shadow max-w-md">
    @csrf

    <label class="block mb-2 font-semibold">Nom</label>
    <input type="text" name="name"
           value="{{ old('name') }}"
           class="w-full border rounded px-3 py-2">

    @error('name')
        <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
    @enderror

    <button class="mt-4 bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
        Enregistrer
    </button>
</form>
@endsection
