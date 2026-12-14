<?php

namespace App\Shared\Help;

/**
 * Conținutul paginii „Ajutor”: ghiduri pas cu pas, pe teme.
 * Fiecare articol: titlu, pași, sfaturi (opțional), link către ecranul respectiv (opțional), roluri pentru care e relevant.
 * Textele butoanelor sunt scrise exact ca în aplicație.
 */
final class HelpContent
{
    /**
     * @return array<int, array{key: string, title: string, icon: string, articles: array<int, array{title: string, steps: array<int, string>, tips?: array<int, string>, route?: string, roles?: array<int, string>}>}>
     */
    public static function sections(): array
    {
        $keep = fn (array $item) => match ($item['only'] ?? null) {
            null => true,
            'inbox' => (bool) config('sitesupply.inbox.enabled'),
            'spv' => \App\Modules\Invoices\Spv\SpvClient::configured(),
            'managed' => \App\Modules\Billing\Support\Billing::managed(app(\App\Shared\Tenancy\CurrentTenant::class)->get()),
            // ghidul „primele 15 minute”: firmele înscrise singure și firmele încă fără recepții
            'new' => \App\Modules\Billing\Support\Billing::managed(app(\App\Shared\Tenancy\CurrentTenant::class)->get())
                || ! \App\Modules\Deliveries\Models\DeliveryNote::query()->exists(),
            default => true,
        };

        return collect(self::all())->filter($keep)
            ->map(fn (array $s) => ['articles' => array_values(array_filter($s['articles'], $keep))] + $s)
            ->filter(fn (array $s) => $s['articles'] !== [])
            ->values()->all();
    }

