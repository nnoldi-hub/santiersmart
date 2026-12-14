@extends('billing::legal.layout')
@section('title', 'Politica de confidențialitate')

@section('content')
    <p>Această politică explică ce date personale prelucrează aplicația <strong>{{ $legal['app'] }}</strong>, de ce și ce drepturi ai, conform Regulamentului (UE) 2016/679 (GDPR). Serviciul este furnizat de <strong>{{ $legal['operator'] }}</strong>@if ($legal['operator_details']), {{ $legal['operator_details'] }}@endif.</p>

    <h2>1. Două situații diferite</h2>
    <ul>
        <li><strong>Datele contului</strong> (cine se înscrie și utilizatorii firmei): pentru acestea, furnizorul serviciului este operator de date.</li>
        <li><strong>Datele introduse de firmă</strong> în aplicație (furnizori și persoanele lor de contact, comenzi, documente, poze de avize, emailuri primite în inboxul aplicației): pentru acestea, <strong>firma este operatorul</strong>, iar furnizorul serviciului le prelucrează doar în numele ei și doar ca să furnizeze serviciul (persoană împuternicită).</li>
    </ul>

    <h2>2. Ce date prelucrăm despre cont</h2>
    <ul>
        <li>Numele, emailul, telefonul (opțional) și rolul fiecărui utilizator; denumirea și CUI-ul firmei.</li>
        <li>Parola, stocată doar criptată ireversibil (nu o putem citi).</li>
        <li>Date tehnice necesare funcționării: data ultimei autentificări, istoricul modificărilor din aplicație (cine a modificat ce și când), abonamentele la notificări pe telefon.</li>
    </ul>

    <h2>3. De ce și pe ce temei</h2>
    <ul>
        <li><strong>Furnizarea serviciului</strong> (cont, autentificare, emailuri de sistem precum comenzi trimise, reamintiri, resetare parolă) – executarea contractului (art. 6 alin. 1 lit. b GDPR).</li>
        <li><strong>Siguranță</strong> (protecție împotriva abuzurilor, copii de siguranță, istoricul modificărilor) – interes legitim (art. 6 alin. 1 lit. f).</li>
        <li><strong>Comunicări despre serviciu</strong> (de ex. finalul perioadei gratuite, schimbări importante) – executarea contractului. Nu trimitem reclame și nu vindem date.</li>
    </ul>

    <h2>4. Cine mai are acces (subcontractori)</h2>
    <ul>
        <li><strong>Găzduirea</strong> aplicației, a bazei de date și a emailului: furnizor de hosting din România (UE).</li>
        @if ($legal['ai'])
            <li><strong>Citirea automată a documentelor</strong>: când folosești „Recepție din poză” sau citirea răspunsurilor furnizorilor, poza sau textul respectiv se trimite către Anthropic (serviciul Claude) doar pentru a extrage datele. Anthropic este în SUA; transferul se face pe baza clauzelor contractuale standard ale Comisiei Europene, iar datele trimise prin API nu sunt folosite pentru antrenarea modelelor.</li>
        @endif
        @if ($legal['ai_gemini'])
            <li><strong>Citirea pozelor de avize</strong>: poza se trimite către Google (serviciul Gemini) doar pentru a extrage datele, pe baza clauzelor contractuale standard ale Comisiei Europene.</li>
        @endif
        <li><strong>Notificările pe telefon</strong>, dacă le pornești: se transmit prin serviciul de notificări al browserului tău (de ex. Google, Apple sau Mozilla), criptate, fără conținutul datelor firmei în clar.</li>
        <li><strong>ANAF (SPV / e-Factura)</strong>, doar dacă firma își conectează SPV-ul: aplicația descarcă facturile primite de firmă, cu autorizarea dată de firmă prin certificatul ei digital. Autorizarea se poate opri oricând din Setări firmă.</li>
        <li>Furnizorii tăi primesc doar ce le trimiți tu din aplicație (comenzi, cereri de ofertă).</li>
    </ul>
    <p>Nu folosim servicii de reclame sau de urmărire (analytics) de la terți.</p>

    <h2>5. Cât timp păstrăm datele</h2>
    <ul>
        <li>Cât timp contul firmei este activ.</li>
        <li>După închiderea contului, datele se șterg în cel mult 30 de zile, iar din copiile de siguranță dispar automat în cel mult {{ $legal['backup_days'] }} de zile după aceea.</li>
        <li>Pot rămâne doar datele pe care legea ne obligă să le păstrăm (de ex. documente contabile, dacă există facturi emise).</li>
    </ul>

    <h2>6. Cookie-uri</h2>
    <p>Folosim doar cookie-uri strict necesare: sesiunea de autentificare și protecția formularelor. Nu folosim cookie-uri de reclame sau de urmărire, de aceea nu afișăm un banner de consimțământ.</p>

    <h2>7. Siguranța datelor</h2>
    <p>Conexiunea este criptată (HTTPS), parolele sunt stocate criptat, fiecare firmă vede doar datele ei, iar accesul în firmă depinde de rolul fiecărui utilizator. Facem copii de siguranță zilnice ale bazei de date; o copie criptată se păstrează și în afara serverului. Administratorul firmei poate descărca oricând toate datele firmei (Setări firmă → „Descarcă toate datele”).</p>

    <h2>8. Drepturile tale</h2>
    <p>Ai dreptul de acces, de rectificare, de ștergere, de restricționare, de portabilitate și de opoziție. Pentru datele introduse de o firmă (de ex. dacă ești persoana de contact a unui furnizor), adresează cererea firmei respective; o vom ajuta să răspundă. Răspundem cererilor în cel mult o lună.</p>
    <p>Ai și dreptul să depui o plângere la Autoritatea Națională de Supraveghere a Prelucrării Datelor cu Caracter Personal (ANSPDCP), <a href="https://www.dataprotection.ro" target="_blank" rel="noopener">www.dataprotection.ro</a>.</p>

    <h2>9. Contact</h2>
    <p>Pentru orice întrebare despre datele personale: @if ($legal['email'])<a href="mailto:{{ $legal['email'] }}">{{ $legal['email'] }}</a>@else adresa de contact afișată pe pagina de prezentare @endif.</p>
@endsection
