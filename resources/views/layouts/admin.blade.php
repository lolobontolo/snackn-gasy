<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>SNACK'N GASY - Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-gray-100">

<!-- NAVBAR -->
<nav class="bg-orange-600 mb-8">
    <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">

        <!-- LOGO + TEXTE -->
        <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-4 text-white">

            <!-- LOGO SG -->
            <div class="w-12 h-12 rounded-full bg-white flex items-center justify-center">
                <span class="text-orange-600 font-extrabold text-lg">SG</span>
            </div>

            <!-- TITRE -->
            <div class="leading-tight">
                <p class="font-extrabold text-lg">
                    SNACK'N GASY
                </p>
                <p class="text-xs text-orange-100">
                    Ajouter un nouveau produit
                </p>
            </div>
        </a>

        <!-- ACTIONS -->
        <div class="flex items-center gap-4">
            <a href="{{ route('admin.orders.index') }}" class="text-white hover:underline">
                Commandes
            </a>

            <!-- LOGOUT -->
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="text-white hover:underline">
                    Déconnexion
                </button>
            </form>
        </div>
    </div>
</nav>

<!-- CONTENU -->
<div class="max-w-7xl mx-auto px-6">

    @if(session('success'))
        <div class="mb-4 bg-green-100 text-green-800 px-4 py-3 rounded-lg">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-4 bg-red-100 text-red-800 px-4 py-3 rounded-lg">
            {{ session('error') }}
        </div>
    @endif

    @yield('content')
</div>

</body>
</html>
