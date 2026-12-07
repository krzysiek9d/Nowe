# KC Zamówienie

Wtyczka dla sklepu kc-system.rzeszow.pl (WooCommerce, bloki Koszyk i Zamówienie).

## Co robi

1. **Kontrast i czcionka**: na stronach koszyka i zamówienia zastępuje cienką czcionkę motywu (Open Sans Condensed, waga 300) zwykłą, grubszą, powiększa tekst (18 px), pogrubia etykiety, daje mocne obramowania pól, ciemnozielone linki i przycisk „Kupuję i płacę" o wysokim kontraście.
2. **Ceny tylko brutto**: ukrywa dopiski „Zawiera … w podatkach" w koszyku i zamówieniu. Na stronie „Dziękujemy" i w e-mailach pokazuje kwotę łączną bez dopisku o VAT.
3. **Klient prywatny / firma**: w „Danych kontaktowych” jest pole wyboru **„Kupuję na firmę (chcę fakturę VAT z NIP)”**. Bez zaznaczenia formularz wygląda jak zwykle. Po zaznaczeniu pojawiają się **Nazwa firmy** i **NIP firmy** (oba wymagane, NIP z sumą kontrolną; akceptuje spacje, myślniki i prefiks PL). Adres firmy do faktury klient podaje jako adres rozliczeniowy (odznaczając „Użyj tego samego adresu do rozliczeń”, jeśli jest inny niż adres dostawy).
4. **Rozbicie na fakturę**: dla firmy z poprawnym NIP pod podsumowaniem zamówienia widać ramkę **Razem netto / VAT / Razem brutto**. Te same wiersze (plus NIP nabywcy) są na stronie „Dziękujemy” i w e-mailach. Nazwa firmy trafia do pola „firma” adresu rozliczeniowego i dostawy, a dane firmowe klienta prywatnego nie są zapisywane.

## Instalacja

Wtyczki → Dodaj nową → Wyślij wtyczkę na serwer → `kc-zamowienie.zip` → Aktywuj. Wyczyść cache (LiteSpeed/Autoptimize/Cloudflare), żeby nowe style pojawiły się od razu.

## Uwagi

- Pole NIP korzysta z interfejsu dodatkowych pól Zamówienia (WooCommerce ≥ 8.9). Starsze wersje po prostu go nie pokażą.
- Wtyczka ukrywa standardowe pole „Nazwa firmy (opcjonalnie)” w adresie; zastępuje je pole w danych kontaktowych dla firm.
- Ukrywanie i wymaganie pól firmy opiera się na regułach warunkowych WooCommerce (≥ 9.9). Gdyby nie zadziałały, skrypt na stronie ukrywa pola, a walidacja serwera i tak wymaga nazwy i NIP-u przy zaznaczonym „Kupuję na firmę”.
- Zmiany wyglądu są w `assets/checkout.css`, jeśli chcesz zmienić rozmiary lub kolory (zmienne `--kcz-*` na górze pliku).
