<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>SNACK'N GASY</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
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

        <!-- MENU -->
        <a href="{{ route('menu') }}"
           class="text-orange-600 font-semibold hover:underline">
            Menu
        </a>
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

</body>
</html>
