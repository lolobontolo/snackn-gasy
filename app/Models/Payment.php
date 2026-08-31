<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasFactory;

    public const STATUTS = ['en_attente', 'reussi', 'echoue', 'expire'];

    public const STATUTS_TERMINAUX = ['reussi', 'echoue', 'expire'];

    protected $fillable = [
        'order_id',
        'token',
        'payment_method',
        'driver',
        'external_id',
        'status',
        'amount',
        'expires_at',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function estEnAttente(): bool
    {
        return $this->status === 'en_attente';
    }

    public function estTerminal(): bool
    {
        return in_array($this->status, self::STATUTS_TERMINAUX, true);
    }

    /**
     * Expiree par le temps ecoule, independamment du statut enregistre :
     * l'operateur peut ne jamais avoir rappele.
     */
    public function estExpire(): bool
    {
        return $this->expires_at->isPast();
    }
}
