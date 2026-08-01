<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Die kuratierten Themen gehoeren zum Grundbestand - ohne sie laesst
     * sich kein Beitrag veroeffentlichen. Demo-Inhalte kommen separat
     * ueber den DemoSeeder.
     */
    public function run(): void
    {
        $this->call(TopicSeeder::class);
    }
}
