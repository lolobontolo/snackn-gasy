<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'token' => Str::random(32),
            'payment_method' => 'mvola',
            'driver' => 'demo',
            'external_id' => null,
            'status' => 'en_attente',
            'amount' => fake()->numberBetween(5000, 100000),
            'expires_at' => now()->addMinutes(10),
            'payload' => null,
        ];
    }
}
