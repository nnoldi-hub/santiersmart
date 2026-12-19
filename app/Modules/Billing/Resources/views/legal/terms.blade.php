@extends('billing::legal.layout')
@section('title', 'Termeni de utilizare')

@section('content')
    <p>Acești termeni se aplică folosirii aplicației <strong>{{ $legal['app'] }}</strong> ({{ $legal['url'] }}), furnizată de <strong>{{ $legal['operator'] }}</strong>@if ($legal['operator_details']), {{ $legal['operator_details'] }}@endif (numit mai jos „furnizorul”). Prin crearea unui cont, firma și persoana care îl creează acceptă acești termeni.</p>

    <h2>1. Ce este serviciul</h2>
    <p>{{ $legal['app'] }} este o aplicație online pentru aprovizionarea șantierelor: necesar, cereri de ofertă, comenzi către furnizori, confirmări, recepții, facturi și rapoarte. Serviciul se oferă firmelor (persoane juridice sau PFA/II), nu consumatorilor.</p>

    <h2>2. Contul</h2>
    <ul>
        <li>Datele introduse la înscriere trebuie să fie reale. Cine creează contul confirmă că are dreptul să o facă în numele firmei.</li>
        <li>Administratorul firmei decide cine primește acces și cu ce rol. Fiecare utilizator își păstrează parola doar pentru el.</li>
        <li>Anunță-ne imediat la adresa de contact dacă bănuiești că cineva a intrat în cont fără drept.</li>
    </ul>

    <h2>3. Cost</h2>
    @if ($legal['launch'])
        <p>Aplicația este în <strong>programul de lansare</strong>: folosirea este <strong>gratuită {{ $legal['period'] }}</strong> de la înscriere, cu toate funcțiile. Nu se cere card, nu se emit facturi și nu se plătește nimic automat. Înainte de finalul perioadei gratuite te anunțăm pe email ce urmează. Un eventual abonament plătit începe doar dacă îl ceri tu, separat și în scris; contul nu devine singur abonament plătit.</p>
        @if ($legal['tiers'])
            <p><strong>Prețul după perioada gratuită.</strong> Abonamentul e pe firmă, cu utilizatori nelimitați, după numărul de șantiere active (cele suspendate sau finalizate nu se numără):
                @foreach ($legal['tiers'] as $tier){{ $tier['label'] }} – {{ $tier['from'] ? 'de la ' : '' }}{{ number_format($tier['monthly'], 0, ',', '.') }} lei pe lună{{ $tier['annual'] ? ' sau '.number_format($tier['annual'], 0, ',', '.').' lei pe an' : '' }}{{ $loop->last ? '' : '; ' }}@endforeach
                ({{ $legal['vat'] }}).</p>
        @endif
        @if ($legal['offer'])
            <p><strong>Prețul de lansare.</strong> {{ $legal['offer'] }} Promisiunea se aplică firmelor care au primit-o la înscriere (data, textul și grila se păstrează în contul firmei). Abonamentul rămâne opțional.</p>
        @endif
    @else
        <p>După perioada de probă gratuită, folosirea se face pe bază de abonament, plătit pe factură prin transfer bancar, la prețurile afișate pe pagina de prezentare la momentul cererii. Dacă abonamentul nu este plătit, accesul se limitează la pagina „Abonament”; datele rămân păstrate.</p>
    @endif

    <h2>4. Datele tale</h2>
    <ul>
        <li>Datele introduse de firmă (șantiere, furnizori, comenzi, documente etc.) <strong>rămân ale firmei</strong>. Le folosim doar ca să furnizăm serviciul.</li>
        <li>Pentru datele personale din aceste înregistrări (de ex. persoane de contact la furnizori), firma este operatorul de date, iar furnizorul serviciului le prelucrează doar în numele firmei. Detaliile sunt în <a href="{{ route('legal.privacy') }}">Politica de confidențialitate</a>.</li>
        <li>Firma răspunde ca datele introduse să fie obținute și folosite legal.</li>
        <li>La cerere, îți trimitem o copie a datelor firmei. La închiderea contului, datele se șterg cum e descris în Politica de confidențialitate.</li>
    </ul>

    <h2>5. Folosire corectă</h2>
    <p>Nu este permis să folosești serviciul pentru activități ilegale, pentru trimiterea de mesaje nesolicitate (spam), pentru a încerca accesul la datele altor firme sau pentru a afecta funcționarea aplicației. În astfel de cazuri putem suspenda contul.</p>

    <h2>6. Disponibilitate și răspundere</h2>
    <ul>
        <li>Facem tot ce ne stă în putință ca aplicația să funcționeze continuu și facem copii de siguranță zilnice ale bazei de date. Pot exista totuși întreruperi pentru întreținere sau din motive tehnice.</li>
        <li>Funcțiile care citesc automat documente (poze de avize, răspunsuri ale furnizorilor) pot greși. Rezultatul se verifică înainte de aprobare; aplicația nu înlocuiește verificarea făcută de om.</li>
        <li>Serviciul este oferit „așa cum este”. În limita permisă de lege, furnizorul nu răspunde pentru pierderi indirecte (de ex. profit nerealizat, întârzieri pe șantier). @if ($legal['launch'])Pe perioada gratuită, răspunderea totală a furnizorului este limitată la maximul permis de lege pentru un serviciu gratuit.@else Răspunderea totală este limitată la suma plătită pentru serviciu în ultimele 12 luni.@endif</li>
    </ul>

    <h2>7. Închiderea contului</h2>
    <p>Poți cere oricând închiderea contului la adresa de contact. Putem închide un cont cu un preaviz de cel puțin 30 de zile pe email, sau imediat în cazul unei încălcări grave a acestor termeni. Înainte de închidere poți cere o copie a datelor.</p>

    <h2>8. Modificări</h2>
    <p>Putem actualiza acești termeni. Schimbările importante le anunțăm pe email cu cel puțin 15 zile înainte să se aplice. Data ultimei actualizări apare la începutul paginii.</p>

    <h2>9. Legea aplicabilă</h2>
    <p>Acești termeni sunt guvernați de legea română. Încercăm să rezolvăm orice neînțelegere pe cale amiabilă; altfel, competența aparține instanțelor din România.</p>

    <h2>10. Contact</h2>
    <p>{{ $legal['operator'] }}@if ($legal['operator_details']), {{ $legal['operator_details'] }}@endif. @if ($legal['email'])Email: <a href="mailto:{{ $legal['email'] }}">{{ $legal['email'] }}</a>.@endif @if ($legal['phone'])Telefon: {{ $legal['phone'] }}.@endif</p>
@endsection
