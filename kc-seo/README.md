# KC SEO i AI

Lekka wtyczka SEO / GEO / AIEO dla sklepu KC System (WooCommerce). Nie zastępuje wtyczki typu Yoast, tylko uzupełnia to, czego brakuje, i nie dubluje istniejących znaczników.

## Co robi
- Opis meta, canonical i Open Graph / Twitter tam, gdzie ich brak (produkty, kategorie, sklep, strony). Istniejące znaczniki zostają.
- JSON-LD (Schema.org): OnlineStore (firma, adres, NIP, obszar dostaw, polityka zwrotów), WebSite z wyszukiwarką, WebPage (Collection/Item/Contact/About), BreadcrumbList, ItemList na kategoriach.
- Rozszerza dane produktu WooCommerce: marka, kod producenta (mpn), GTIN/EAN, cechy (np. Wykonanie), oferty dla każdego wariantu (cena brutto, dostępność), stan nowy.
- `robots`: noindex dla pustych kategorii, tagów, stron technicznych i wyników filtrowania; `max-snippet`/`max-video-preview` bez limitu.
- robots.txt: blokada parametrów sortowania/filtrów/wyszukiwarki i wskazanie llms.txt.
- Mapa witryny: bez użytkowników (nazwy kont), bez kategorii/tagów blogowych i tagów produktów, bez pustych stron technicznych.
- `/llms.txt` i `/llms-full.txt`: opis firmy, zasady dostawy, kategorie, produkty z cenami (z wariantami w wersji pełnej), linki do regulaminów. Odświeżane automatycznie po zmianie produktów.
- Strony marek (Galmet, Termica): CollectionPage z marką, okruszki, lista produktów, noindex gdy marka nie ma produktów.
- Rozgrzewanie cache (Cache Enabler): po wyczyszczeniu cache i dwa razy dziennie odwiedza główne adresy, żeby klienci i Google dostawali szybkie strony z cache.
- Usuwa z kodu strony nagłówki generator (wersje WordPress/WooCommerce/Elementor).

## Instalacja
Wtyczki → Dodaj nową → Wyślij wtyczkę → `kc-seo.zip` → Włącz. Po włączeniu wyczyść pamięć podręczną (Cache Enabler, Autoptimize).

## Dostosowanie
Dane firmy: filtr `kcseo_company` (tablica w `KC_SEO::company()`).

## Zmiany
- 1.0.3: na stronie głównej opis meta i opisy OG/Twitter zawsze z KC SEO (zastępują starszy opis).
- 1.0.2: strony marek, rozgrzewanie cache, llms.txt bez noindex, sekcje Marki i Poradniki w llms.txt, nowe opisy strony głównej i sklepu.
- 1.0.1: spacje przy usuwaniu tagów w opisach.

## Testy
`php tests/test-helpers.php`
