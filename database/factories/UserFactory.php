<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Actions\RecordConsent;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Pseudonym, kein Klarname - und kein Bildfeld. Bewusst ueber
            // Str::slug gefiltert: fake()->userName() liefert Punkte, die
            // AccountRules::pseudonym() nicht durchlaesst. Ein Factory-Wert,
            // den die eigene Validierung ablehnen wuerde, fuehrt in Tests
            // zu Ergebnissen, die es in Produktion nicht gibt.
            'pseudonym' => Str::slug(Str::lower(fake()->unique()->userName()), '_'),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Ein Konto aus der Fabrik sieht aus wie ein registriertes: mit
     * Einwilligungsnachweis in der geltenden Fassung.
     *
     * Ohne das waere jedes Testkonto ein Fall fuer den Re-Consent, und die
     * Tests wuerden einen Zustand pruefen, den die Registrierung gar nicht
     * erzeugen kann.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            foreach ([Consent::TYPE_TERMS, Consent::TYPE_PRIVACY, Consent::TYPE_AGE] as $typ) {
                $user->consents()->create([
                    'document_type' => $typ,
                    'document_version' => RecordConsent::versionOf($typ),
                    'accepted_at' => now(),
                ]);
            }
        });
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Ein Konto ohne jeden Einwilligungsnachweis - der Altbestand aus der
     * Zeit vor der consents-Tabelle. Fuer die Tests des Re-Consent.
     */
    public function ohneEinwilligung(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->consents()->delete();
        });
    }

    /**
     * Ein Konto, das eine aeltere Fassung akzeptiert hat.
     */
    public function mitAlterFassung(string $fassung = '0.9'): static
    {
        return $this->afterCreating(function (User $user) use ($fassung): void {
            $user->consents()
                ->whereIn('document_type', [Consent::TYPE_TERMS, Consent::TYPE_PRIVACY])
                ->update(['document_version' => $fassung]);
        });
    }
}
