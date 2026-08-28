<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderItemFactory extends Factory
{
    public function definition(): array
    {
        $prix = fake()->numberBetween(1000, 30000);
        $quantite = fake()->numberBetween(1, 3);

        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'product_name' => fake()->words(2, true),
            'unit_price' => $prix,
            'quantity' => $quantite,
            'subtotal' => $prix * $quantite,
        ];
    }
}
