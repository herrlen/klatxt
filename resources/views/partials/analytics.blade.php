@php
    use App\Support\AnalyticsConsent;
    use App\Support\Nonce;
@endphp

@if (AnalyticsConsent::allowsMeasurement(request()))
    {{--
        Reichweitenmessung - nur mit Einwilligung UND eingeschaltetem Schalter.

        Ohne beides steht hier nichts: kein Skript-Tag, keine Mess-ID, kein
        Vorabverbindungshinweis, nichts, woraus sich schließen ließe, dass es
        diese Einbindung gibt. Das ist der Unterschied zwischen "lädt erst
        nach Einwilligung" und "lädt und sendet erst nach Einwilligung" -
        letzteres wäre schon der Verbindungsaufbau, den § 25 Abs. 1 TDDDG
        meint.

        Reihenfolge im Block, und sie ist nicht beliebig:

        1. dataLayer und gtag anlegen.
        2. Consent Mode v2 auf "denied" für alles setzen - bevor gtag.js
           existiert. Ein Standard, der erst nach dem Skript gesetzt wird,
           kommt zu spät.
        3. analytics_storage auf "granted" heben. Nur dieses eine. Die
           Werbeparameter bleiben denied, dauerhaft und ohne Weg, sie zu
           heben: klatxt schaltet keine Werbung.
        4. Konfigurieren, dann gtag.js nachladen - und zwar erst, wenn der
           Hauptstrang fertig ist.

        Der Nachladezeitpunkt ist kein Feinschliff. gtag.js sind rund 160 KB
        über die Leitung; im kritischen Pfad kostet das LCP und INP, und
        E1 setzt beides eng. requestIdleCallback nach dem load-Ereignis
        heißt: die Seite ist fertig, bevor die Messung anfängt.

        Die Nonce steht am Skript und im CSP-Header. Ohne sie führt der
        Browser diesen Block nicht aus - das ist die Absicht: 'unsafe-inline'
        käme sonst durch die Hintertür wieder herein.
    --}}
    <script nonce="{{ Nonce::value() }}">
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}

        gtag('consent', 'default', {
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied',
            analytics_storage: 'denied',
            functionality_storage: 'denied',
            personalization_storage: 'denied',
            security_storage: 'granted'
        });

        gtag('consent', 'update', { analytics_storage: 'granted' });

        gtag('js', new Date());
        gtag('config', @json(config('analytics.measurement_id')), {
            anonymize_ip: true,
            allow_google_signals: false,
            allow_ad_personalization_signals: false
        });

        (function () {
            var laden = function () {
                var s = document.createElement('script');
                s.async = true;
                s.src = 'https://www.googletagmanager.com/gtag/js?id='
                    + encodeURIComponent(@json(config('analytics.measurement_id')));
                document.head.appendChild(s);
            };

            var spaeter = function () {
                if ('requestIdleCallback' in window) {
                    requestIdleCallback(laden, { timeout: 4000 });
                } else {
                    setTimeout(laden, 1000);
                }
            };

            if (document.readyState === 'complete') {
                spaeter();
            } else {
                window.addEventListener('load', spaeter, { once: true });
            }
        })();
    </script>
@endif
