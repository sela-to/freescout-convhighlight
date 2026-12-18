# ConvHighlight – moduł FreeScout

Co robi:
1. **Nowe (aktywne) rozmowy** na liście mają wyraźniejsze, intensywniejsze niebieskie tło (jasny i ciemny motyw).
2. **Rozmowy zajęte przez kogoś innego** (ktoś ją ma otwartą albo właśnie odpowiada) są podświetlone na żółto,
   a przed tematem pojawia się etykieta np. „Jan Kowalski przegląda” / „✎ Anna Nowak odpowiada”.
   Odpowiadanie ma mocniejszy, pomarańczowo-żółty odcień. Podświetlenie aktualizuje się na żywo, bez odświeżania listy.

## Instalacja
1. Skopiuj katalog `ConvHighlight` do katalogu `Modules/` w instalacji FreeScout
   (np. `/var/www/html/Modules/ConvHighlight`), właściciel plików taki jak reszta FreeScout (np. `www-data`).
2. W FreeScout: **Zarządzaj → Moduły** → przy „ConvHighlight” kliknij **Aktywuj**.
3. Odśwież przeglądarkę (Ctrl+F5).

Wymagania: FreeScout 1.8.x z włączonymi powiadomieniami w czasie rzeczywistym (domyślnie włączone).

## Jak działa odświeżanie na żywo
- Ktoś otwiera rozmowę albo zaczyna/kończy pisać odpowiedź: lista zmienia się w ciągu kilku sekund
  (tyle, ile wynosi odpytywanie FreeScout, domyślnie 5 s).
- Ktoś wychodzi z rozmowy (zamyka kartę, wraca do listy, przechodzi gdzie indziej): przeglądarka od razu
  wysyła informację do modułu, więc podświetlenie znika w ciągu kilku sekund, a nie po ok. minucie jak w samym
  FreeScout. To samo przyspiesza znikanie awatara w widoku rozmowy u innych osób.
- Dodatkowo lista co 10 s pyta serwer o aktualny stan (tylko gdy karta jest na wierzchu) i usuwa podświetlenia,
  które już nie obowiązują. Dzięki temu nieaktualne „przegląda” nie zostaje na liście, nawet gdy informacja
  o wyjściu z rozmowy nie dotarła (np. cron nie działa co minutę, uśpiony laptop, zerwane połączenie).
  Osoba, która ma rozmowę otwartą w tle (inna karta na wierzchu) i nie pisze odpowiedzi, znika po ok. 30–40 s.
- Wiersze dodawane pod rozmową przez inne moduły (np. pola z modułu Custom Fields) są podświetlane razem z nią.

## Aktualizacje z GitHuba
Gdy na GitHubie pojawi się nowe [wydanie](https://github.com/sela-to/freescout-convhighlight/releases),
w **Zarządzaj → Moduły** przy ConvHighlight pokaże się „Dostępna jest nowa wersja” z przyciskiem
**Aktualizuj teraz**. Moduł nic nie aktualizuje sam. (Z konsoli: `php artisan freescout:module-update convhighlight`.)

Wydanie nowej wersji: podnieś `"version"` w `module.json` i wypchnij na `main`. GitHub Actions
(`.github/workflows/release.yml`) sam zbuduje `ConvHighlight.zip` i opublikuje wydanie `vX.Y.Z`.

Uwaga: wersje do 1.1.0 nie miały adresów aktualizacji, więc wersję 1.2.0 trzeba zainstalować ręcznie raz.

## Automatyczne odświeżanie listy (opcjonalne)
**Zarządzaj → Ustawienia → Podświetlanie → Odświeżaj automatycznie** (domyślnie wyłączone).
FreeScout sam odświeża listę tylko wtedy, gdy przychodzi nowa wiadomość. Po włączeniu tej opcji listy
(Nieprzypisane, Moje, Przypisane…) co 10/15/30/60 s sprawdzają, czy coś się zmieniło (zamknięcie, przypisanie,
zmiana statusu, usunięcie przez kogoś innego), i podmieniają tabelę bez przeładowania strony, tylko gdy faktycznie
jest zmiana. Lista nie odświeża się, gdy są zaznaczone rozmowy, otwarte menu albo karta jest w tle.

## Zmiana kolorów
**Zarządzaj → Ustawienia → Podświetlanie** (tylko administrator). Osobno dla jasnego i ciemnego motywu
można ustawić tło i pasek nowych rozmów oraz tło i kolor paska/etykiety dla „ktoś przegląda” i „ktoś odpowiada”.
Pod wyborem kolorów jest podgląd na żywo, a przycisk **Przywróć domyślne** wraca do kolorów modułu.
Kolor najechania i kolor tekstu (jasny/ciemny) moduł dobiera sam, żeby tekst był czytelny.
Domyślne kolory są na górze pliku `Public/css/module.css`.

## Uwagi
- Własne rozmowy nie są podświetlane na żółto (tak jak w FreeScout, widzisz tylko innych użytkowników).
- FreeScout liczy osobę jako „przeglądającą”, gdy ma kartę z rozmową na pierwszym planie albo pisze odpowiedź.
