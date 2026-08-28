<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference' => 'SG-'.now()->year.'-'.fake()->unique()->numberBetween(1000, 9999),
            'public_token' => Str::random(32),
            'customer_name' => fake()->name(),
            'customer_phone' => '034'.fake()->numerify('#######'),
            'mode' => 'emporter',
            'address' => null,
            'payment_method' => 'especes',
            'payment_reference' => null,
            'status' => 'recue',
            'paid_at' => null,
            'total' => fake()->numberBetween(5000, 100000),
        ];
    }
}
