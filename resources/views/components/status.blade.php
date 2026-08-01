{{-- Kurzmeldung nach einer Aktion. Rolle "status" statt "alert": das hier
     unterbricht niemanden, es berichtet nur. --}}
@if (session('status'))
    <p class="notice" role="status">{{ session('status') }}</p>
@endif
