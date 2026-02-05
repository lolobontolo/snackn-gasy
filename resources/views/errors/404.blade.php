<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Page introuvable - SNACK'N GASY</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @vite('resources/css/app.css')
</head>

<body class="bg-orange-50 min-h-screen flex items-center justify-center">

<div class="bg-white shadow-xl rounded-2xl p-8 max-w-md text-center">

    <!-- LOGO -->
    <div class="flex justify-center mb-4">
        <div class="w-16 h-16 rounded-full bg-orange-600 flex items-center justify-center">
            <span class="text-white font-extrabold text-2xl">SG</span>
        </div>
    </div>

    <h1 class="text-5xl font-extrabold text-orange-600 mb-2">
        404
    </h1>

    <p class="text-gray-600 mb-4">
        Oups 😕 cette page n’existe pas.<br>
        Peut-être que le menu a changé 🍔
    </p>

    <a href="{{ url('/') }}"
       class="inline-block bg-orange-600 text-white px-6 py-3 rounded-lg font-semibold hover:bg-orange-700 transition">
        ⬅ Retour à l’accueil
    </a>

</div>

</body>
</html>
