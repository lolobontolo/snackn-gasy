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
    @if(session('error'))
        <div class="mb-6 rounded-lg bg-red-100 px-4 py-3 text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if(session('success'))
        <div class="mb-6 rounded-lg bg-green-100 px-4 py-3 text-green-800">
            {{ session('success') }}
        </div>
    @endif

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

<script>
(function () {
    const drawer = document.getElementById('cart-drawer');
    const badge = document.getElementById('cart-badge');
    const badgeCount = document.getElementById('cart-badge-count');
    const token = document.querySelector('meta[name="csrf-token"]').content;

    function open() {
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
    }

    function close() {
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
    }

    function isOpen() {
        return drawer.getAttribute('aria-hidden') === 'false';
    }

    // Le serveur renvoie le panneau deja rendu : on remplace, on ne reconstruit pas.
    async function send(url, method, body) {
        const response = await fetch(url, {
            method: method,
            headers: {
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/json',
                'Accept': 'text/html',
            },
            body: body ? JSON.stringify(body) : null,
        });

        if (!response.ok || response.redirected) {
            erreur('Le panier n’a pas pu être mis à jour. Rechargez la page.');
            return false;
        }

        document.getElementById('cart-error')?.remove();
        drawer.innerHTML = await response.text();

        const count = drawer.querySelector('#cart-drawer-content').dataset.cartCount;
        badgeCount.textContent = count;
        badge.classList.toggle('hidden', count === '0');
        badge.classList.toggle('flex', count !== '0');

        return true;
    }

    function erreur(message) {
        let zone = document.getElementById('cart-error');

        if (!zone) {
            zone = document.createElement('p');
            zone.id = 'cart-error';
            zone.className = 'bg-red-100 px-5 py-3 text-sm text-red-800';
            drawer.prepend(zone);
        }

        zone.textContent = message;
        open();
    }

    function flash(button) {
        const original = button.textContent;
        button.textContent = '✓ Ajouté';
        button.disabled = true;

        setTimeout(function () {
            button.textContent = original;
            button.disabled = false;
        }, 1000);
    }

    document.addEventListener('click', function (event) {
        const add = event.target.closest('[data-cart-add]');
        if (add) {
            send('/panier/ajouter/' + add.dataset.cartAdd, 'POST')
                .then(function (ok) {
                    if (ok) {
                        flash(add);
                        open();
                    }
                })
                .catch(function () {
                    erreur('Connexion impossible. Vérifiez votre réseau.');
                });
            return;
        }

        if (event.target.closest('[data-cart-open]')) {
            open();
            return;
        }

        if (event.target.closest('[data-cart-close]')) {
            close();
            return;
        }

        const quantity = event.target.closest('[data-cart-quantity]');
        if (quantity) {
            send('/panier/' + quantity.dataset.cartQuantity, 'PATCH', {
                quantity: Number(quantity.dataset.quantity),
            }).catch(function () {
                erreur('Connexion impossible. Vérifiez votre réseau.');
            });
            return;
        }

        const remove = event.target.closest('[data-cart-remove]');
        if (remove) {
            send('/panier/' + remove.dataset.cartRemove, 'DELETE').catch(function () {
                erreur('Connexion impossible. Vérifiez votre réseau.');
            });
            return;
        }

        if (event.target.closest('[data-cart-clear]')) {
            send('/panier', 'DELETE').catch(function () {
                erreur('Connexion impossible. Vérifiez votre réseau.');
            });
            return;
        }

        // Clic en dehors : ferme le panneau.
        if (isOpen() && !event.target.closest('#cart-drawer')) {
            close();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && isOpen()) {
            close();
        }
    });
})();
</script>

</body>
</html>
