<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;

class Cart
{
    private const SESSION_KEY = 'cart';

    private const MAX_QUANTITY = 99;

    /**
     * Lignes réhydratées, mémoïsées pour la durée de la requête.
     * Remise à null par toute mutation.
     */
    private ?Collection $hydrated = null;

    public function add(int $productId, int $quantity = 1): void
    {
        $lines = $this->raw();
        $lines[$productId] = max(1, min(($lines[$productId] ?? 0) + $quantity, self::MAX_QUANTITY));

        $this->write($lines);
    }

    public function update(int $productId, int $quantity): void
    {
        if ($quantity <= 0) {
            $this->remove($productId);

            return;
        }

        $lines = $this->raw();

        if (! array_key_exists($productId, $lines)) {
            return;
        }

        $lines[$productId] = min($quantity, self::MAX_QUANTITY);

        $this->write($lines);
    }

    public function remove(int $productId): void
    {
        $lines = $this->raw();
        unset($lines[$productId]);

        $this->write($lines);
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
        $this->hydrated = null;
    }

    /**
     * Produits du panier, chacun portant les attributs quantity et subtotal.
     * Les produits disparus de la base sont purgés de la session au passage.
     */
    public function items(): Collection
    {
        if ($this->hydrated !== null) {
            return $this->hydrated;
        }

        $lines = $this->raw();

        if ($lines === []) {
            return $this->hydrated = collect();
        }

        $products = Product::whereIn('id', array_keys($lines))->get()->keyBy('id');

        // array_intersect_key conserve l'ordre d'insertion des lignes.
        $valides = array_intersect_key($lines, $products->all());

        if (count($valides) !== count($lines)) {
            session()->put(self::SESSION_KEY, $valides);
        }

        return $this->hydrated = collect($valides)
            ->map(function (int $quantity, int $productId) use ($products) {
                $product = $products[$productId];
                $product->quantity = $quantity;
                $product->subtotal = $product->price * $quantity;

                return $product;
            })
            ->values();
    }

    public function count(): int
    {
        return (int) $this->items()->sum('quantity');
    }

    public function total(): float
    {
        return (float) $this->items()->sum('subtotal');
    }

    public function isEmpty(): bool
    {
        return $this->items()->isEmpty();
    }

    /**
     * Normalise les types : selon le pilote de session, les clés du tableau
     * peuvent revenir en string. Tout le reste du service suppose des int.
     *
     * @return array<int, int> productId => quantité
     */
    private function raw(): array
    {
        $lines = [];

        foreach (session()->get(self::SESSION_KEY, []) as $productId => $quantity) {
            $lines[(int) $productId] = (int) $quantity;
        }

        return $lines;
    }

    /**
     * @param  array<int, int>  $lines
     */
    private function write(array $lines): void
    {
        session()->put(self::SESSION_KEY, $lines);
        $this->hydrated = null;
    }
}
