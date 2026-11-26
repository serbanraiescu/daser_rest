# 07. Meniul și paginile publice

## Stare

**Implementat.** Meniul public permite consultarea produselor, ingredientelor, alergenilor și prețurilor. Când `company_settings.enable_ordering` este activ, interfața permite și configurarea produsului, adăugarea în coș și trimiterea comenzii. Informarea generală despre alergeni este disponibilă permanent, inclusiv când comenzile sau afișarea alergenilor specifici sunt dezactivate.

## Rute și acces

| Rută | Nume | Comportament |
| --- | --- | --- |
| `GET /menu` | `menu.index` | `MenuController::index`, meniuri și produse publice |
| `GET /alergeni` | `allergens` | `AllergenController::__invoke`, informarea generală completă |

Codurile QR pot deschide `/menu?table=C3`; componenta meniului citește parametrul `table` și îl păstrează pentru comandă. Deschiderea informării în dialog nu schimbă adresa, masa, meniul selectat, variația produsului, cantitatea sau coșul.

Pagina `/alergeni` folosește layoutul public și este accesibilă direct, inclusiv fără JavaScript. Controllerul ei încarcă setările companiei sau un model gol dacă înregistrarea lipsește; nu încarcă produsele și nu modifică date.

## Date și layout-uri

`MenuController` încarcă meniurile și categoriile active, apoi produsele cu `is_active = true`. Produsele cu `is_available = false` rămân vizibile pentru consultare, însă nu primesc acțiunea de adăugare în coș în carduri.

Setarea `company_settings.public_menu_layout` selectează unul dintre partialele din `resources/views/public/menu/layouts/`:

| Cheie | Partial | Prezentare |
| --- | --- | --- |
| `classic_list` | `classic-list.blade.php` | listă compactă cu imagine mică |
| `app_cards` | `app-cards.blade.php` | carduri cu imagine și acțiuni |
| `image_grid` | `image-grid.blade.php` | carduri cu imagini mari |

Toate trei folosesc aceleași relații și atribute de produs. `display_name` și `display_description` selectează traducerea activă cu fallback la valorile principale. Limbile RO/EN/DE/IT/FR și importul sunt detaliate în [19-meniu-multilingv-si-import-complet.md](19-meniu-multilingv-si-import-complet.md).

## Navigația fixată la derulare

Antetul global are înălțimea de 80px. Bara meniurilor are 72px și se fixează imediat sub antet, la 80px; bara categoriilor se fixează sub ambele, la 152px. Această dispunere păstrează vizibile accesul „Alergeni” și navigația meniului în timpul derulării, fără suprapunere cu antetul.

Linkul către informare este separat de zona meniurilor care se derulează orizontal. Schimbarea meniului activ continuă să folosească starea Alpine existentă, iar categoriile rămân ancore către secțiunile corespunzătoare.

## Informarea generală despre alergeni

Accesul este implementat în:

- bara fixată a meniurilor;
- fiecare produs din toate cele trei layout-uri;
- detaliile produsului, lângă informațiile despre ingrediente/alergeni;
- subsolul comun tuturor paginilor publice.

Toate aceste intrări au destinația reală `/alergeni`. În browserele cu JavaScript și suport pentru `<dialog>`, se deschide în schimb dialogul comun din pagina curentă. Pe mobil, acesta este prezentat ca panou în partea de jos, cu derulare proprie. Sunt disponibile închiderea explicită, Escape și apăsarea fundalului; focalizarea revine la elementul care a deschis informarea. Fără JavaScript sau fără suport pentru dialog, linkul continuă să deschidă pagina dedicată.

Informarea folosește o singură sursă de conținut:

- `app/Modules/Public/Support/AllergenNotice.php`: textul furnizat de restaurant și cele 14 categorii;
- `app/View/Components/AllergenInformation.php`: pregătește `$notice` și identificatorul `$titleId` pentru componenta vizuală;
- `resources/views/components/allergen-information.blade.php`: afișează conținutul comun;
- `resources/views/public/partials/allergen-dialog.blade.php`: dialogul și comportamentul comun;
- `resources/views/public/pages/allergens.blade.php`: pagina alternativă completă.

Textul este păstrat în română, exact cum a fost furnizat, indiferent de limba selectată pentru produse. Informarea este identificată prin `lang="ro"`. Nu sunt generate traduceri automate. Modificarea ulterioară a textului se face în `AllergenNotice`, fără duplicarea lui în layout-uri sau în baza de date.

Lista generală nu reprezintă o atribuire a tuturor celor 14 alergeni fiecărui preparat. Alergenii specifici rămân cei din relația `Product::allergenRelations()`; modalul produsului păstrează și textul legacy `products.allergens` ca alternativă când relația este goală. Lipsa datelor nu este prezentată ca dovadă a absenței alergenilor.

## Configurare, administrare și relații

`company_settings.enable_allergens` continuă să controleze încărcarea și afișarea datelor specifice produselor, precum și accesul la administrarea alergenilor. Informarea generală și linkurile către ea sunt independente de acest comutator și rămân vizibile când valoarea este `false`.

Nu sunt adăugate coloane, relații, migrații, setări de mediu sau validări de formular. Nu se modifică selecțiile de alergeni, ingredientele, prețurile, disponibilitatea, stocurile sau comenzile. Componenta de informare nu efectuează interogări în template; primește textul de la clasa sa PHP.

## Asset-uri și actualizare

Se reutilizează Tailwind și Alpine încărcate de layoutul public. Încărcarea Alpine duplicată din meniul public este eliminată; componenta meniului folosește instanța din layout. Nu sunt introduse pachete sau dependențe noi și nu este necesar un build Vite pentru această modificare.

După actualizarea codului pe server, se curăță cache-urile Laravel cu `php artisan optimize:clear`; dacă instalarea folosește cache-uri precompilate, acestea pot fi refăcute cu `php artisan optimize`. Pentru această funcționalitate nu există migrare nouă de rulat.

## Limitări și verificare

- Editarea textului general din admin și traducerile informării nu sunt implementate.
- Alergenii produselor nu sunt deduși automat din ingrediente.
- Informarea generală nu înlocuiește completarea datelor specifice produselor.
- Verificarea funcțională trebuie să acopere toate cele trei layout-uri, `enable_allergens` activ/dezactivat, deschiderea din modalul unui produs, dispozitive mobile și pagina alternativă fără JavaScript.

## Istoric modificări

- **2026-11-26** — documentată starea reală a meniului public și adăugate informarea generală centralizată, ruta `/alergeni`, accesul din produse/meniul fixat/subsol și dialogul comun cu alternativă fără JavaScript. Fără migrare sau modificarea relațiilor produselor.
