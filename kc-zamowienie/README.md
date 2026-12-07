# KC Zamówienie

Wtyczka dla sklepu kc-system.rzeszow.pl (WooCommerce, bloki Koszyk i Zamówienie).

## Co robi

1. **Kontrast i czcionka**: na stronach koszyka i zamówienia zastępuje cienką czcionkę motywu (Open Sans Condensed, waga 300) zwykłą, grubszą, powiększa tekst (18 px), pogrubia etykiety, daje mocne obramowania pól, ciemnozielone linki i przycisk „Kupuję i płacę" o wysokim kontraście.
2. **Ceny tylko brutto**: ukrywa dopiski „Zawiera … w podatkach" w koszyku i zamówieniu. Na stronie „Dziękujemy" i w e-mailach pokazuje kwotę łączną bez dopisku o VAT.
3. **Faktura na firmę**: w „Danych kontaktowych" pojawia się opcjonalne pole **NIP** (sprawdzana suma kontrolna, akceptuje spacje, myślniki i prefiks PL). Gdy klient wpisze poprawny NIP, pod podsumowaniem zamówienia widać ramkę: **Razem netto / VAT / Razem brutto**. Po złożeniu zamówienia te same wiersze (plus NIP nabywcy) są na stronie „Dziękujemy" i w e-mailach. NIP jest zapisany przy zamówieniu i widoczny w panelu.

## Instalacja

Wtyczki → Dodaj nową → Wyślij wtyczkę na serwer → `kc-zamowienie.zip` → Aktywuj. Wyczyść cache (LiteSpeed/Autoptimize/Cloudflare), żeby nowe style pojawiły się od razu.

## Uwagi

- Pole NIP korzysta z interfejsu dodatkowych pól Zamówienia (WooCommerce ≥ 8.9). Starsze wersje po prostu go nie pokażą.
- Pole „Nazwa firmy" jest już w formularzu adresu. Klient na fakturę wpisuje firmę tam, a NIP w danych kontaktowych.
- Zmiany wyglądu są w `assets/checkout.css`, jeśli chcesz zmienić rozmiary lub kolory (zmienne `--kcz-*` na górze pliku).
