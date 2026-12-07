# Changelog

## 1.0.2
- Domyślny slug klasy C: paczka-c (poprawka numeru wersji w nagłówku).

## 1.0.0
- Pierwsze wydanie (domyślna klasa „InPost kurier C": paczka-c).
- Silnik stawek: przewoźnicy (paczka/paleta), koszt brutto/netto, koszt wg klasy wysyłki, limity wagi i wartości, kolejność, opis.
- Regionalna darmowa dostawa po kodach pocztowych (zakresy, prefiksy, pojedyncze kody) od progu wartości koszyka brutto.
- Trzy tryby pracy: wyłączny, dokładaj, tylko metoda w strefie. Działanie bez konfiguracji stref wysyłki.
- Metoda dostawy „KC Dostawa" do dodania w strefie wysyłki.
- Koszyk mieszany: paleta dla całości albo paleta + paczka.
- Wycena zapasowa, gdy nie ma żadnej stawki.
- Wersja ustawień w hashu paczki i czyszczenie cache stawek przy zapisie.
- Diagnostyka: kalkulator testowy, logowanie etapów filtra, lista callbacków (Reflection), ostrzeżenia o strefach, mu-pluginach i cache obiektowym.
- Zgodność z HPOS i blokami Koszyk/Zamówienie.
