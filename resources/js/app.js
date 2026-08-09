/*
 * klatxt kommt ohne JS-Framework aus. Was hier steht, ist Komfort und
 * nichts weiter: Zeichenzaehler, Mindestlaengen-Balken und der Statustext
 * ueber der Schaltflaeche.
 *
 * Alles davon ist Beiwerk. Ohne JavaScript laesst sich jedes Formular
 * vollstaendig ausfuellen und absenden - die Grenzen gelten serverseitig
 * (ContentRules), die Themenwahl sind Radiobuttons, und die Schaltflaeche
 * ist im Markup aktiv. Erst dieses Skript darf sie sperren, und nur, wenn
 * es selbst laeuft.
 */

/** Zaehlt Zeichen wie mb_strlen: ein Emoji ist eins, nicht vier. */
function zeichen(wert) {
    return [...wert].length;
}

/**
 * Der Zaehler bleibt unsichtbar, bis der Text sich der Obergrenze naehert.
 * Ein dauerhaft sichtbarer Zaehler macht aus dem Schreiben eine Aufgabe
 * mit Sollwert - die Schwelle steht in config/klatxt.php.
 */
function zaehlerVerbinden(feld) {
    const zaehler = document.querySelector(`[data-counter-for="${feld.id}"]`);

    if (!zaehler) {
        return;
    }

    const max = Number(zaehler.dataset.max);
    const schwelle = Number(zaehler.dataset.revealAt) * max;

    const aktualisieren = () => {
        const n = zeichen(feld.value);

        zaehler.textContent = `${n}/${max}`;
        zaehler.classList.toggle('is-on', n >= schwelle);
        zaehler.classList.toggle('is-over', n > max);
    };

    feld.addEventListener('input', aktualisieren);
    aktualisieren();
}

/**
 * Der Balken unter dem Textfeld fuellt sich bis zur Mindestlaenge und
 * verschwindet danach. Er sagt, wie weit es noch ist, und hoert dann auf.
 */
function mindestlaengeVerbinden(feld, form) {
    const rail = form.querySelector('[data-minrail]');

    if (!rail) {
        return null;
    }

    const fill = rail.querySelector('.minrail__fill');
    const label = form.querySelector('[data-minlabel]');
    const rest = form.querySelector('[data-minleft]');
    const min = Number(rail.dataset.min);

    return () => {
        const n = zeichen(feld.value.trim());
        const fehlt = Math.max(0, min - n);

        fill.style.width = `${Math.min(100, (n / min) * 100)}%`;
        rail.classList.toggle('is-done', fehlt === 0);

        if (label) {
            label.textContent = fehlt === 0
                ? 'mindestlaenge erreicht'
                : `mindestlaenge ${min} zeichen`;
        }

        if (rest) {
            rest.textContent = fehlt === 0 ? '✓' : String(fehlt);
        }
    };
}

/**
 * Der Statustext in der Daumenzone nennt, was noch fehlt - und zwar
 * alles, nicht nur den ersten Mangel. Wer drei Dinge nachtragen muss,
 * soll das in einem Blick sehen und nicht in drei Anlaeufen.
 */
function schreibformular(form) {
    const titel = form.querySelector('[data-write-title]');
    const text = form.querySelector('[data-write-body]');
    const status = form.querySelector('[data-dock-state]');
    const knopf = form.querySelector('[data-publish]');

    [titel, text].filter(Boolean).forEach(zaehlerVerbinden);

    if (!text || !status || !knopf) {
        return;
    }

    const railAktualisieren = mindestlaengeVerbinden(text, form);

    const grenzen = {
        titelMin: Number(titel?.dataset.min ?? 0),
        titelMax: Number(titel?.dataset.max ?? 0),
        textMin: Number(text.dataset.min),
        textMax: Number(text.dataset.max),
    };

    const pruefen = () => {
        const t = titel ? zeichen(titel.value.trim()) : 0;
        const n = zeichen(text.value.trim());
        const thema = form.querySelector('[name="topic_id"]:checked');

        const fehlt = [];

        if (t === 0) {
            fehlt.push('titel fehlt');
        } else if (t < grenzen.titelMin) {
            fehlt.push('titel zu kurz');
        } else if (t > grenzen.titelMax) {
            fehlt.push('titel zu lang');
        }

        if (!thema) {
            fehlt.push('thema fehlt');
        }

        if (n < grenzen.textMin) {
            fehlt.push(`noch ${grenzen.textMin - n} zeichen`);
        } else if (n > grenzen.textMax) {
            fehlt.push('text zu lang');
        }

        if (railAktualisieren) {
            railAktualisieren();
        }

        status.textContent = fehlt.length
            ? fehlt.join(' · ')
            : `thema ${thema.dataset.name} · bereit`;

        knopf.disabled = fehlt.length > 0;
    };

    form.addEventListener('input', pruefen);
    form.addEventListener('change', pruefen);
    pruefen();
}

