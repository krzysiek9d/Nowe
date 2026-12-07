# KC Dostawa

Wtyczka WooCommerce dla sklepu kc-system.rzeszow.pl. W jednym miejscu obsługuje metody dostawy, koszty dostawy i **darmową dostawę regionalną** (Podkarpacie: od 1000 zł brutto gratis, także na paletę).

Wymagania: PHP ≥ 7.4 (testowane na 8.3), WordPress ≥ 6.4, WooCommerce ≥ 8.0.

## Instalacja

1. Spakuj folder `kc-dostawa/` do ZIP (patrz niżej) albo użyj gotowego `kc-dostawa.zip`.
2. WordPress → Wtyczki → Dodaj nową → Wyślij wtyczkę na serwer → wybierz ZIP → Aktywuj.
3. Jeśli aktywna jest stara wtyczka „KC Shipping Rules", wyłącz ją po sprawdzeniu, że nowa działa (obie modyfikują stawki).

### Pakowanie

```bash
cd /ścieżka/do/repo
zip -r kc-dostawa.zip kc-dostawa -x 'kc-dostawa/tests/*'
```

W archiwum musi być jeden folder główny `kc-dostawa/` z plikiem `kc-dostawa.php` w środku.

## Konfiguracja krok po kroku (WooCommerce → KC Dostawa)

1. **Klasa „paleta"**: wybierz klasę wysyłki dużych gabarytów (bufory, zbiorniki). Produkty z tą klasą jadą paletą, a metody paczkowe znikają.
2. **Tryb**:
   - *Wyłączny* (domyślny, zalecany): w koszyku są tylko stawki KC Dostawa. Nie wymaga dodawania niczego do stref wysyłki.
   - *Dokładaj*: nasze stawki pojawiają się obok stawek innych metod.
   - *Tylko metoda w strefie*: dodaj metodę „KC Dostawa" w strefie (WooCommerce → Ustawienia → Wysyłka → strefa → Dodaj metodę). Stawki liczy ta metoda.
3. **Darmowa dostawa**: próg (domyślnie 1000 zł brutto), zakresy kodów, nazwa, „ukryj pozostałe metody". Opcjonalnie ogranicz regułę do klasy wysyłki.
4. **Przewoźnicy**: koszt, brutto/netto, kolejność, koszt wg klasy, limity wagi i wartości, opis. Domyślnie: Orlen 15 zł, InPost Paczkomat 24 zł, DPD 30 zł, InPost kurier 29 zł (klasa o slugu `paczka-c`: 38 zł), paleta 250 zł netto (307,50 zł brutto).
5. **Wycena zapasowa**: gdy żadna metoda nie zwróci stawki, klient widzi „Wycena indywidualna". Przy koszcie 0 zł zamówienie przechodzi bez kosztu dostawy, więc ustaw kwotę, jeśli nie chcesz wyceniać po fakcie.
6. Zapisz. Zapis czyści cache stawek.

## Jak działa reguła regionalna

Gratis (0 zł) przysługuje, gdy **wszystkie** warunki są spełnione:

- kraj dostawy to PL,
- kod pocztowy mieści się w zakresach (kod z myślnikiem i bez jest traktowany tak samo),
- wartość produktów brutto po rabatach jest **większa lub równa** progowi,
- (opcjonalnie) w koszyku jest produkt z wybranej klasy.

Poniżej progu obowiązują zwykłe stawki: drobnica po stawkach paczkowych, paleta po 250 zł netto. Zakresy zapisujesz w wierszach: `35001-35959`, `35-001 - 35-959`, `35*`, pojedynczy kod.

Koszyk mieszany (paleta + drobnica) ma dwa warianty: całość paletą (domyślnie) albo paleta + paczka dla drobnicy (koszty się sumują). Gratis regionalny liczy się od wartości całego koszyka.

## Diagnostyka (zakładka w panelu)

- **Ostrzeżenia**: wyłączone liczenie dostawy, brak PL w krajach wysyłki, strefa „całej Polski" bez metod (przechwytuje adresy), wyłączone metody, mu-plugins modyfikujące dostawę, zewnętrzny cache obiektowy, callbacki działające po naszym filtrze.
- **Kalkulator**: podaj kraj, kod, wartość, wagę i klasy. Zobaczysz dopasowaną strefę, metody w strefie, stawki zaraz po metodach stref i wynik końcowy. Jeśli stawki są na początku, a ich nie ma na końcu, coś je usuwa.
- **Callbacki**: lista funkcji podpiętych pod `woocommerce_package_rates`, `woocommerce_shipping_methods`, `woocommerce_cart_shipping_packages`, `woocommerce_shipping_zone_shipping_methods`, ze źródłem (plik, wtyczka, mu-plugin, motyw). Spoza WooCommerce i KC są na żółto.
- **Logowanie**: w ustawieniach włącz „Logowanie diagnostyczne". Wpisy są w WooCommerce → Stan → Logi (źródło `kc-dostawa`) i pokazują stan stawek na priorytetach 1, 100 i 9999. Wyłącz po diagnozie.
- **Wyczyść cache stawek**: usuwa transienty `wc_ship_*` i dane sesji.

Kalkulator działa jako zalogowany administrator. Gość może widzieć coś innego, jeśli reguły zależą od roli lub sesji, więc na końcu sprawdź koszyk w oknie prywatnym.

## Testy

```bash
php tests/test-engine.php
```

Testy działają bez WordPressa (z atrapami) i obejmują tabelę akceptacyjną, granice zakresów, tryby pracy, koszyk mieszany, wycenę zapasową, puste dane i unieważnianie hasha po zmianie ustawień.

## Założenia i ograniczenia

- Próg liczony od brutto (line_total + line_tax) po rabatach; koszty dostawy i kupony wolnej dostawy nie wchodzą do progu.
- Slug klasy dla „InPost kurier klasa C" (`paczka-c`) i klasy paletowej (`paleta`) są **założeniami**. Sprawdź je w panelu i popraw, jeśli w sklepie nazywają się inaczej (lista klas jest w ustawieniach).
- Wagę liczymy z pól wagi produktów. Produkt bez wagi liczy się jako 0.
- Tryb *wyłączny* ukrywa też stawki innych wtyczek dostaw (np. epaka.pl). Użyj trybu *dokładaj*, jeśli ich potrzebujesz.
- Jeśli filtr innej wtyczki działa po `woocommerce_package_rates` z wyższym priorytetem niż nasz i usuwa stawki, wtyczka tego nie obejdzie. Diagnostyka wskaże winowajcę, a priorytet można zmienić w ustawieniach.
- Zachowanie w blokach Koszyk/Zamówienie opiera się na standardowym potoku stawek WooCommerce (Store API). Testy automatyczne używają atrap, więc po instalacji sprawdź koszyk na żywo (kody 35-001, 40-001, 00-001).
- Brak tłumaczeń poza polskim źródłem (text domain `kc-dostawa`, katalog `languages/` gotowy na pliki .po/.mo).
