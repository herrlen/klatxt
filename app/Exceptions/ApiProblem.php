<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Ein Fehler, der die API mit einem eigenen Code verlaesst (A9).
 *
 * Das Format steht in A9 und gilt fuer jede Antwort, auch fuer 404 und 500:
 *
 *   { "error": { "code": "...", "message": "...", "fields": {} } }
 *
 * "code" ist maschinenlesbar und stabil - Clients werten ihn aus. "message"
 * ist deutsch und darf sich jederzeit aendern; wer darauf prueft, baut auf
 * Sand.
 *
 * Diese Klasse ist fuer die Faelle, in denen der Code nicht aus dem
 * HTTP-Status folgt: "email_unverified" und "consent_required" sind beide
 * 403, meinen aber Verschiedenes und verlangen vom Client Verschiedenes.
 * Wo der Status genuegt (404, 429), wird sie nicht gebraucht - das
 * uebersetzt der Handler in bootstrap/app.php.
 */
class ApiProblem extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $fields
     */
    public function __construct(
        // Nicht "$code": Exception hat bereits eine Eigenschaft dieses
        // Namens, und sie ist ein int. Ein Ueberschreiben waere ein
        // Fatal Error beim Laden der Klasse.
        private readonly string $errorCode,
        string $message,
        private readonly int $status = 400,
        private readonly array $fields = [],
    ) {
        parent::__construct($message);
    }

    public static function forbidden(string $code, string $message): self
    {
        return new self($code, $message, 403);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self($code, $message, 409);
    }

    /**
     * 422 und nicht 400: die Anfrage ist wohlgeformt, ihr Inhalt aber
     * abgelehnt. Denselben Status nutzt Laravels Validierung, und zwei
     * Codes fuer dieselbe Art Fehler waeren fuer den Client zwei Faelle.
     */
    public static function unprocessable(string $code, string $message): self
    {
        return new self($code, $message, 422);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, list<string>>
     */
    public function fields(): array
    {
        return $this->fields;
    }
}
