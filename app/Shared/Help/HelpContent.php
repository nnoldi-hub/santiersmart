<?php

namespace App\Shared\Help;

/**
 * Conținutul paginii „Ajutor”: ghiduri pas cu pas, pe teme.
 * Fiecare articol: titlu, pași, sfaturi (opțional), link către ecranul respectiv (opțional), roluri pentru care e relevant.
 */
final class HelpContent
{
    /**
     * @return array<int, array{key: string, title: string, icon: string, articles: array<int, array{title: string, steps: array<int, string>, tips?: array<int, string>, route?: string, roles?: array<int, string>}>}>
     */
    public static function sections(): array
    {
        return [
            [
                'key' => 'start',
                'title' => 'Primii pași',
                'icon' => 'home',
                'articles' => [
                    [
                        'title' => 'Ordinea recomandată la început',
                        'steps' => [
                            'Creează șantierul: meniu Șantiere → „Șantier nou”.',
                            'Adaugă furnizorii: Mai mult → Furnizori → „Furnizor nou” (completează și timpul obișnuit de livrare).',
                            'Adaugă materialele: Mai mult → Materiale, manual sau „Import Excel” (de ex. lista de la Dedeman).',
                            'Pe șantier, la „Situație materiale”, adaugă necesarul: ce cantitate trebuie și până când.',
                            'Fă comenzile: manual, din Excel sau direct din necesar („Comandă selecția”).',
                            'La sosirea mărfii: Recepții → recepție manuală sau poză după aviz.',
                        ],
                        'tips' => ['Dashboard-ul îți arată în fiecare zi ce e întârziat și ce trebuie comandat.'],
                        'route' => 'dashboard',
                    ],
                    [
                        'title' => 'Ce înseamnă coloanele din situația materialelor',
                        'steps' => [
                            'Necesar – cât trebuie pe șantier în total (din deviz / lista ta).',
                            'Comandat – cât s-a comandat deja la furnizori.',
                            'Recepționat – cât a ajuns efectiv, din avizele recepționate.',
                            'De comandat – necesar minus comandat. Sub cifră vezi „comandă până la …” (data necesară minus timpul de livrare).',
                            'De recepționat – comandat dar încă nesosit.',
                            'Așteptat – termenul confirmat de furnizor sau data necesară de pe comandă; roșu = risc de întârziere.',
                        ],
                        'route' => 'sites.index',
                    ],
                ],
            ],
            [
                'key' => 'santiere',
                'title' => 'Șantiere și necesar',
                'icon' => 'building',
                'articles' => [
                    [
                        'title' => 'Creez un șantier și aloc șeful de șantier',
                        'steps' => [
                            'Șantiere → „Șantier nou”: denumire, client, adresă de livrare.',
                            'Alege „Responsabil” și bifează „Șefi de șantier cu acces”: ei vor vedea doar șantierele lor și pot face recepții.',
                            'Salvează. Șantierul apare în listă și în meniurile de comenzi și recepții.',
                        ],
                        'route' => 'sites.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Adaug necesarul de materiale (manual sau din Excel)',
                        'steps' => [
                            'Deschide șantierul → tabul „Situație materiale” → „Adaugă în necesar”.',
                            'Alege materialul (cu căutare), cantitatea și data până la care trebuie pe șantier.',
                            'Pentru liste lungi: „Import necesar” → încarci Excel-ul (deviz) → verifici coloanele → „Salvează necesarul”.',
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
                            'Bifează materialele (sau „Bifează tot ce e de comandat”).',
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
                            'Mai mult → Materiale: caută după denumire, cod, categorie; click pe capul de coloană pentru sortare.',
                            '„Material nou”: cod, denumire, UM, categorie, preț de referință, timp de livrare (zile).',
                            '„Export Excel” descarcă lista (cu filtrele aplicate); o poți modifica și reîncărca cu „Import Excel”.',
                        ],
                        'tips' => ['Timpul de livrare pe material are prioritate față de cel al furnizorului la calculul „comandă până la”.'],
                        'route' => 'products.index',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Furnizori și catalogul de coduri',
                        'steps' => [
                            'Mai mult → Furnizori → „Furnizor nou”: denumire, CUI, contact, timp obișnuit de livrare.',
                            'Pe pagina furnizorului vezi „catalogul de echivalențe”: codurile furnizorului legate de materialele tale.',
                            'Catalogul se completează singur când imporți comenzi, confirmări, facturi sau recepționezi avize.',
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
                            'Comenzi → „Comandă nouă”: șantier, furnizor, data.',
                            'Pe fiecare linie caută materialul (scrii câteva litere); UM și prețul de referință se completează singure.',
                            'Completează cantitatea și, dacă e cazul, data necesară pe linie.',
                            '„Salvează ca ciornă” sau „Salvează și marchează trimisă”. Doar comenzile trimise apar la recepție.',
                        ],
                        'route' => 'orders.create',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Import comandă din Excel (ex. liste Dedeman)',
                        'steps' => [
                            'Comenzi → „Import Excel”: alege șantierul, furnizorul și fișierul; aștepți „✓ încărcat” → „Continuă”.',
                            'Pasul 2 – verifici ce conține fiecare coloană (se recunosc automat Denumire / Descriere, Cantitate, UM, Preț).',
                            'Pasul 3 – previzualizare: verde = material găsit, „nou” = se creează, roșu = rând cu problemă.',
                            'Codul scris în fața denumirii, ex. „(6003856) PREZON…”, devine cod de material; titlurile de secțiune devin categorii.',
                        ],
                        'tips' => ['Maparea coloanelor se ține minte pentru următorul import de la același furnizor.'],
                        'route' => 'orders.import',
                        'roles' => ['admin', 'aprovizionare'],
                    ],
                    [
                        'title' => 'Export comandă PDF / Excel pentru furnizor',
                        'steps' => [
                            'Deschide comanda → butonul „Export”.',
                            'PDF – document de trimis furnizorului (date firmă, adresă de livrare, linii, total).',
                            'Excel – aceeași listă, ca tabel.',
                        ],
                        'route' => 'orders.index',
                    ],
                    [
                        'title' => 'Confirmarea furnizorului (termene, cantități)',
                        'steps' => [
                            'Pe comandă: „Confirmare furnizor” → completezi manual termenul și cantitatea confirmată pe linii,',
                            'sau alegi importul din fișier → încarci Excel-ul primit de la furnizor.',
                            'Dacă termenul confirmat e după data necesară, linia apare ca risc pe dashboard.',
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
                            'O comandă marcată „din aviz” a fost creată automat la o recepție de marfă fără comandă.',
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
                        'title' => 'Recepție manuală după aviz',
                        'steps' => [
                            'Recepții → „Recepție manuală”: șantier, furnizor, număr aviz, data.',
                            'Apar liniile rămase de livrat din comenzile acelui furnizor; treci cantitatea primită pe fiecare („= rest” completează tot restul).',
                            'Opțional: fotografiezi avizul și scrii observații (deteriorări, lipsuri).',
                            '„Confirmă recepția”. Situația comenzii și a șantierului se actualizează imediat.',
                        ],
                        'tips' => ['Ce lipsește (ex. „LIPSĂ” pe aviz) lași 0 – rămâne „de recepționat” și apare la întârzieri.'],
                        'route' => 'deliveries.index',
                    ],
                    [
                        'title' => 'Recepție din poza avizului',
                        'steps' => [
                            'Recepții → „Recepție din poză” (pe telefon se deschide camera).',
                            'Poza se salvează ca ciornă; dacă citirea automată (OCR) e activă, cantitățile vin precompletate.',
                            'Verifici cu marfa descărcată, corectezi, apoi „Confirm recepția”.',
                            'Fără semnal? Poza rămâne în telefon și se trimite singură când revine internetul.',
                        ],
                        'route' => 'deliveries.capture',
                    ],
                    [
                        'title' => 'Marfă venită fără comandă în aplicație',
                        'steps' => [
                            'La recepție alegi furnizorul (apar toți furnizorii activi).',
                            'La „Marfă fără comandă” → „Adaugă”; în câmpul de denumire cauți materialul (întâi cele comandate la acel furnizor) sau scrii unul nou.',
                            'Treci cantitatea și UM pentru fiecare rând.',
                            'La „Confirm recepția” se creează automat o comandă „din aviz” și recepția pe ea, ca situația să rămână corectă.',
                        ],
                        'route' => 'deliveries.index',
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
                            'Etapa se alege pe comandă (câmpul „Etapă / lucrare”), pe necesar și pe bonurile de consum.',
                            'La importul din Excel, secțiunile fișierului (ex. ELECTRICE, SANITARE, CANALIZARE) se potrivesc automat cu etapele.',
                        ],
                        'route' => 'company.settings',
                    ],
                    [
                        'title' => 'Rapoartele disponibile',
                        'steps' => [
                            'Meniu „Rapoarte”: Achiziții pe perioadă (comandat / livrat / facturat pe furnizori, etape, șantiere, luni, categorii).',
                            'Situație șantier pe etape: necesar, comandat, livrat, acoperire și întârzieri pe fiecare etapă, plus materialele.',
                            'Performanță furnizori: % confirmări, % livrări la termen, întârziere medie, livrări în tranșe.',
                            'Consum pe etape (cu modulul de stoc): ce s-a consumat pe fiecare lucrare.',
                            'Alegi perioada (sau „Luna trecută”, „Anul acesta”), șantierul, etapa, furnizorul; butoanele Excel și PDF descarcă raportul.',
                        ],
                        'route' => 'reports.index',
                        'roles' => ['admin', 'aprovizionare', 'contabilitate', 'vizualizare'],
                    ],
                    [
                        'title' => 'Planific etapele unui șantier și raportul lunar pe email',
                        'steps' => [
                            'Rapoarte → „Situație șantier pe etape” → alegi șantierul → „Planificare etape”: perioadă și buget pe fiecare etapă.',
                            'În prima zi a fiecărei luni, administratorii primesc pe email raportul lunii trecute (PDF atașat).',
                            'Emailul se oprește din „Profilul meu” (același comutator ca emailul zilnic).',
                        ],
                        'route' => 'reports.index',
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
                            'Alege data, lucrarea (ex. Acoperiș, Electrică, Canalizare) și, opțional, zona.',
                            'Completează cantitatea la materialele folosite („= tot” pune tot stocul) → „Salvează documentul”.',
                            'Stocul scade imediat. Un bon greșit îl anulezi din „Ultimele mișcări de stoc” și cantitățile revin.',
                        ],
                        'tips' => ['Meniul „Stoc și consum” arată toate bonurile, cu filtre pe șantier, lucrare și perioadă, plus export Excel.'],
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
                'key' => 'facturi',
                'title' => 'Facturi XML',
                'icon' => 'document',
                'articles' => [
                    [
                        'title' => 'Verific factura față de ce s-a livrat',
                        'steps' => [
                            'Descarcă factura XML (sau arhiva ZIP) din SPV / e-Factura.',
                            'Facturi → „Încarcă facturi XML” → alegi unul sau mai multe fișiere.',
                            'Pe fiecare linie vezi: facturat · comandat · recepționat · verificare.',
                            'Diferențele apar marcate: facturat mai mult decât s-a primit, preț diferit, facturat înainte de livrare.',
                            'Un rând nerecunoscut îl asociezi manual cu linia de comandă; asocierea se ține minte.',
                        ],
                        'route' => 'invoices.index',
                        'roles' => ['admin', 'aprovizionare', 'contabilitate'],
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
                            'Tipuri: De comandat (până când), Livrări așteptate, Necesar pe șantier, Mementouri; le pornești/oprești din buline.',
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
                            'Fiecare situație nouă apare o singură dată la clopoțelul din meniu.',
                            'Emailul zilnic cu rezumatul se poate opri din „Profilul meu”.',
                        ],
                        'route' => 'notifications.index',
                    ],
                ],
            ],
            [
                'key' => 'utilizatori',
                'title' => 'Utilizatori și roluri',
                'icon' => 'users',
                'articles' => [
                    [
                        'title' => 'Invit un coleg',
                        'steps' => [
                            'Mai mult → Utilizatori → „Invită utilizator”: nume, email, rol.',
                            'Colegul primește un email cu link de activare și își alege parola.',
                            'Pentru șeful de șantier: editează șantierul și bifează-l la „Șefi de șantier cu acces”.',
                            'Când colegul își activează contul, administratorii primesc anunț la clopoțel și pe email.',
                        ],
                        'route' => 'users.index',
                        'roles' => ['admin'],
                    ],
                    [
                        'title' => 'Ce poate face fiecare rol',
                        'steps' => [
                            'Administrator firmă – tot, inclusiv utilizatori, setări firmă și jurnalul de modificări.',
                            'Aprovizionare – șantiere, necesar, comenzi, importuri, furnizori, materiale, facturi, recepții.',
                            'Șef de șantier – vede doar șantierele lui și face recepții (manual sau din poză).',
                            'Contabilitate – vede comenzile și situațiile, verifică facturile XML.',
                            'Vizualizare – doar consultă situațiile.',
                        ],
                        'route' => 'users.index',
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
                            'Aplicația se deschide apoi ca o aplicație obișnuită, pe tot ecranul.',
                        ],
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
                            'Apasă OK (pagina se reîncarcă) și încearcă din nou.',
                            'Verifică să fii pe https:// (lacăt în bara de adresă, nu „Not secure”).',
                            'Dacă persistă: lacătul din bara de adresă → Setări site → Șterge datele, apoi autentifică-te din nou.',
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
                        'title' => 'Fișierul nu se încarcă / butonul „Continuă” nu merge',
                        'steps' => [
                            'Așteaptă bara de progres și mesajul „✓ încărcat” înainte de „Continuă”.',
                            'Verifică tipul fișierului: Excel (.xlsx, .xls, .csv) la importuri, .xml / .zip la facturi, poză sau PDF la avize.',
                            'Reîncarcă pagina cu Ctrl+Shift+R (pe telefon: închide și redeschide aplicația).',
                        ],
                    ],
                    [
                        'title' => 'Am greșit o cantitate la recepție',
                        'steps' => [
                            'Deschide recepția din Recepții → „Șterge recepția” (cantitățile redevin „de livrat”), apoi o faci din nou corect.',
                            'Orice modificare rămâne în jurnalul de modificări (vizibil pentru administrator).',
                        ],
                    ],
                ],
            ],
        ];
    }
}
