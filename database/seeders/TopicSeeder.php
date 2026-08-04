<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Topic;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Spielt die kuratierte Themenliste aus config/klatxt.php ein.
 * Themen entstehen ausschliesslich hier - nicht aus der Oberflaeche.
 */
class TopicSeeder extends Seeder
{
    public function run(): void
    {
        foreach ((array) config('klatxt.topics') as $name) {
            // 'de' schaltet die deutschen Transliterationsregeln frei: aus
            // "Mobilität" wird "mobilitaet" und nicht "mobilitat". Der Slug
            // steht in der Themen-URL und im Namen des Farbtokens - beides
            // liest jemand.
            Topic::firstOrCreate(
                ['slug' => Str::slug((string) $name, '-', 'de')],
                ['name' => (string) $name]
            );
        }
    }
}
