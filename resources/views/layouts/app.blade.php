<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>SNACK'N GASY</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @vite('resources/css/app.css')
</head>
<body class="bg-gray-100">

<!-- NAVBAR -->
<nav class="bg-orange-600 text-white">
    <div class="max-w-7xl mx-auto px-4 py-4 flex justify-between items-center">
        <span class="font-bold text-lg">SNACK'N GASY</span>

        @auth
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="hover:text-gray-200">
                Déconnexion
            </button>
        </form>
        @endauth
    </div>
</nav>

<main class="py-6">
    @yield('content')
</main>

</body>
</html>
