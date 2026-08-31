<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Paiement\ConfirmationPaiement;
use App\Services\Paiement\PaiementManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaiementManager $manager,
        private readonly ConfirmationPaiement $confirmation,
    ) {}

    public function initier(Order $order): RedirectResponse
    {
        if ($order->isPaid() || ! in_array($order->payment_method, config('snack.modes_en_ligne'), true)) {
            return redirect()->route('commande.show', $order);
        }

        // Une tentative en cours est reprise plutot que dupliquee : un double
        // clic ne doit pas ouvrir deux paiements.
        $paiement = $order->payments()
            ->where('status', 'en_attente')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        $paiement ??= $order->payments()->create([
            'token' => Str::random(32),
            'payment_method' => $order->payment_method,
            'driver' => $this->manager->pilote()->nom(),
            'status' => 'en_attente',
            'amount' => $order->total,
            'expires_at' => now()->addMinutes(10),
        ]);

        $instruction = $this->manager->pilote()->initier($paiement);

        if ($instruction->type === 'redirection') {
            return redirect()->away($instruction->url);
        }

        return redirect()->route('paiement.attente', $paiement);
    }

    public function attente(Payment $paiement): View|RedirectResponse
    {
        if ($paiement->estTerminal()) {
            $message = match ($paiement->status) {
                'reussi' => ['success', 'Paiement confirmé.'],
                'echoue' => ['error', 'Le paiement a été refusé. Vous pouvez réessayer.'],
                default => ['error', 'Le délai de paiement est dépassé. Vous pouvez réessayer.'],
            };

            return redirect()->route('commande.show', $paiement->order)
                ->with($message[0], $message[1]);
        }

        return view('paiement.attente', [
            'paiement' => $paiement,
            'order' => $paiement->order,
            'estDemo' => $this->manager->estDemo(),
        ]);
    }

    public function statut(Payment $paiement): View
    {
        // Personne ne fait expirer une tentative en arriere-plan : c'est le
        // sondage qui constate le delai depasse.
        if ($paiement->estEnAttente() && $paiement->estExpire()) {
            $this->confirmation->appliquer($paiement, 'expire');
            $paiement->refresh();
        }

        // Rattrape une notification perdue : un pilote reel interroge l'API de
        // l'operateur. Le pilote de demonstration renvoie le statut stocke,
        // donc ce bloc est sans effet en demonstration — mais la prise existe.
        if ($paiement->estEnAttente()) {
            $statut = $this->manager->pilote()->verifier($paiement);

            if (in_array($statut, Payment::STATUTS_TERMINAUX, true)) {
                $this->confirmation->appliquer($paiement, $statut);
                $paiement->refresh();
            }
        }

        return view('paiement._statut', [
            'paiement' => $paiement,
            'order' => $paiement->order,
        ]);
    }

    public function demo(Request $request, Payment $paiement): RedirectResponse
    {
        // Deuxieme barriere : la condition dans routes/web.php n'est evaluee
        // qu'au demarrage, elle ne protege pas si la configuration change
        // ensuite. Cette route marque des commandes payees sans qu'aucun
        // argent ne circule : elle merite deux verrous.
        abort_unless($this->manager->estDemo(), 404);

        $valide = $request->validate([
            'issue' => ['required', Rule::in(Payment::STATUTS_TERMINAUX)],
        ], [
            'issue.required' => 'Choisissez une issue.',
            'issue.in' => 'Issue de démonstration inconnue.',
        ]);

        $this->confirmation->appliquer($paiement, $valide['issue']);

        return redirect()->route('paiement.attente', $paiement);
    }
}
