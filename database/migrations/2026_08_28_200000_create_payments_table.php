<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // Cle de route : une URL numerotee serait enumerable.
            $table->string('token', 32)->unique();
            // Le mode choisi par le client (mvola), distinct du pilote qui
            // traite la tentative (demo) : l'ecran doit afficher « MVola ».
            $table->string('payment_method');
            $table->string('driver');
            $table->string('external_id')->nullable();
            $table->string('status')->default('en_attente');
            $table->decimal('amount', 10, 2);
            $table->timestamp('expires_at');
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