    /** Toate articolele, nefiltrate (cheia „only” = condiția de afișare). */
    public static function all(): array
    {
        return [
            [
                'key' => 'start',
                'title' => 'Primii pași',
                'icon' => 'home',
                'articles' => [
                    [
                        'title' => 'Primele 15 minute: de la cont nou la prima comandă',
                        'only' => 'new',
                        'steps' => [
                            'Șantiere → „Șantier nou”: denumire și adresă. Te treci la „Responsabili aprovizionare” (sau colegul care comandă).',
                            'Furnizori → „Furnizor nou”: denumire, email (acolo pleacă comenzile) și CUI. Adaugă 2–3 cu care lucrezi des.',
                            'Materiale: dacă ai pornit cu catalogul de bază, ai deja materialele uzuale. Le corectezi sau adaugi pe ale tale oricând.',
                            'Comenzi → „Import comandă Excel”: alegi șantierul, furnizorul și fișierul tău Excel; verifici coloanele, apoi „Creează comanda”. Sau „Comandă nouă” și scrii liniile.',
                            'Pe comandă → „Trimite furnizorului”: pleacă pe email cu PDF și o fișă Excel pe care furnizorul o completează cu termene și prețuri.',
                            'Când vine marfa: Recepții → „Recepție din poză”, fotografiezi avizul; verifici cantitățile și salvezi. Pe șantier vezi imediat ce a venit și ce mai lipsește.',
                        ],
                        'tips' => [
                            'Dashboard-ul îți arată „Primii pași” bifați pe măsură ce îi faci.',
                            'Invită colegii din „Utilizatori”: șefii de șantier pot face recepțiile de pe telefon.',
                        ],
                        'route' => 'dashboard',
                    ],
                    [
                        'title' => \App\Modules\Billing\Support\Billing::launch() ? 'Programul de lansare: ce înseamnă „gratuit 6 luni”' : 'Abonament și perioada de probă',
                        'only' => 'managed',
                        'steps' => \App\Modules\Billing\Support\Billing::launch() ? [
                            'Firma ta e în programul de lansare: folosești gratuit toate funcțiile, pe perioada afișată în meniu la „Abonament”.',
                            'Nu se cere card, nu se emit facturi și nu se plătește nimic automat.',
                            'Înainte de finalul perioadei gratuite primești un email cu ce urmează; decizi atunci dacă rămâi.',
                            'Contul nu se blochează la finalul perioadei gratuite; datele rămân păstrate.',
                        ] : [
                            'O firmă nouă se înscrie din pagina de prezentare („Încearcă gratuit”) și primește o perioadă de probă cu toate funcțiile.',
                            'În meniu, „Abonament” arată câte zile mai are proba; administratorul firmei cere abonamentul (plan, lunar / anual, date de facturare).',
                            'Plata se face pe factură, prin transfer bancar; după plată abonamentul se activează și nu se pierde nimic.',
                            'Dacă proba sau abonamentul expiră, se vede doar pagina „Abonament”; datele rămân păstrate.',
                        ],
                        'route' => 'subscription.index',
                    ],
                    [
                        'title' => 'Ordinea recomandată la început',
                        'steps' => [
                            'Creează șantierul: meniu Șantiere → „Șantier nou”.',
                            'Adaugă furnizorii: Mai mult → Furnizori → „Furnizor nou”, cu CUI și timpul obișnuit de livrare (CUI-ul ajută la recunoașterea automată a avizelor).',
                            'Adaugă materialele: Mai mult → Materiale → „Material nou” sau „Import materiale” din Excel.',
                            'Pe șantier, tabul „Situație materiale” → „Adaugă în necesar”: ce cantitate trebuie, până când și pentru ce etapă.',
                            'Fă comenzile: manual, din Excel (ex. lista de la Dedeman) sau direct din necesar („Comandă selecția”).',
                            'La sosirea mărfii: Recepții → „Recepție din poză” (fotografiezi avizul) sau „Recepție manuală”.',
                        ],
                        'tips' => ['Dashboard-ul arată în fiecare zi ce e întârziat, ce e în risc și ce trebuie comandat.'],
                        'route' => 'dashboard',
                    ],
                    [
                        'title' => 'Ce înseamnă coloanele din situația materialelor',
                        'steps' => [
                            'Necesar – cât trebuie pe șantier în total (din deviz / lista ta).',
                            'Comandat – cât s-a comandat deja la furnizori.',
                            'Recepționat – cât a ajuns efectiv, din avizele recepționate.',
                            'De comandat – necesar minus comandat; sub cifră vezi „comandă până la …” (data necesară minus timpul de livrare), roșu dacă a trecut.',
                            'De recepționat – comandat, dar încă nesosit.',
                            'Așteptat – termenul confirmat de furnizor sau data necesară de pe comandă; roșu = risc de întârziere.',
                        ],
                        'route' => 'sites.index',
                    ],
                    [
                        'title' => 'Ce văd pe dashboard',
                        'steps' => [
                            'Cifrele de sus: comenzi deschise, comenzi livrate integral, întârzieri și valoarea mărfii încă nelivrate.',
                            '„Livrări întârziate” – linii cu termenul depășit și rest de livrat (roșu de la 5 zile).',
                            '„Riscuri de întârziere” – termenul confirmat de furnizor e după data necesară pe șantier.',
                            '„De făcut în aprovizionare” – ce trebuie comandat, ce livrări vin, mementouri.',
                            'Costuri: cât s-a comandat și cât s-a recepționat luna aceasta (fără TVA), cu ultimele 6 luni în grafic; „Economii negociate” = cât ai plătit sub media ofertelor primite prin cererile de ofertă.',
                            '„Starea șantierelor” – scorul fiecărui șantier: 85–100% sănătos (verde), 65–84% atenție (galben), sub 65% risc (roșu). Pe pagina șantierului apasă pe scor ca să vezi de ce.',
                            '„Furnizori cu întârzieri” – cine are cele mai multe linii întârziate sau cu termenul confirmat depășit.',
                        ],
                        'tips' => ['Scorul scade pentru: materiale întârziate (−10), în risc (−5), necomandate la timp (−6), comenzi neconfirmate de peste 2 zile (−4), recepții fără factură de peste 30 de zile (−3, doar dacă încarci facturi).'],
                        'route' => 'dashboard',
                    ],
                ],
            ],
            [
                'key' => 'santiere',
                'title' => 'Șantiere și necesar',
                'icon' => 'building',
                'articles' => [
                    [
                        'title' => 'Creez un șantier și aloc șefii de șantier',
                        'steps' => [
                            'Șantiere → „Șantier nou”: denumire, beneficiar, adresă de livrare.',
                            'Alege „Responsabil șantier (șef de lucrări)” și bifează „Șefi de șantier cu acces”: ei văd doar șantierele lor și pot face recepții.',
                            'Bifează „Responsabili aprovizionare” (cel mult 2): doar ei (și administratorul) văd comenzile, recepțiile și facturile acestui șantier. Dacă îl creezi tu de la aprovizionare, devine automat al tău.',
                            'Salvează. Șantierul apare la comenzi, recepții și rapoarte.',
                        ],
                        'tips' => ['Un șantier nu se șterge; îl treci pe „Suspendat” sau „Finalizat”, iar istoricul rămâne.'],
                        'route' => 'sites.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Adaug necesarul de materiale (manual sau din Excel)',
                        'steps' => [
                            'Deschide șantierul → tabul „Situație materiale” → „Adaugă în necesar”.',
                            'Alege materialul (cu căutare), cantitatea, data până la care trebuie pe șantier și etapa / lucrarea.',
                            'Pentru liste lungi: „Import necesar” → încarci Excel-ul (deviz) → verifici coloanele → salvezi.',
                            'La un import nou alegi „Înlocuiește cantitățile” (deviz actualizat) sau „Adaugă la necesar” (lucrări suplimentare).',
                        ],
                        'tips' => ['Data necesară e importantă: din ea se calculează „comandă până la” și atenționările.'],
                        'route' => 'sites.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Comand direct din necesar',
                        'steps' => [
                            'Pe șantier, filtrează „De comandat”.',
                            'Bifează materialele sau apasă „Bifează tot ce e de comandat”.',
                            '„Comandă selecția” → formularul de comandă vine completat cu cantitățile rămase și data necesară.',
                            'Alege furnizorul, verifică prețurile și salvează.',
                        ],
                        'route' => 'sites.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                ],
            ],
            [
                'key' => 'materiale',
                'title' => 'Materiale și furnizori',
                'icon' => 'cube',
                'articles' => [
                    [
                        'title' => 'Baza de date de materiale',
                        'steps' => [
                            'Mai mult → Materiale: caută după denumire, cod sau categorie; click pe capul de coloană pentru sortare.',
                            '„Material nou”: cod, denumire, UM, categorie, preț de referință, „Timp de livrare (zile)”.',
                            '„Duplică” creează rapid un material asemănător.',
                            '„Conversii de unități” în fișa materialului: ex. 1 palet = 40 saci, 1 sac = 40 kg. La recepție, dacă avizul vine în paleți și comanda e în saci, cantitatea se convertește singură. Tona ↔ kg și mc ↔ litri se știu deja.',
                            '„Export Excel” descarcă lista (cu filtrele aplicate); o poți modifica și reîncărca cu „Import materiale”.',
                        ],
                        'tips' => [
                            'Materialele se creează și singure la importul comenzilor sau la recepția mărfii fără comandă, cu codul furnizorului.',
                            'Timpul de livrare pe material are prioritate față de cel al furnizorului la calculul „comandă până la”.',
                        ],
                        'route' => 'products.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Date de la ANAF: completare după CUI și furnizori inactivi',
                        'steps' => [
                            'La Furnizor nou (sau Setări firmă) scrii CUI-ul și apeși „Completează de la ANAF”: se completează denumirea, adresa și nr. Registrul Comerțului.',
                            'Verifică datele și apasă „Salvează”.',
                            'Furnizorii cu CUI se verifică automat la ANAF o dată pe săptămână. Dacă unul e declarat inactiv sau radiat, apare un semn roșu în lista de furnizori și pe comenzile deschise, iar administratorul primește un email.',
                            '„Neplătitor TVA” (galben) înseamnă că facturile lui nu ar trebui să aibă TVA.',
                        ],
                        'tips' => ['TVA-ul de pe facturile unui furnizor inactiv fiscal poate să nu fie deductibil – întreabă contabilul înainte de a comanda.'],
                        'route' => 'suppliers.index',
                    ],
                    [
                        'title' => 'Furnizori și catalogul de coduri',
                        'steps' => [
                            'Mai mult → Furnizori → „Furnizor nou”: denumire, CUI, contact, „Timp de livrare obișnuit (zile)”.',
                            'Pe pagina furnizorului, „Catalog” arată codurile furnizorului legate de materialele tale; „Echivalență nouă” adaugă una manual.',
                            'Catalogul se completează singur la importul comenzilor, confirmărilor, facturilor și la recepția avizelor.',
                        ],
                        'route' => 'suppliers.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                ],
            ],
            [
                'key' => 'comenzi',
                'title' => 'Comenzi',
                'icon' => 'document',
                'articles' => [
                    [
                        'title' => 'Fac o comandă nouă',
                        'steps' => [
                            'Comenzi → „Comandă nouă”: șantier, furnizor, data și „Etapă / lucrare” (opțional).',
                            'Pe fiecare linie caută materialul (scrii câteva litere); UM și prețul se completează singure: ultimul preț plătit la acest furnizor, apoi la oricare furnizor, altfel prețul de referință.',
                            'Completează cantitatea și, dacă e cazul, data necesară pe linie.',
                            '„Salvează ca ciornă” sau „Salvează și marchează trimisă”. Doar comenzile trimise apar la recepție.',
                        ],
                        'tips' => ['Liniile fără preț sunt semnalate sub listă: fără preț, rapoartele de valoare nu sunt complete. Dacă rămân fără preț, se completează automat când vine factura XML.'],
                        'route' => 'orders.create',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Import comandă din Excel (ex. liste Dedeman)',
                        'steps' => [
                            'Comenzi → „Import Excel”: alege șantierul, furnizorul și fișierul; aștepți „✓ încărcat” → „Continuă”.',
                            'Pasul „Coloane” – verifici ce conține fiecare coloană (Denumire / Descriere, Cantitate, UM, Preț se recunosc automat).',
                            'Pasul „Verificare” – verde = material găsit, „nou” = se creează, roșu = rând cu problemă.',
                            'Codul scris în fața denumirii, ex. „(6003856) PREZON…”, devine cod de material; titlurile de secțiune (ELECTRICE, SANITARE, CANALIZARE) devin categorii și etape.',
                        ],
                        'tips' => ['Maparea coloanelor se ține minte pentru următorul import de la același furnizor; prețurile din fișier devin prețuri de referință.'],
                        'route' => 'orders.import',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Trimit comanda furnizorului pe email',
                        'steps' => [
                            'Deschide comanda → „Trimite furnizorului”.',
                            'Adresa furnizorului e precompletată (dacă o are în fișă); poți adăuga CC, schimba subiectul și mesajul.',
                            '„Trimite” – pleacă emailul cu comanda PDF atașată; o ciornă devine automat „Trimisă”.',
                            'Sub antetul comenzii apare când și cui a fost trimisă; „Retrimite furnizorului” o trimite din nou.',
                        ],
                        'tips' => [
                            'Dacă furnizorul nu avea email în fișă, adresa folosită se salvează pentru data viitoare.',
                            'Bifa „Atașează și fișa Excel de confirmare” (implicit pornită): furnizorul completează în coloanele galbene cantitatea, prețul și termenul și trimite fișierul înapoi. La Confirmare furnizor → Import Excel (sau automat, prin inbox) se preia exact, linie cu linie, iar prețurile trec pe comandă.',
                            'Când inboxul automat e pornit, răspunsul furnizorului (confirmare Excel, aviz, factură) ajunge direct în aplicație, la „Inbox”.',
                        ],
                        'route' => 'orders.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Reamintiri pentru comenzile neconfirmate',
                        'steps' => [
                            'Setări firmă → „Reamintiri de confirmare”: după câte zile și de câte ori.',
                            'În fiecare dimineață, comenzile trimise fără nicio confirmare apar la clopoțel: „Neconfirmată: comanda …”.',
                            'Dacă bifezi „Trimite automat email de reamintire furnizorului”, furnizorul primește și un email cu comanda atașată din nou.',
                        ],
                        'tips' => [
                            'Reamintirile se opresc singure după ce înregistrezi confirmarea furnizorului (măcar o linie confirmată).',
                            'Furnizorul a răspuns scris liber („ciment 50 lei, livrare imediată”)? Dacă răspunde la emailul comenzii și inboxul e pornit, răspunsul e citit automat și primești la clopoțel „Răspuns de la … – verifică”. Sau: Confirmare furnizor → „Lipește răspunsul scris” (merge și pentru WhatsApp / SMS). Verifici propunerea pe fiecare linie, corectezi și apeși „Aplică”.',
                        ],
                        'route' => 'company.settings',
                        'roles' => ['admin'],
                    ],
                    [
                        'title' => 'Export comandă PDF / Excel pentru furnizor',
                        'steps' => [
                            'Deschide comanda → butonul „Export”.',
                            'PDF – document de trimis furnizorului (date firmă, adresă de livrare, linii, total).',
                            'Excel – aceeași listă, ca tabel.',
                            'După ce o trimiți furnizorului, apasă „Marchează trimisă” (dacă era ciornă).',
                        ],
                        'route' => 'orders.index',
                    ],
                    [
                        'title' => 'Confirmarea furnizorului (termene, cantități)',
                        'steps' => [
                            'Pe comandă: „Confirmare furnizor” → completezi manual termenul și cantitatea confirmată pe linii → „Salvează confirmarea”,',
                            'sau alegi importul din fișier și încarci Excel-ul primit de la furnizor.',
                            'Dacă termenul confirmat e după data necesară, linia apare la „Riscuri de întârziere” pe dashboard.',
                        ],
                        'route' => 'orders.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Ce înseamnă statusurile comenzii',
                        'steps' => [
                            'Ciornă – încă nu e trimisă; nu apare la recepție.',
                            'Trimisă – așteaptă livrarea.',
                            'Parțial livrată – a venit o parte.',
                            'Livrată integral – tot ce s-a comandat a ajuns.',
                            'Anulată.',
                            'O comandă marcată „din aviz” a fost creată automat la recepția unei mărfi fără comandă.',
                        ],
                        'route' => 'orders.index',
                    ],
                ],
            ],
            [
                'key' => 'receptii',
                'title' => 'Recepție marfă',
                'icon' => 'truck',
                'articles' => [
                    [
                        'title' => 'Recepție din poza avizului (citire automată)',
                        'steps' => [
                            'Recepții → „Recepție din poză” → alegi șantierul → „Fotografiază” (pe telefon se deschide camera).',
                            'În câteva secunde avizul e citit automat: furnizorul (după CUI / nume), numărul, data și rândurile cu cantitățile.',
                            'Cantitatea luată e cea primită efectiv: corecturile scrise de mână și rândurile marcate „LIPSĂ” (cantitate 0) sunt înțelese.',
                            'Rândurile corectate de mână sau greu lizibile apar marcate pentru verificare; compară cu marfa descărcată.',
                            '„Confirm recepția”. Nimic nu se înregistrează până nu confirmi.',
                        ],
                        'tips' => [
                            'Fotografiază avizul întreg, drept, cu lumină bună. Pe iPhone: Setări → Cameră → Formate → „Cel mai compatibil”.',
                            'Fără semnal? Poza rămâne în telefon și se trimite singură când revine internetul.',
                            'Dacă citirea dă eroare, apasă „Încearcă din nou” sau completează manual.',
                        ],
                        'route' => 'deliveries.capture',
                    ],
                    [
                        'title' => 'Recepție manuală după aviz',
                        'steps' => [
                            'Recepții → „Recepție manuală”: șantier, furnizor, număr aviz, data.',
                            'Apar liniile rămase de livrat din comenzile acelui furnizor; treci cantitatea primită („= rest” pune tot restul).',
                            'Opțional: atașezi poza avizului și scrii observații (deteriorări, lipsuri).',
                            '„Confirm recepția”. Situația comenzii și a șantierului se actualizează imediat.',
                        ],
                        'tips' => ['Ce lipsește (ex. „LIPSĂ” pe aviz) lași 0 – rămâne „de recepționat” și apare la întârzieri.'],
                        'route' => 'deliveries.index',
                    ],
                    [
                        'title' => 'Marfă venită fără comandă în aplicație',
                        'steps' => [
                            'La recepție apar toți furnizorii activi (întâi cei cu comenzi pe șantier).',
                            'La avizele fotografiate, rândurile fără comandă intră singure la „Marfă fără comandă”, cu materialul din catalog găsit după cod.',
                            'Manual: „Adaugă” → în câmpul de denumire cauți materialul (întâi cele comandate la acel furnizor) sau scrii unul nou; treci cantitatea și UM.',
                            '„Preia rândurile nerecunoscute” mută la „Marfă fără comandă” rândurile citite care nu s-au potrivit.',
                            'La „Confirm recepția” se creează automat o comandă „din aviz” și recepția pe ea, ca situația să rămână corectă.',
                        ],
                        'route' => 'deliveries.index',
                    ],
                    [
                        'title' => 'Am greșit o cantitate la recepție',
                        'steps' => [
                            'Recepții → deschizi recepția → „Șterge recepția” (cantitățile redevin „de livrat”).',
                            'Faci din nou recepția, corect.',
                            'Orice modificare rămâne în jurnalul de modificări (vizibil pentru administrator).',
                        ],
                        'route' => 'deliveries.index',
                    ],
                ],
            ],
            [
                'key' => 'facturi',
                'title' => 'Facturi XML',
                'icon' => 'document',
                'articles' => [
                    [
                        'title' => 'Facturile vin singure din SPV (e-Factura)',
                        'only' => 'spv',
                        'roles' => ['admin'],
                        'steps' => [
                            'Setări firmă → „e-Factura (SPV)” → „Conectează SPV”. Ai nevoie de certificatul digital al firmei (al administratorului sau al contabilului), pe calculatorul de pe care te conectezi.',
                            'ANAF îți cere certificatul și te trimite înapoi în aplicație. Facturile primite în ultimele 60 de zile se preiau imediat.',
                            'De atunci, de două ori pe zi, facturile noi intră singure și se verifică față de comenzi și recepții, ca cele încărcate de mână.',
                            'Autorizarea ține un an. Cu două săptămâni înainte de expirare primești un email: apeși „Reconectează” și alegi din nou certificatul.',
                        ],
                        'tips' => ['„Preia acum” aduce imediat facturile noi, fără să aștepți preluarea automată.'],
                        'route' => 'company.settings',
                    ],
                    [
                        'title' => 'Verific factura față de ce s-a livrat',
                        'steps' => [
                            'Descarcă factura XML (sau arhiva ZIP) din SPV / e-Factura.',
                            'Facturi → „Încarcă facturi XML” → alegi unul sau mai multe fișiere.',
                            'Pe fiecare linie vezi: facturat · comandat · recepționat · verificare.',
                            'Diferențele sunt marcate: facturat mai mult decât s-a primit, preț diferit, facturat înainte de livrare.',
                            'Un rând nerecunoscut îl asociezi manual cu linia de comandă; asocierea se ține minte.',
                        ],
                        'route' => 'invoices.index',
                        'roles' => ['admin', 'aprovizionare', 'contabilitate'],
                    ],
                ],
            ],
            [
                'key' => 'oferte',
                'title' => 'Cereri de ofertă (modul opțional)',
                'icon' => 'clipboard',
                'articles' => [
                    [
                        'title' => 'Cer prețuri la mai mulți furnizori',
                        'steps' => [
                            'Modulul se pornește din Setări firmă → Module → „Cereri de ofertă”.',
                            'Pe șantier, tab-ul de materiale: bifezi ce e de comandat → „Solicită ofertă” (sau Oferte → „Cerere nouă”).',
                            'Verifici cantitățile, termenul de răspuns, un mesaj opțional și bifezi furnizorii (emailul se completează din fișa lor).',
                            '„Trimite cererea”: fiecare furnizor primește pe email un link doar al lui, fără cont.',
                            'Furnizorul completează prețul (fără TVA) și termenul pe fiecare linie, transportul și valabilitatea; poate reveni să modifice cât timp cererea e deschisă.',
                        ],
                        'tips' => [
                            'La fiecare ofertă primită vine atenționare la clopoțel.',
                            'Furnizor fără email: „Copiază linkul” din pagina cererii și trimite-l pe WhatsApp sau SMS.',
                            '„Reamintește” retrimite emailul celor care n-au răspuns; automat, cu o zi înainte de termen, cei care n-au răspuns primesc o reamintire, iar după termen ești anunțat câți au răspuns.',
                            '„WhatsApp” deschide WhatsApp cu mesajul și linkul gata scrise (pe numărul furnizorului din fișă, dacă îl are).',
                            'Pentru multe linii, furnizorul poate completa fișa Excel atașată la email (sau descărcată de pe pagina ofertei) și s-o încarce pe pagină ori s-o trimită înapoi pe email.',
                        ],
                        'route' => 'quotes.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Compar ofertele și fac comenzile',
                        'steps' => [
                            'În pagina cererii, tabelul are câte o coloană pe furnizor: verde = cel mai mic preț pe linie, „cel mai rapid” = cel mai scurt termen; jos, totalul cu transport.',
                            'Alegi câștigătorul pe fiecare linie, sau „Cel mai ieftin pe fiecare linie”, sau „Tot de la el” sub un furnizor.',
                            '„Acceptă și creează comenzile”: câte o comandă (ciornă) pe fiecare furnizor ales, cu prețurile din ofertă.',
                            'Verifici ciornele și le trimiți cu „Trimite furnizorului”, ca de obicei.',
                        ],
                        'tips' => [
                            'Bifa „email de mulțumire” anunță politicos furnizorii care au ofertat dar n-au câștigat nimic.',
                            'Sub fiecare material vezi „ultimul plătit”: prețul de pe ultima comandă, cu furnizorul și data.',
                            'Istoricul complet al prețurilor (comenzi și oferte) e în fișa materialului: Materiale → Editează.',
                        ],
                        'route' => 'quotes.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                ],
            ],
            [
                'key' => 'inbox',
                'only' => 'inbox',
                'title' => 'Inbox automat (documente pe email)',
                'icon' => 'inbox',
                'articles' => [
                    [
                        'title' => 'Cum funcționează inboxul',
                        'steps' => [
                            'Furnizorii trimit documentele la adresa de aprovizionare (ex. aprovizionare@santiersmart.ro) – sau răspund la emailul cu comanda.',
                            'La câteva minute, aplicația citește emailurile noi și ia atașamentele.',
                            'Facturile XML (e-Factura, inclusiv ZIP) intră direct la „Facturi” și se verifică față de livrări.',
                            'Pozele / PDF-urile de aviz devin ciorne de recepție, dacă în subiect sau în text apare numărul comenzii (ex. CMD-2026-0012); altfel aștepți să alegi șantierul.',
                            'Fișierele Excel așteaptă în „Inbox”: „Confirmare” (la comanda recunoscută sau aleasă) sau „Comandă nouă” (import).',
                        ],
                        'tips' => [
                            'La fiecare email nou primești atenționare la clopoțel.',
                            'Furnizorul se recunoaște după adresa de email (sau domeniul) din fișa lui.',
                            '„Ignoră” ascunde fișierele care nu interesează (oferte, reclame); „Readu” le aduce înapoi.',
                        ],
                        'route' => 'inbox.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                ],
            ],
            [
                'key' => 'planificare',
                'title' => 'Planificare și atenționări',
                'icon' => 'calendar',
                'articles' => [
                    [
                        'title' => 'Calendarul aprovizionării',
                        'steps' => [
                            'Meniu „Planificare”: vizualizare Agendă (întârziate, azi, mâine, săptămâna aceasta) sau Lună.',
                            'Tipuri: De comandat (până când), Livrări așteptate, Necesar pe șantier, Mementouri; le pornești / oprești din buline.',
                            'Click pe un eveniment te duce la șantier sau la comandă.',
                        ],
                        'route' => 'planning.index',
                    ],
                    [
                        'title' => 'Mementouri',
                        'steps' => [
                            '„Memento nou”: ce trebuie făcut, data, pentru cine, șantier, detalii.',
                            'Apare în agendă și în atenționarea de dimineață a persoanei.',
                            '✓ = rezolvat; creionul = editare sau ștergere.',
                        ],
                        'route' => 'planning.index',
                    ],
                    [
                        'title' => 'Atenționările automate (clopoțelul și emailul)',
                        'steps' => [
                            'În fiecare dimineață aplicația verifică: ce trebuie comandat, livrările de azi și mâine, livrările întârziate, mementourile.',
                            'Fiecare situație nouă apare o singură dată la clopoțelul din meniu; „Toate atenționările” arată istoricul.',
                            'Emailul zilnic cu rezumatul se poate opri din „Profilul meu”.',
                        ],
                        'route' => 'notifications.index',
                    ],
                ],
            ],
            [
                'key' => 'rapoarte',
                'title' => 'Rapoarte și etape',
                'icon' => 'chart',
                'articles' => [
                    [
                        'title' => 'Etapele / tipurile de lucrări',
                        'steps' => [
                            'Lista e în Setări firmă → „Etape / tipuri de lucrări” (Fundație, Acoperiș, Instalații electrice, Canalizare, Exterior …). O poți completa, redenumi, ordona sau ascunde.',
                            'Etapa se alege pe comandă („Etapă / lucrare”; liniile o preiau), pe necesar și pe bonurile de consum.',
                            'La importul din Excel, secțiunile fișierului (ex. ELECTRICE, SANITARE, CANALIZARE) se potrivesc automat cu etapele.',
                        ],
                        'route' => 'company.settings',
                    ],
                    [
                        'title' => 'Rapoartele disponibile',
                        'steps' => [
                            'Meniu „Rapoarte” → „Achiziții pe perioadă”: comandat / livrat / facturat pe furnizori, etape, șantiere, luni, categorii.',
                            '„Situație șantier pe etape”: necesar, comandat, livrat, acoperire și întârzieri pe fiecare etapă, plus materialele.',
                            '„Performanță furnizori”: % confirmări, % livrări la termen, întârziere medie, livrări în tranșe.',
                            '„Consum pe etape” (cu modulul de stoc): ce s-a consumat pe fiecare lucrare.',
                            'Alegi perioada (sau „Luna trecută”, „Anul acesta”), șantierul, etapa, furnizorul; butoanele „Excel” și „PDF” descarcă raportul.',
                        ],
                        'tips' => ['Valorile se calculează din prețurile de pe comenzi; liniile fără preț intră cu 0.'],
                        'route' => 'reports.index',
                        'roles' => ['admin', 'aprovizionare', 'contabilitate', 'vizualizare'],
                    ],
                    [
                        'title' => 'Planific etapele unui șantier',
                        'steps' => [
                            'Rapoarte → „Situație șantier pe etape” → alegi șantierul → „Planificare etape”.',
                            'Pentru fiecare etapă: început, sfârșit și (opțional) bugetul de materiale; lasă goale etapele care nu se fac pe șantier.',
                            'Perioada și bugetul apar în raport lângă necesar, comandat și livrat.',
                        ],
                        'route' => 'reports.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Raportul lunar pe email',
                        'steps' => [
                            'În prima zi a fiecărei luni, administratorii primesc pe email raportul lunii trecute (rezumat + PDF atașat: achiziții și furnizori).',
                            'Se oprește din „Profilul meu” (același comutator ca emailul zilnic).',
                        ],
                        'roles' => ['admin'],
                    ],
                ],
            ],
            [
                'key' => 'stoc',
                'title' => 'Stoc, consum și scule (module opționale)',
                'icon' => 'inbox',
                'articles' => [
                    [
                        'title' => 'Pornesc modulele de stoc și scule',
                        'steps' => [
                            'Mai mult → Setări firmă → „Module opționale”.',
                            'Pornești ce vă trebuie: Stoc și consum, Mutare între șantiere, Retur și inventar, Scule și echipamente.',
                            'La oprire datele nu se pierd: reapar când pornești din nou modulul.',
                        ],
                        'route' => 'company.settings',
                        'roles' => ['admin'],
                    ],
                    [
                        'title' => 'Văd ce e pe stoc pe un șantier',
                        'steps' => [
                            'Deschide șantierul → tabul „Stoc”.',
                            'Pe fiecare material: recepționat (din avize), consumat, mutat, retur, inventar și stocul rămas.',
                            'Tot ce se recepționează pe șantier intră automat pe stoc.',
                        ],
                        'route' => 'sites.index',
                    ],
                    [
                        'title' => 'Bon de consum (dau materialele în folosință)',
                        'steps' => [
                            'Șantier → tabul „Stoc” → „Bon de consum”.',
                            'Alege data, „Etapă / lucrare” (ex. Acoperiș, Instalații electrice, Canalizare) și, opțional, zona.',
                            'Completează cantitatea la materialele folosite („= tot” pune tot stocul) → „Salvează documentul”.',
                            'Stocul scade imediat; nu se poate consuma mai mult decât e pe stoc. Un bon greșit îl anulezi din „Ultimele mișcări de stoc”.',
                        ],
                        'tips' => ['Meniul „Stoc și consum” arată toate documentele, cu filtre pe șantier, lucrare și perioadă, plus „Export Excel”.'],
                        'route' => 'sites.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Mut marfă pe alt șantier, retur, inventar',
                        'steps' => [
                            'Mutare: tabul „Stoc” → „Mutare” → alegi șantierul destinație și cantitățile. Marfa iese de aici și intră acolo.',
                            'Retur: „Retur” → alegi furnizorul și cantitățile trimise înapoi.',
                            'Inventar: „Inventar” → scrii cât ai numărat pe teren; diferențele față de aplicație corectează stocul.',
                        ],
                        'route' => 'sites.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Scule și echipamente date în folosință',
                        'steps' => [
                            'Meniu „Scule” → „Sculă nouă”: denumire, cod / nr. inventar, categorie.',
                            '„Dă în folosință”: cine o preia, pe ce șantier, din ce dată.',
                            'Vezi la cine e fiecare sculă și de câte zile; „Returnată” o readuce în depozit, „Mută la altcineva” o trece direct.',
                        ],
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                ],
            ],
            [
                'key' => 'utilizatori',
                'title' => 'Utilizatori și roluri',
                'icon' => 'users',
                'articles' => [
                    [
                        'title' => 'Fiecare om de la aprovizionare cu șantierele lui',
                        'steps' => [
                            'Fiecare șantier are 1–2 „Responsabili aprovizionare” – Șantiere → Editează.',
                            'Cel de la aprovizionare vede doar șantierele lui: comenzile, recepțiile, facturile, necesarul, rapoartele, calendarul și atenționările lor. Nu vede și nu poate modifica ce face colegul.',
                            'Furnizorii și lista de materiale sunt comune (prețurile și codurile învățate folosesc tuturor).',
                            'Documentele nerecunoscute (factură sau email fără număr de comandă) le văd toți de la aprovizionare – le preia cine știe că a comandat.',
                            'Administratorul vede tot; la Comenzi și Șantiere are filtrul „Responsabil”. Pe Dashboard e semnalat dacă un șantier nu are responsabil.',
                        ],
                        'tips' => ['Dacă vreți totuși ca toată aprovizionarea să vadă tot: Setări firmă → „Aprovizionare: cine ce vede”.'],
                        'route' => 'sites.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Las pe cineva în locul meu (concediu, boală)',
                        'steps' => [
                            'Profil → „Înlocuitor când sunt plecat” → „Las pe cineva în locul meu”.',
                            'Alegi colegul și perioada (de la – până la) și, opțional, un mesaj („urmează BCA pe 12”).',
                            'Colegul primește atenționare; în perioada aleasă vede și lucrează și pe șantierele tale (are filtrul „Responsabil” la Comenzi). Tu le vezi în continuare.',
                            'La final accesul se oprește singur; „Oprește” îl încheie mai devreme.',
                        ],
                        'tips' => ['Administratorul poate pune un înlocuitor pentru oricine, din Utilizatori → „Înlocuiri” (de ex. la o îmbolnăvire bruscă).'],
                        'route' => 'profile',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Invit un coleg',
                        'steps' => [
                            'Mai mult → Utilizatori → „Invită utilizator”: nume, email, rol.',
                            'Colegul primește un email cu link de activare și își alege parola.',
                            'Dacă emailul nu ajunge: „Link invitație” → „Copiază” sau „Trimite pe WhatsApp”.',
                            'Pentru șeful de șantier: editează șantierul și bifează-l la „Șefi de șantier cu acces”.',
                        ],
                        'tips' => ['Când colegul își activează contul, administratorii primesc anunț la clopoțel și pe email.'],
                        'route' => 'users.index',
                        'roles' => ['admin'],
                    ],
                    [
                        'title' => 'Schimb emailul, dezactivez sau șterg un utilizator',
                        'steps' => [
                            'Utilizatori → click pe utilizator (Editează).',
                            'Email nou = persoană nouă: contul redevine „Invitat”, parola veche nu mai merge, iar invitația pleacă singură la adresa nouă.',
                            'Debifezi „Activ” ca să-i oprești accesul, păstrându-i contul.',
                            '„Șterge utilizatorul” îl scoate din listă și eliberează emailul; comenzile, recepțiile și jurnalul rămân.',
                        ],
                        'route' => 'users.index',
                        'roles' => ['admin'],
                    ],
                    [
                        'title' => 'Ce poate face fiecare rol',
                        'steps' => [
                            'Administrator firmă – tot, inclusiv utilizatori, setări firmă, module, etape și jurnalul de modificări.',
                            'Aprovizionare – șantiere, necesar, comenzi, importuri, furnizori, materiale, facturi, recepții, stoc, rapoarte.',
                            'Șef de șantier – vede doar șantierele lui și face recepții (manual sau din poză).',
                            'Contabilitate – vede comenzile și situațiile, verifică facturile XML, vede rapoartele.',
                            'Vizualizare – doar consultă situațiile și rapoartele.',
                        ],
                        'route' => 'users.index',
                    ],
                    [
                        'title' => 'Profilul meu',
                        'steps' => [
                            'Meniu „Profilul meu”: nume, telefon, parolă.',
                            '„Email zilnic de aprovizionare” – pornit / oprit (oprește și raportul lunar).',
                            'Administratorii pot porni „Anunță-mă când un coleg se conectează” (la clopoțel).',
                        ],
                        'route' => 'profile',
                    ],
                ],
            ],
            [
                'key' => 'telefon',
                'title' => 'Pe telefon',
                'icon' => 'camera',
                'articles' => [
                    [
                        'title' => 'Instalez aplicația pe telefon',
                        'steps' => [
                            'Deschide https://santiersmart.ro în Chrome (Android) sau Safari (iPhone).',
                            'Android: meniul ⋮ → „Instalează aplicația” / „Adaugă pe ecranul de pornire”.',
                            'iPhone: butonul Partajare → „Adaugă pe ecranul principal”.',
                            'Aplicația se deschide apoi ca o aplicație obișnuită, pe tot ecranul. Meniul complet e la „Mai mult”.',
                        ],
                        'tips' => ['După o actualizare a aplicației, închide-o complet și redeschide-o ca să se încarce noua versiune.'],
                    ],
                    [
                        'title' => 'Scurtături: butonul „+” din bara de jos',
                        'steps' => [
                            'Pe telefon, în mijlocul barei de jos e butonul rotund „+”.',
                            'Îl apeși și alegi ce vrei să faci: Recepție din poză, Import comandă Excel, Comandă nouă, Recepție manuală, Factură XML, Inbox, Planificare.',
                            'Primele patru scurtături apar și sus pe Dashboard, ca plăci mari.',
                            'Pe fiecare pagină, butoanele principale (ex. „Import Excel” și „Comandă nouă” la Comenzi) sunt sub titlu, pe toată lățimea ecranului.',
                        ],
                        'tips' => ['Vezi doar scurtăturile pentru ce ai voie să faci (de ex. șeful de șantier vede recepțiile, nu comenzile).'],
                    ],
                    [
                        'title' => 'Notificări pe telefon',
                        'steps' => [
                            'Profil → „Atenționări” → „Notificări pe acest telefon” → „Activează” și permite notificările.',
                            '„Test” trimite imediat o notificare de probă.',
                            'Primești pe ecran aceleași atenționări ca la clopoțel: ce trebuie comandat, livrări întârziate, emailuri noi în inbox, comenzi neconfirmate.',
                            'Atingi notificarea → se deschide pagina respectivă din aplicație.',
                        ],
                        'tips' => [
                            'Se activează pe fiecare telefon / calculator separat.',
                            'iPhone: întâi adaugă aplicația pe ecranul principal (Partajare → „Adaugă pe ecranul principal”) și deschide-o de acolo – Safari simplu nu primește notificări.',
                        ],
                        'route' => 'profile',
                    ],
                ],
            ],
            [
                'key' => 'probleme',
                'title' => 'Probleme frecvente',
                'icon' => 'warning',
                'articles' => [
                    [
                        'title' => '„This page has expired” / „Pagina a expirat”',
                        'steps' => [
                            'Apasă OK sau „Reîncarcă pagina” și încearcă din nou.',
                            'Verifică să fii pe https:// (lacăt în bara de adresă, nu „Not secure”).',
                            'Dacă persistă: lacătul din bara de adresă → Setări site → Șterge datele, apoi autentifică-te din nou.',
                        ],
                    ],
                    [
                        'title' => '„Pagina nu mai există” (404)',
                        'steps' => [
                            'De obicei pagina a fost ștearsă (ex. o comandă sau o recepție de test).',
                            'Dacă ai deschis-o din calendar sau din clopoțel, reîncarcă pagina: evenimentele șterse dispar.',
                        ],
                    ],
                    [
                        'title' => 'Nu văd furnizorul sau liniile la recepție',
                        'steps' => [
                            'Liniile apar doar din comenzi trimise (nu ciornă) către acel furnizor, pe acel șantier.',
                            'Dacă marfa a venit fără comandă, folosește secțiunea „Marfă fără comandă”.',
                            'Șeful de șantier vede doar șantierele pe care e alocat.',
                        ],
                    ],
                    [
                        'title' => 'Avizul nu s-a citit sau a citit greșit',
                        'steps' => [
                            'Apasă „Încearcă din nou” pe ciornă; dacă tot nu merge, completează manual.',
                            'Furnizorul nu s-a ales singur: trece-i CUI-ul la Furnizori → Editează; la următoarele avize se recunoaște.',
                            'Poza neclară, strâmbă sau tăiată → „Șterge ciorna” și fotografiază din nou avizul întreg.',
                        ],
                    ],
                    [
                        'title' => 'Fișierul nu se încarcă / butonul „Continuă” nu merge',
                        'steps' => [
                            'Așteaptă bara de progres și mesajul „✓ încărcat” înainte de „Continuă”.',
                            'Verifică tipul fișierului: Excel (.xlsx, .xls, .csv) la importuri, .xml / .zip la facturi, poză sau PDF la avize.',
                            'Reîncarcă pagina cu Ctrl+Shift+R (pe telefon: închide și redeschide aplicația).',
                        ],
                    ],
                ],
            ],
        ];
    }
}
