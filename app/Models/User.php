<?php

declare(strict_types=1);

namespace App\Models;

use App\Notifications\PasswordResetLink;
use App\Notifications\VerifyEmail;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Double-Opt-in ueber MustVerifyEmail: ohne bestaetigte Adresse gibt es
 * kein Schreibrecht. Lesen darf jedes Konto sofort - eine Plattform, die
 * einen erst nach dem Klick in einer Mail hineinlaesst, verliert Leute an
 * einer Stelle, an der nichts zu schuetzen ist.
 */
/**
 * @property ?CarbonInterface $moderator_since
 * @property ?CarbonInterface $suspended_at
 * @property ?CarbonInterface $suspended_until
 * @property ?string $suspension_reason
 */
class User extends Authenticatable implements MustVerifyEmailContract
{
    /*
     * HasApiTokens: die Bearer-Token der Apps (A9). Es gibt keine zweite
     * Kontoart fuer die API - dasselbe Konto, dasselbe Passwort, nur ein
     * anderer Weg hinein.
     */
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Kein Feld fuer Profilbild oder Avatar, kein Punktestand, kein Karma -
     * das sind Produktentscheidungen, keine Auslassungen.
     *
     * @var list<string>
     */
    protected $fillable = [
        'pseudonym',
        'email',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'moderator_since' => 'datetime',
            'suspended_at' => 'datetime',
            'suspended_until' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Betriebsrolle, kein Rang: die Moderation oeffnet das Gate "moderate"
     * und ist in der Oberflaeche nirgends sichtbar. Nicht in $fillable - ein
     * Moderationsrecht wird nicht per Formularfeld vergeben.
     */
    public function isModerator(): bool
    {
        return $this->moderator_since !== null;
    }

    /**
     * Gesperrt heisst: kein Schreibrecht.
     *
     * Nicht "kein Zugang". Lesen, Datenexport und Kontoloeschung bleiben
     * offen - eine Sperre, die jemanden von seinen Betroffenenrechten
     * abschneidet, waere keine Moderationsmassnahme mehr.
     *
     * Eine abgelaufene Sperre endet von selbst. Sie wird nicht aufgeraeumt:
     * suspended_at bleibt als Spur stehen, und ein Cronjob, der Spalten
     * leert, waere ein Weg, eine Massnahme unbemerkt verschwinden zu lassen.
     */
    public function isSuspended(): bool
    {
        if ($this->suspended_at === null) {
            return false;
        }

        return $this->suspended_until === null || $this->suspended_until->isFuture();
    }

    /** Null bei einer unbefristeten Sperre. */
    public function suspendedUntil(): ?CarbonInterface
    {
        return $this->isSuspended() ? $this->suspended_until : null;
    }

    /**
     * Der Generic steht hier und nicht als Baseline-Eintrag: ohne ihn ist
     * jeder Beitrag aus dieser Beziehung fuer die statische Analyse ein
     * blankes Model, und jeder Spaltenzugriff darauf ein Fehlalarm, den
     * dann jemand unterdruecken muss. Drei Zeilen PHPDoc sind ehrlicher -
     * dieselbe Ueberlegung wie am Post-Modell.
     *
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    /** @return HasMany<Consent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /**
     * Meldungen, die dieses Konto abgegeben hat - nicht die gegen es.
     *
     * @return HasMany<Report, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    /** Der Monat des Beitritts - genauer wird es auf Profilen nicht. */
    public function joinedAt(): string
    {
        return $this->created_at->format('m/Y');
    }

    /**
     * Profile laufen ueber das Pseudonym, nicht ueber die ID. Eine
     * fortlaufende ID in der URL verraet, wie viele Konten es gibt und in
     * welcher Reihenfolge sie entstanden sind.
     */
    public function getRouteKeyName(): string
    {
        return 'pseudonym';
    }

    /**
     * Beide Mails ersetzen die englischen Laravel-Vorlagen. Die
     * Standardtexte wuerden sonst als erste Nachricht der Plattform
     * ankommen - auf Englisch und in fremder Tonlage.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmail);
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PasswordResetLink($token));
    }
}