/**
 * Antwortformular: Zaehler, die Untergrenze aus der Konfiguration und die
 * Haltung.
 *
 * Zwei Bedingungen, nicht eine. Die Haltung ist im Formular Pflicht und
 * steht dort bewusst vor dem Textfeld - eine Schaltflaeche, die schwarz
 * aussieht, waehrend die Haltung noch fehlt, verspricht ein Absenden, das
 * der Server danach abweist.
 *
 * Gepruefte wird sie nur, wenn es sie gibt: hinter dem Schalter
 * stance_selector kann der Block fehlen, und dann darf seine Abwesenheit
 * die Schaltflaeche nicht dauerhaft sperren.
 */
function antwortformular(form) {
    const text = form.querySelector('[data-write-body]');
    const knopf = form.querySelector('[data-publish]');

    if (!text) {
        return;
    }

    zaehlerVerbinden(text);

    if (!knopf) {
        return;
    }

    const min = Number(text.dataset.min);
    const max = Number(text.dataset.max);
    const haltungNoetig = form.querySelector('[name="stance"]') !== null;

    const pruefen = () => {
        const n = zeichen(text.value.trim());
        const haltung = form.querySelector('[name="stance"]:checked') !== null;

        knopf.disabled = n < min || n > max || (haltungNoetig && !haltung);
    };

    // change und nicht nur input: Radiobuttons melden ihre Auswahl in
    // beiden Ereignissen, aber ein Wechsel per Tastatur zuverlaessig erst
    // in change.
    form.addEventListener('input', pruefen);
    form.addEventListener('change', pruefen);
    pruefen();
}

/**
 * Sortierung: Auswahl schickt sich selbst ab.
 *
 * Der Absendeknopf steht im Markup und verschwindet erst hier - ohne dieses
 * Skript bleibt er stehen und das Formular funktioniert wie jedes andere.
 * Umgekehrt waere es eine Sackgasse: ein Knopf, den erst JavaScript
 * einfuegt, fehlt genau dann, wenn er gebraucht wird.
 */
function sortierung(form) {
    // Beide Waehler, nicht nur der erste: seit dem 4. August 2026 steht links
    // das Thema und rechts die Sortierung. Ein Formular, bei dem sich nur
    // eines von zwei Feldern selbst abschickt, ist schlechter als eines, bei
    // dem sich keines abschickt - man merkt es erst am ausbleibenden Wechsel.
    const auswahlen = form.querySelectorAll('select');
    const knopf = form.querySelector('[data-sortbar-submit]');

    if (auswahlen.length === 0) {
        return;
    }

    if (knopf) {
        knopf.hidden = true;
    }

    auswahlen.forEach((auswahl) => {
        auswahl.addEventListener('change', () => form.submit());
    });
}

/**
 * Das Menue im Kopf: ESC und ein Klick daneben schliessen es.
 *
 * Das meiste kann <details> selbst - oeffnen und schliessen mit Enter und
 * Space, den Zustand im open-Attribut, und das alles ohne dieses Skript.
 * Ergaenzt werden hier genau die zwei Stuecke, die der Browser nicht
 * mitbringt. Faellt das Skript aus, bleibt das Menue benutzbar; es schliesst
 * dann eben ueber denselben Knopf, ueber den es aufgegangen ist.
 *
 * Der Klick daneben ist keine Spielerei: ein Menue, das offen stehen bleibt,
 * verdeckt den Inhalt, wegen dessen man es geschlossen haben will - und auf
 * einem Telefon ist "daneben tippen" die uebliche Art, etwas wegzuklicken.
 *
 * Gehorcht wird dem Klick am Dokument, in der Bubble-Phase: was im Panel
 * passiert - ein Link, das Suchfeld, der Umschalter der Darstellung -, soll
 * vorher seine Wirkung entfalten. pointerdown statt click, weil sonst ein
 * begonnener Zug innerhalb des Panels beim Loslassen ausserhalb schliesst.
 */
