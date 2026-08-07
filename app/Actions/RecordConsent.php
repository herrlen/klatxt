<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Consent;
use App\Models\User;
use App\Support\IpHash;
use Illuminate\Support\Collection;

/**
 * Haelt fest, welche Fassung welches Dokuments ein Konto akzeptiert hat.
 *
 * Art. 7 Abs. 1 DSGVO legt die Nachweispflicht bei uns ab: im Streitfall
 * muessen wir zeigen koennen, dass eine Einwilligung vorlag - und in
 * welchen Text. Ein blosses Flag "hat zugestimmt" reicht dafuer nicht,
 * sobald die Texte einmal geaendert wurden.
 */
class RecordConsent
{
    /**
     * @param  list<string>  $documentTypes
     * @return Collection<int, Consent>
     */
    public function __invoke(User $user, array $documentTypes, ?string $ip): Collection
    {
        $ipHash = IpHash::of($ip);
        $now = now();

        return collect($documentTypes)->map(fn (string $type): Consent => $user->consents()->create([
            'document_type' => $type,
            'document_version' => self::versionOf($type),
            'accepted_at' => $now,
            'ip_hash' => $ipHash,
        ]));
    }

    /**
     * Die Altersbestaetigung ist kein versioniertes Dokument, aber sie
     * gehoert in dieselbe Nachweiskette. Sie bekommt die Fassung der
     * Datenschutzerklaerung, weil dort die Begruendung fuer die Grenze
     * von 16 Jahren steht.
     */
    public static function versionOf(string $documentType): string
    {
        return match ($documentType) {
            Consent::TYPE_TERMS => (string) config('klatxt.legal.terms.version'),
            default => (string) config('klatxt.legal.privacy.version'),
        };
    }

    /**
     * Welche Dokumente dieses Konto in der geltenden Fassung noch nicht
     * akzeptiert hat.
     *
     * Verglichen wird auf Gleichheit, nicht auf "groesser": jede Aenderung
     * der Fassung loest den Re-Consent aus. Eine Reihenfolge ueber
     * Versionsnummern zu definieren waere eine zweite Wahrheit neben der
     * Zahl in der Konfiguration.
     *
     * Die Altersbestaetigung steht bewusst nicht in der Liste. Sie ist eine
     * einmalige Selbstauskunft ueber eine Tatsache und keine Zustimmung zu
     * einem Text - wer einmal 16 war, wird es nicht wieder rueckgaengig.
     *
     * @return list<string>
     */
    public static function outstanding(User $user): array
    {
        $akzeptiert = $user->consents()
            ->whereIn('document_type', [Consent::TYPE_TERMS, Consent::TYPE_PRIVACY])
            ->orderByDesc('accepted_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('document_type')
            ->map(fn (Collection $eintraege): string => (string) $eintraege->first()->document_version);

        return collect([Consent::TYPE_TERMS, Consent::TYPE_PRIVACY])
            ->reject(fn (string $type): bool => ($akzeptiert[$type] ?? null) === self::versionOf($type))
            ->values()
            ->all();
    }
}
