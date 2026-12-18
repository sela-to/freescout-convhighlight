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
- Gdy ktoś ma rozmowę otwartą w tle (inna karta na wierzchu) i nie pisze odpowiedzi, FreeScout po ok. 30–60 s
  przestaje go liczyć jako przeglądającego (przez cron `schedule:run`), więc podświetlenie też zniknie.

## Aktualizacje z GitHuba
Moduł aktualizuje się sam z [GitHub Releases](https://github.com/sela-to/freescout-convhighlight/releases):
- Codziennie o 04:17 (cron FreeScout `schedule:run`) moduł uruchamia `php artisan freescout:module-update convhighlight`.
  FreeScout sprawdza wersję w `module.json` najnowszego wydania i gdy jest wyższa, pobiera `ConvHighlight.zip` i instaluje.
- Nową wersję widać też od razu w **Zarządzaj → Moduły** (przycisk „Aktualizuj”).
- Ręcznie: `php artisan freescout:module-update convhighlight`.

Wydanie nowej wersji: podnieś `"version"` w `module.json` i wypchnij na `main`. GitHub Actions
(`.github/workflows/release.yml`) sam zbuduje `ConvHighlight.zip` i opublikuje wydanie `vX.Y.Z`.

Uwaga: wersje do 1.1.0 nie miały adresów aktualizacji, więc wersję 1.2.0 trzeba zainstalować ręcznie raz.

## Zmiana kolorów
Wszystkie kolory są na górze pliku `Public/css/module.css` (osobno dla jasnego i ciemnego motywu).

## Uwagi
- Własne rozmowy nie są podświetlane na żółto (tak jak w FreeScout, widzisz tylko innych użytkowników).
- FreeScout liczy osobę jako „przeglądającą”, gdy ma kartę z rozmową na pierwszym planie albo pisze odpowiedź.