function menue(details) {
    const knopf = details.querySelector('summary');

    details.addEventListener('keydown', (ereignis) => {
        if (ereignis.key !== 'Escape' || !details.open) {
            return;
        }

        details.open = false;
        knopf.focus();
    });

    document.addEventListener('pointerdown', (ereignis) => {
        // Der Knopf selbst schliesst schon von allein; hier noch einmal
        // zuzuschlagen hiesse, dass er beim zweiten Tippen gar nichts mehr
        // tut - zu und sofort wieder auf.
        if (!details.open || details.contains(ereignis.target)) {
            return;
        }

        details.open = false;
    });
}

/**
 * Ein fokussiertes Schreibfeld in den sichtbaren Bereich holen.
 *
 * Auf einem Telefon faehrt beim Fokus die Tastatur hoch und nimmt die
 * untere Haelfte des Bildschirms. Ein Feld, das vorher knapp sichtbar war,
 * steht danach dahinter - man tippt in etwas, das man nicht sieht.
 *
 * block: "center" und nicht "start": am oberen Rand klebt das Feld unter
 * dem Kopf, und die Beschriftung darueber verschwindet. Den Rest erledigt
 * scroll-margin-top im CSS.
 *
 * Ein Listener am Dokument statt einer Bindung je Feld: die Felder der
 * Schreibansicht stehen fest, aber ein Antwortformular kann spaeter
 * nachgeladen werden, und focusin steigt auf.
 */
function feldInSichtHolen(ereignis) {
    const feld = ereignis.target;

    if (!feld.matches('[data-autoscroll]')) {
        return;
    }

    // Erst nach dem Layoutwechsel scrollen, den die Tastatur ausloest -
    // sonst rechnet der Browser mit der Hoehe von vorher.
    requestAnimationFrame(() => {
        feld.scrollIntoView({ block: 'center', behavior: 'smooth' });
    });
}

/**
 * Rueckfrage vor einer Handlung, die sich nicht zuruecknehmen laesst.
 *
 * Stand vorher als onsubmit im Markup. Das verbietet E6, und die
 * Content-Security-Policy laesst es ohnehin nicht mehr durch: eine Nonce
 * gilt fuer Skriptbloecke, nicht fuer Attribute. Ohne diese Zeilen waere die
 * Bestaetigung stillschweigend verschwunden - das Formular haette weiter
 * abgeschickt, nur ohne zu fragen.
 *
 * Der Text kommt aus dem Attribut und damit aus lang/de/klatxt.php (E3).
 */
function rueckfrage(ereignis) {
    const formular = ereignis.target.closest('[data-confirm]');

    if (formular && !window.confirm(formular.dataset.confirm)) {
        ereignis.preventDefault();
    }
}

document.addEventListener('submit', rueckfrage);
document.addEventListener('focusin', feldInSichtHolen);
document.querySelectorAll('[data-menu]').forEach(menue);
document.querySelectorAll('[data-form="beitrag"]').forEach(schreibformular);
document.querySelectorAll('[data-form="antwort"]').forEach(antwortformular);
document.querySelectorAll('[data-sortbar]').forEach(sortierung);

/**
 * Die Restzeit des Bewertungsfensters.
 *
 * Im Dokument steht serverseitig ein Zeitpunkt ("bewertbar bis 10. august,
 * 09:00"). Dieses Modul ersetzt ihn durch die laufende Restdauer und
 * aktualisiert sie minuetlich. Faellt es aus, bleibt der Zeitpunkt stehen -
 * die Angabe ist dann aelter im Ton, aber nie falsch und nie leer.
 *
 * Verbindlich aus E7 in der Fassung vom 8. August 2026:
 *   - Sekundengenauigkeit und fettes Gewicht sind zugelassen
 *   - keine Farbwechsel, kein Blinken, keine Bewegung, keine Vergroesserung
 *   - der Endzeitpunkt kommt aus dem data-Attribut und damit aus der
 *     Datenbank, nie aus einer Client-Uhr oder einer Sitzung
 *
 * Die Woerter kommen aus data-Attributen und damit aus lang/de/klatxt.php
 * (E3). Im Skript steht kein einziger nutzersichtbarer String.
 */
const SEKUNDE = 1000;
const MINUTE = 60 * SEKUNDE;

