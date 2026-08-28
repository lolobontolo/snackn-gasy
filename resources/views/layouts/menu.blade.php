<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>SNACK'N GASY</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite('resources/css/app.css')
</head>

<body class="max-w-7xl mx-auto bg-gray-100">

<!-- NAVBAR -->
<nav class="bg-white shadow">
    <div class=" px-6 py-4 flex items-center justify-between">

        <!-- LOGO -->
        <a href="{{ route('home') }}" class="flex items-center gap-3">
            <div class="w-19 h-19 rounded-full bg-orange-600 flex items-center justify-center">
                <span class="text-white font-bold text-lg">SG</span>
            </div>

            <div class="leading-tight">
                <p class="text-orange-600 font-extrabold text-lg">
                    SNACK'N GASY
                </p>
                <p class="text-gray-500 text-sm">
                    Fast Food Malagasy
                </p>
            </div>
        </a>

        <!-- MENU + PANIER -->
        <div class="flex items-center gap-4">
            <a href="{{ route('menu') }}"
               class="text-orange-600 font-semibold hover:underline">
                Menu
            </a>

            <button type="button" id="cart-badge" data-cart-open
                    aria-label="Ouvrir le panier"
                    class="items-center gap-2 rounded-full bg-orange-600 px-4 py-2 font-semibold text-white transition hover:bg-orange-700 {{ $cartCount === 0 ? 'hidden' : 'flex' }}">
                <span aria-hidden="true">🛒</span>
                <span id="cart-badge-count">{{ $cartCount }}</span>
            </button>
        </div>
    </div>
</nav>

<!-- BANNIÈRE -->
<section class="bg-orange-600 text-white">
    <div class="mx-auto px-6 py-12 text-center">
        <h1 class="text-3xl md:text-4xl font-extrabold mb-3">
            Notre Menu
        </h1>
        <p class="text-sm md:text-base text-orange-100">
            Découvrez nos délicieux plats préparés avec amour
        </p>
    </div>
</section>
<!-- CONTENU -->
<main class=" mx-auto py-8 px-4">
    @yield('content')
</main>

<!-- PANIER -->
<aside id="cart-drawer"
       role="dialog"
       aria-label="Panier"
       aria-hidden="true"
       class="fixed right-0 top-0 z-50 h-full w-full translate-x-full bg-white shadow-2xl transition-transform duration-300 sm:w-96">
    @include('cart._drawer')
</aside>

</body>
</html>
