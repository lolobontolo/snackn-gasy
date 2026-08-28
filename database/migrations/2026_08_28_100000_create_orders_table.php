<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            // Nullable par necessite : la reference derive de l'id, donc elle ne
            // peut etre ecrite qu'apres l'insertion, dans la meme transaction.
            $table->string('reference')->nullable()->unique();
            $table->string('public_token', 32)->unique();
            $table->string('customer_name');
            $table->string('customer_phone', 20);
            $table->string('mode');
            $table->text('address')->nullable();
            $table->string('payment_method');
            $table->string('payment_reference', 50)->nullable();
            $table->string('status')->default('recue');
            $table->timestamp('paid_at')->nullable();
            $table->decimal('total', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
