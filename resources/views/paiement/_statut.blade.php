<div id="paiement-statut"
     data-statut="{{ $paiement->status }}"
     data-suivi="{{ route('commande.show', $order) }}">
    @switch($paiement->status)
        @case('en_attente') En attente de votre validation… @break
        @case('reussi') Paiement confirmé. @break
        @case('echoue') Paiement refusé. @break
        @case('expire') Délai dépassé. @break
    @endswitch
</div>
