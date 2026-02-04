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
<nav class="bg-orange-600 mb-6">
    <div class="max-w-7xl mx-auto px-4">
        <div class="flex justify-between h-14 items-center">
            <a href="{{ route('admin.dashboard') }}"
               class="text-white font-bold text-lg">
                🍔 SNACK'N GASY
            </a>

            <div class="flex items-center space-x-6">

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="text-white hover:underline">
                        Déconnexion
                    </button>
                </form>
            </div>
        </div>
    </div>
</nav>

<!-- CONTENT -->
<div class="max-w-7xl mx-auto px-4">

    @if(session('success'))
        <div class="mb-4 bg-green-100 text-green-800 px-4 py-2 rounded">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-4 bg-red-100 text-red-800 px-4 py-2 rounded">
            {{ session('error') }}
        </div>
    @endif

    @yield('content')
</div>

</body>
</html>
