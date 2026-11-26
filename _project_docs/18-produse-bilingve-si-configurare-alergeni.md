# 18. Produse bilingve și configurarea alergenilor

## Stare

**Implementat.** Schema pentru traducerile istorice și comutatorul de alergeni necesită migrarea din 2026-08-08 pe instalările vechi. Informarea generală adăugată la 2026-11-26 nu introduce migrare nouă.

## Migrare

`database/migrations/2026_08_08_120000_add_english_product_fields_and_allergen_setting.php` adaugă:

- `products.name_en`, string nullable;
- `products.description_en`, text nullable;
- `company_settings.enable_allergens`, boolean cu valoarea implicită `true`.

Migrarea nu modifică și nu șterge valorile produselor existente. `down()` elimină cele trei coloane.

## Traducerea produselor

Traducerile bilingve inițiale au fost extinse ulterior la RO/EN/DE/IT/FR prin tabelele `product_translations` și `category_translations`. Câmpurile istorice `name_en` și `description_en` rămân în schemă pentru compatibilitate; migrarea din 2026-08-10 a copiat valorile existente în traducerile engleze.

Modelul `Product` expune:

- `display_name`: folosește numele din relația `translations` pentru limba activă, dacă există; altfel folosește `name`;
- `display_description`: aplică aceeași regulă pentru descriere, cu fallback la `description`.

Cele trei layout-uri ale meniului public și modalul produsului folosesc valorile `display_*`. Terminalul ospătarului, KDS-ul și snapshot-ul articolelor de comandă continuă să folosească numele principal, deci fluxul operațional existent nu se schimbă.

Limba activă este stabilită de `SetLocale` din parametrul valid `lang`, apoi din sesiune și din `CompanySetting.default_language`. Fluxul actual este descris în [19-meniu-multilingv-si-import-complet.md](19-meniu-multilingv-si-import-complet.md).

## Activarea/dezactivarea alergenilor

În Configurare Platformă → General & Fiscal → Operațional există opțiunea „Activează sistemul de alergeni”.

Când este activată:

- resursa Alergeni este accesibilă în Filament;
- câmpurile de alergeni apar în formularul produsului;
- relațiile sunt încărcate și afișate în cardurile și modalul meniului public.

Când este dezactivată:

- resursa și câmpurile de administrare sunt ascunse;
- controllerul public nu mai încarcă relațiile de alergeni;
- meniul public nu mai afișează datele de alergeni specifice produselor;
- datele și relațiile existente rămân în baza de date și reapar dacă opțiunea este reactivată.

Informarea generală „INFORMAȚII PRIVIND ALERGENII”, ruta `/alergeni` și linkurile către ea rămân disponibile în ambele stări ale comutatorului. Comutatorul controlează datele specifice produselor și administrarea acestora, nu accesul la textul general.

Această opțiune controlează comportamentul aplicației, nu stabilește obligațiile legale ale operatorului. Clientul trebuie să decidă utilizarea conform cerințelor aplicabile locației sale.

## Informarea generală — implementată

Textul furnizat de restaurant este centralizat în `App\Modules\Public\Support\AllergenNotice::content()`. Componenta `App\View\Components\AllergenInformation` îl pregătește pentru afișarea comună în pagina `/alergeni` și în dialogul disponibil pe paginile publice.

Meniul include linkuri din bara fixată, din fiecare produs și din detaliile produsului; subsolul public oferă acces și din celelalte pagini. Dialogul folosește un panou de jos pe mobil, iar fără JavaScript linkul duce la pagina `/alergeni`. Deschiderea dialogului păstrează configurația produsului și coșul.

Conținutul general rămâne în română, inclusiv când produsele sunt afișate în EN/DE/IT/FR. Textul este marcat `lang="ro"`. Traducerile informării și editarea ei din admin nu sunt implementate; actualizarea se face în sursa PHP comună.

Lista generală nu completează automat relația `allergen_product` și nu deduce alergeni din ingrediente. Datele specifice rămân cele asociate produsului, cu alternativa legacy existentă în modal. Nu sunt modificate relațiile, schema, validările produselor sau setările salvate.

## Import CSV

Importul produselor acceptă și:

- `nume_en` / `name_en`;
- `descriere_en` / `description_en`.

În ferestrele de import pentru produse și ingrediente este afișată direct explicația coloanelor, delimitatorilor și câte un exemplu CSV. Instrucțiunile complete pentru produse rămân în `17-import-produse-csv.md`.

## Efecte frontend/admin

- Admin: două câmpuri noi la produse și un comutator nou în setări.
- Meniu public: traducere cu fallback și afișare condiționată a alergenilor.
- Informare generală: disponibilă permanent prin dialog și `/alergeni`, indiferent de `enable_allergens` sau de activarea comenzilor.
- Import: coloane bilingve opționale și instrucțiuni vizibile înaintea încărcării.
- Fără efect asupra prețurilor, rețetelor, stocului, comenzilor sau istoricului existent.

## Istoric modificări

- **2026-08-08** — adăugate traducerile produselor, configurarea alergenilor și explicațiile CSV în interfață.
- **2026-11-26** — separată informarea generală despre alergeni de comutatorul datelor specifice produselor; adăugate sursa comună în română, dialogul public și pagina `/alergeni`, fără migrare sau modificări ale relațiilor.
