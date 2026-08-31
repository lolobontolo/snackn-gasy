<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    /**
     * L'avancement en cuisine, dans l'ordre. Le paiement est un axe distinct,
     * porte par paid_at : en especes le client paie a la remise, en Mobile
     * Money avant la preparation. Une chaine unique ne peut pas exprimer les deux.
     */
    public const STATUTS = ['recue', 'en_preparation', 'prete', 'terminee'];

    public const STATUTS_TERMINAUX = ['terminee', 'annulee'];

    protected $fillable = [
        'reference',
        'public_token',
        'customer_name',
        'customer_phone',
        'mode',
        'address',
        'payment_method',
        'payment_reference',
        'status',
        'paid_at',
        'total',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_token';
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    /**
     * Vrai si la commande a ete payee par le pilote de demonstration. Sert a
     * marquer les ecrans ou un humain agit sur le paiement : sans cela, un
     * administrateur remettrait la nourriture en croyant avoir ete paye.
     */
    public function paiementDeDemonstration(): bool
    {
        return $this->payments()
            ->where('status', 'reussi')
            ->where('driver', 'demo')
            ->exists();
    }

    /**
     * Une transition n'est valide que vers l'avant, et jamais depuis un etat
     * terminal. « annulee » est accessible depuis tout etat non terminal.
     */
    public function peutPasserA(string $statut): bool
    {
        if (in_array($this->status, self::STATUTS_TERMINAUX, true)) {
            return false;
        }

        if ($statut === 'annulee') {
            return true;
        }

        $actuel = array_search($this->status, self::STATUTS, true);
        $vise = array_search($statut, self::STATUTS, true);

        if ($actuel === false || $vise === false) {
            return false;
        }

        return $vise > $actuel;
    }
}
