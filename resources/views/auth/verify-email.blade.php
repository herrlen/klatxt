<x-layouts.app title="adresse bestaetigen">
    <h1 class="page-title">adresse bestaetigen</h1>

    <x-status/>

    <p class="page-intro">
        wir haben eine mail an <strong>{{ auth()->user()->email }}</strong>
        geschickt. bis du den link darin angeklickt hast, kannst du lesen,
        aber nicht schreiben.
    </p>

    <p class="page-intro">
        nichts angekommen? sieh im spam-ordner nach - und wenn sie auch
        dort nicht liegt, schicken wir sie noch einmal.
    </p>

    <div class="form-actions">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit" class="button">mail noch einmal schicken</button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="button button--quiet">abmelden</button>
        </form>
    </div>
</x-layouts.app>
