<?php

declare(strict_types=1);

/*
 * Sicherung der Datenbank vor einer Migration.
 *
 * Aufruf:  php bin/backup-db.php ../backup/klatxt-20260801-1200.sql
 *
 * Warum PHP und nicht ein paar Zeilen Shell: die Zugangsdaten stehen in
 * der .env, und die laesst sich nicht naiv auslesen. Der Wert von
 * DB_PASSWORD enthaelt hier ein Dollarzeichen, das Dotenv aufloest - eine
 * Extraktion mit sed oder parse_ini_file liefert deshalb einen anderen
 * String als den, mit dem die Anwendung sich verbindet. Genau daran ist
 * die erste Fassung dieses Schritts gescheitert.
 *
 * Das Passwort wird nirgends ausgegeben und steht nicht auf der
 * Kommandozeile - es geht ueber eine temporaere Optionsdatei mit Modus
 * 0600, die anschliessend wieder verschwindet. In der Prozessliste stuende
 * ein --password=... sonst fuer jeden Mitbenutzer des Servers lesbar.
 */

require __DIR__.'/../vendor/autoload.php';

$ziel = $argv[1] ?? null;

if ($ziel === null) {
    fwrite(STDERR, "Aufruf: php bin/backup-db.php <zieldatei.sql>\n");
    exit(1);
}

$env = Dotenv\Dotenv::createArrayBacked(__DIR__.'/..')->load();

$pflicht = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];

foreach ($pflicht as $schluessel) {
    if (($env[$schluessel] ?? '') === '') {
        fwrite(STDERR, "Abbruch: {$schluessel} fehlt in der .env.\n");
        exit(1);
    }
}

/*
 * Ein Dump ist eine Kopie saemtlicher Konten: E-Mail-Adressen,
 * Passwort-Hashes, Meldungen. Er gehoert nur dem eigenen Benutzer. Mit der
 * Standard-umask (022) laege er fuer jeden lesbar, der auf demselben Server
 * einen Prozess hat - die Umleitung der Shell legt die Datei mit 0644 an.
 * umask vor mkdir und exec, damit auch das Verzeichnis und die Datei der
 * Shell-Umleitung nur 0700/0600 bekommen; chmod danach fuer den Fall, dass
 * die Datei schon existierte.
 */
umask(0077);

@mkdir(dirname($ziel), 0700, true);

// Optionsdatei nur fuer diesen Aufruf, nur fuer den eigenen Benutzer.
$optionen = tempnam(sys_get_temp_dir(), 'klatxt-dump-');
chmod($optionen, 0600);

/*
 * Das Passwort steht in Anfuehrungszeichen, und zwar nicht als Zierde: in
 * einer MySQL-Optionsdatei beginnt ein '#' einen Kommentar. Unquoted kaeme
 * von "abc#def" nur "abc" an, und mysqldump antwortete mit "Access denied"
 * bei voellig korrektem Passwort - ein Fehler, der in die falsche Richtung
 * zeigt. Innerhalb der Anfuehrungszeichen ist der Backslash das
 * Fluchtzeichen, deshalb muss er zuerst verdoppelt werden.
 */
$passwort = str_replace(['\\', '"'], ['\\\\', '\\"'], $env['DB_PASSWORD']);

file_put_contents($optionen, sprintf(
    "[client]\nhost=%s\nport=%s\nuser=%s\npassword=\"%s\"\n",
    $env['DB_HOST'],
    $env['DB_PORT'],
    $env['DB_USERNAME'],
    $passwort,
));

$befehl = sprintf(
    'mysqldump --defaults-extra-file=%s --single-transaction --routines --no-tablespaces %s > %s 2>&1',
    escapeshellarg($optionen),
    escapeshellarg($env['DB_DATABASE']),
    escapeshellarg($ziel),
);

exec($befehl, $ausgabe, $code);

unlink($optionen);

if (is_file($ziel)) {
    chmod($ziel, 0600);
}

if ($code !== 0) {
    fwrite(STDERR, "Abbruch: mysqldump ist mit Code {$code} gescheitert.\n");
    fwrite(STDERR, implode("\n", $ausgabe)."\n");
    exit(1);
}

// Eine Sicherung, die keine Tabellen enthaelt, ist keine Sicherung.
$inhalt = (string) file_get_contents($ziel);
$tabellen = substr_count($inhalt, 'CREATE TABLE');

if ($tabellen === 0) {
    fwrite(STDERR, "Abbruch: die Sicherung enthaelt keine einzige Tabelle.\n");
    exit(1);
}

printf(
    '    %s - %s, %d Tabellen%s',
    $ziel,
    number_format(filesize($ziel) / 1024, 1, ',', '.').' KB',
    $tabellen,
    PHP_EOL,
);
