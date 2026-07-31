{{--
    Die Wortmarke. Monospace, 0.22em Laufweite, "kla" in ink, "txt" in
    dissent. Immer klein.

    Als <span> mit aria-label, damit Screenreader "klatxt" am Stueck lesen
    statt zweimal zu stolpern.
--}}
<span {{ $attributes->merge(['class' => 'wordmark']) }} aria-label="klatxt">
    <span aria-hidden="true">kla</span><span class="wordmark__dissent" aria-hidden="true">txt</span>
</span>
