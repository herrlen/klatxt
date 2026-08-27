<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Protokoll der Kontoloeschungen - ohne Personenbezug. Es gibt bewusst
 * keine Beziehung zu User: die Zeile soll auch dann nichts verraten, wenn
 * jemand die ganze Datenbank vor sich hat.
 */
class DeletionLogEntry extends Model
{
    protected $table = 'deletion_log';

    protected $fillable = [
        'reference',
        'posts_anonymised',
        'comments_anonymised',
        'votes_deleted',
        'consents_deleted',
        'follows_deleted',
        'topic_subscriptions_deleted',
        'blocks_deleted',
        'tokens_deleted',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'deleted_at' => 'datetime',
        ];
    }
}
