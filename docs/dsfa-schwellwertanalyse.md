# Schwellwertanalyse zur Datenschutz-Folgenabschätzung

**Stand: 11. August 2026.** Sprint 6 verlangt als P0, zu dokumentieren, **ob**
eine Datenschutz-Folgenabschätzung nach Art. 35 DSGVO nötig ist. Die Prüfung
selbst ist der Nachweis, nicht ihr Ergebnis — deshalb liegt sie hier, auch
wenn sie negativ ausfällt.

> Das ist der technische und organisatorische Umsetzungsrahmen, keine
> Rechtsberatung. Die abschließende Bewertung gehört zur juristischen Prüfung,
> die der Sprintplan ohnehin vorsieht.

## Was verarbeitet wird

| Datum | Zweck | Frist |
|---|---|---|
| Pseudonym, E-Mail, Passwort-Hash | Konto, Anmeldung, Wiederherstellung | bis zur Löschung des Kontos |
| Beiträge, Kommentare, Stimmen | der Dienst selbst | bis zur Löschung, danach anonymisiert |
| Einwilligungsnachweis (Fassung, Zeitpunkt) | Art. 7 Abs. 1 DSGVO | dauerhaft als Nachweis |
| IP-Hash am Einwilligungsnachweis | Missbrauchsabwehr | 7 Tage, seit dem 10. August 2026 durchgesetzt |
| IP-Hash in der Sitzungstabelle | Missbrauchsabwehr | Lebensdauer der Sitzung |
| Meldungen nach Art. 16 DSA, Moderationsprotokoll | Rechtspflicht | siehe Löschkonzept |

Keine Klartext-IP, kein Profilbild, keine Uploads, keine Zahlungsdaten, keine
Standortdaten, keine besonderen Kategorien nach Art. 9.

## Die Prüfung

Art. 35 Abs. 1 verlangt eine Folgenabschätzung bei **voraussichtlich hohem
Risiko**. Abs. 3 nennt drei Regelbeispiele, dazu kommt die Liste der
Aufsichtsbehörden nach Abs. 4.

**a) Systematische und umfassende Bewertung persönlicher Aspekte, auf
automatisierter Verarbeitung beruhend, mit Rechtswirkung — nein.**
klatxt bewertet Beiträge, nicht Personen. Der Widerspruchsbalken zählt Stimmen
zu einer These; er erzeugt keinen Wert, der einer Person anhaftet. Genau das
ist auch produktseitig verboten: kein Karma, keine Punkte, keine Ränge, keine
Bestenlisten (A3). Es gibt kein Profiling, keine Empfehlungslogik und keinen
personalisierten Feed. Moderationsentscheidungen fallen von Hand; automatisiert
entscheidet nichts.

**b) Besondere Kategorien nach Art. 9 in großem Umfang — nein, nicht als
Verarbeitungszweck.**
Erhoben wird nichts dergleichen. Zu bedenken bleibt: auf einer
Meinungsplattform kann ein Beitrag politische Meinungen, weltanschauliche
Überzeugungen oder Gesundheitsangaben enthalten, wenn die schreibende Person
das so will. Das ist eine Veröffentlichung durch die betroffene Person selbst,
kein vom Anbieter betriebenes Erheben besonderer Kategorien. Der Anbieter
sortiert diese Inhalte nicht nach solchen Merkmalen und wertet sie nicht aus.

**c) Systematische umfangreiche Überwachung öffentlich zugänglicher Bereiche —
nein.** Betrifft physische Räume.

**Liste der Aufsichtsbehörden (Art. 35 Abs. 4).** Einschlägig wären
insbesondere umfangreiches Scoring, Zusammenführung von Datenbeständen aus
verschiedenen Quellen, Verarbeitung von Beschäftigtendaten zur Verhaltens- und
Leistungskontrolle sowie der Einsatz von KI zur Bewertung von Personen. Nichts
davon trifft zu. Der KI-Faktencheck, der einer solchen Bewertung am nächsten
käme, ist am 9. August 2026 aus dem Projekt genommen worden (A3).

**Größenordnung.** Am 11. August 2026: 60 Konten, 5 Beiträge, 13 Kommentare,
410 Stimmen. Kein umfangreiches Verarbeiten im Sinne von Art. 35 Abs. 3.

## Ergebnis

**Eine Datenschutz-Folgenabschätzung ist nicht erforderlich.** Kein
Regelbeispiel greift, die Kriterien für ein voraussichtlich hohes Risiko sind
nicht erfüllt, und die Verarbeitung ist datensparsam angelegt: Pseudonyme statt
Klarnamen, gehashte statt gespeicherter IP-Adressen, keine externen
Ressourcen, keine Einbettungen, kein Tracking.

Das Ergebnis ist an den Ist-Zustand gebunden, nicht an die Idee. Es fällt
neu aus, sobald einer dieser Fälle eintritt:

- Es entsteht eine Bewertung, die an einer **Person** hängt statt an einer
  These — Karma, Reichweitenzahlen, ein Ruf-Wert, auch intern.
- Ein **personalisierter Feed**, eine Empfehlungslogik oder eine Sortierung,
  die auf dem Verhalten einzelner Konten beruht.
- **Automatisierte Entscheidungen** in der Moderation, ein KI-Faktencheck oder
  eine maschinelle Inhaltsprüfung mit Folgen für ein Konto.
- **Klartext-IP-Adressen**, Uploads, Standortdaten oder Zahlungsdaten.
- Ein Größensprung, der aus der Plattform einen umfangreichen
  Verarbeitungsvorgang macht.

Wer eine dieser Grenzen verschiebt, prüft zuerst diese Seite neu.

## Wiederholung

Jährlich, und zusätzlich bei jeder der oben genannten Änderungen. Nächster
Termin: **August 2027**. Ergebnis mit Datum hier eintragen — eine Prüfung
ohne Verlaufsspur ist eine Behauptung.