/** Waehlt aus "tag|tage" die passende Form. */
function form(paar, anzahl) {
    const [einzahl, mehrzahl] = paar.split('|');

    return anzahl === 1 ? einzahl : mehrzahl;
}

/**
 * Restdauer in Worten - bis hinunter zu den Sekunden, immer.
 *
 * Bis zum 9. August 2026 standen hier hoechstens die beiden groessten
 * Einheiten. Bei mehr als einem Tag Restzeit hiess das: "1 tag 6 stunden",
 * eine Stunde lang unveraendert. Das Modul lief zwar im Sekundentakt, zu
 * sehen war davon nichts - eine laufende Anzeige, die stillsteht, ist
 * keine.
 *
 * Fuehrende Nullen fallen weg: "0 tage" sagt nichts. Die Sekunden stehen
 * immer da, auch bei null, weil genau sie die Bewegung tragen.
 */
function restdauer(millisekunden, woerter) {
    const sekundenGesamt = Math.floor(millisekunden / SEKUNDE);
    const tage = Math.floor(sekundenGesamt / 86400);
    const stunden = Math.floor((sekundenGesamt % 86400) / 3600);
    const minuten = Math.floor((sekundenGesamt % 3600) / 60);
    const sekunden = sekundenGesamt % 60;

    const teile = [];

    if (tage > 0) {
        teile.push(`${tage} ${form(woerter.day, tage)}`);
    }

    if (teile.length > 0 || stunden > 0) {
        teile.push(`${stunden} ${form(woerter.hour, stunden)}`);
    }

    if (teile.length > 0 || minuten > 0) {
        teile.push(`${minuten} ${form(woerter.minute, minuten)}`);
    }

    teile.push(`${sekunden} ${form(woerter.second, sekunden)}`);

    return teile.join(' ');
}

/**
 * Schaltet die Bewertung an diesem Balken ab, ohne dass die Zeile springt.
 *
 * Die Knoepfe verschwinden nicht aus dem Layout - sie werden zu genau dem
 * stillen Zustand, den der Server nach Ablauf ohnehin rendert: dieselbe
 * Zeile, dieselbe Hoehe, dieselben Symbole. Beim naechsten Laden kommt das
 * fertig so vom Server.
 */
function knoepfeStilllegen(bereich) {
    bereich.querySelectorAll('.tally').forEach((knopf) => {
        if (knopf.getAttribute('aria-pressed') === 'true') {
            knopf.classList.add('tally--chosen');
        }

        knopf.classList.add('tally--still');
        knopf.removeAttribute('aria-pressed');
        knopf.removeAttribute('title');

        if (knopf.tagName === 'BUTTON') {
            knopf.disabled = true;
        }
    });

    bereich.querySelectorAll('.vote-hint').forEach((hinweis) => hinweis.remove());
}

function bewertungsfenster(anzeige) {
    const ende = Date.parse(anzeige.dataset.votesClose);

    if (Number.isNaN(ende)) {
        return;
    }

    const woerter = {
        day: anzeige.dataset.unitDay,
        hour: anzeige.dataset.unitHour,
        minute: anzeige.dataset.unitMinute,
        second: anzeige.dataset.unitSecond,
    };

    // Der Balken, zu dem diese Anzeige gehoert. Ohne ihn wird nur der Text
    // ersetzt - das ist der Fall im Feed, wo keine Knoepfe stehen.
    const karte = anzeige.closest('article, .card') ?? document;

    const aktualisieren = () => {
        const rest = ende - Date.now();

        if (rest > 0) {
            anzeige.textContent = anzeige.dataset.remainingText
                .replace('%s', restdauer(rest, woerter));

            return true;
        }

        anzeige.textContent = anzeige.dataset.closedText;
        anzeige.classList.add('voting-window--closed');
        knoepfeStilllegen(karte);

        return false;
    };

    if (!aktualisieren()) {
        return;
    }

    /*
     * Sekuendlich seit dem 8. August 2026. Ein Intervall pro Beitragsseite,
     * das einen Textknoten schreibt - kein Layout, keine Farbe, keine
     * Bewegung. Es endet mit dem Fenster: nach Ablauf raeumt sich der Takt
     * selbst ab, statt eine geschlossene Bewertung weiter zu ticken.
     */
    const takt = window.setInterval(() => {
        if (!aktualisieren()) {
            window.clearInterval(takt);
        }
    }, SEKUNDE);
}

document.querySelectorAll('[data-votes-close]').forEach(bewertungsfenster);
