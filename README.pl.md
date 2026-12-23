# Bramka Tpay dla GiveWP

[🇬🇧 English](README.md) · **🇵🇱 Polski**

Wtyczka pozwala zbierać darowizny na stronie WordPress przez **[GiveWP](https://wordpress.org/plugins/give/)** i **[Tpay](https://tpay.com)**: BLIK, przelewy i karty. Darczyńca wypełnia formularz GiveWP i płaci na bezpiecznej stronie Tpay. Darowizna dostaje status **„Zakończona” dopiero wtedy, gdy podpisane powiadomienie Tpay zostanie sprawdzone w API Tpay**. Wtedy GiveWP wysyła mail z podziękowaniem.

Wtyczka powstała dla [Ostoi](https://ostoja.gda.pl). Jest darmowa i otwarta (GPL-2.0-or-later). Może z niej korzystać każda organizacja, która używa GiveWP i Tpay.

> **Status: 0.3.0, w użyciu produkcyjnym.** Sprawdzone end-to-end na prawdziwych płatnościach Tpay i zwrotach. [Tryb testowy](#5-tryb-testowy-opcjonalnie) służy tylko do prób bez prawdziwych pieniędzy.

---

## Funkcje

- **Płatność na stronie Tpay.** Dane kart i logowania do banku nie trafiają na Twoją stronę. Dostępne metody (BLIK, przelewy, karty, Google Pay, Apple Pay) zależą od konta Tpay.
- **Tylko potwierdzone płatności.** Każde powiadomienie jest sprawdzane na trzy sposoby:
  - podpis JWS, z łańcuchem certyfikatów do głównego certyfikatu Tpay,
  - opcjonalnie suma `md5sum`,
  - ponowne pobranie transakcji (`GET /transactions/{id}`), której ID, kwota i waluta muszą zgadzać się z darowizną.
- **Żadnych kluczy w przeglądarce.** Klucze są w `wp-config.php` albo w polach panelu „tylko do zapisu”. Do przeglądarki trafia wyłącznie tekst informacyjny.
- **Idempotencja.** Powtórzone lub równoległe powiadomienie nie zakończy darowizny drugi raz ani nie wyśle drugiego maila.
- **Zwroty.** Powiadomienie `CHARGEBACK` z Tpay oznacza darowiznę jako „Zwróconą”.
- **Oba typy formularzy GiveWP:** Visual Form Builder (v3) i Option-Based Form Editor (v2).
- **Korzysta z „Trybu testowego” GiveWP.** Gdy tryb jest włączony, płatności idą do Sandboxa Tpay, a gdy wyłączony, do produkcji. Klucze Sandbox i produkcyjne są przechowywane osobno, więc przełączanie nie wymaga ponownego wpisywania kluczy. Każda darowizna jest zawsze weryfikowana w środowisku, w którym powstała, więc powiadomienie z Sandboxa nigdy nie oznaczy prawdziwej darowizny jako opłaconej, i odwrotnie.
- **Przycisk „Testuj połączenie”** dla każdego środowiska.
- Reszta to standardowe GiveWP: formularze, lista darczyńców, raporty, eksport CSV, potwierdzenia, narzędzia RODO.

## Jak to działa

```mermaid
sequenceDiagram
    autonumber
    actor D as Darczyńca
    participant WP as WordPress<br/>(GiveWP + wtyczka)
    participant T as Tpay
    D->>WP: Wysyła formularz GiveWP (kwota, e-mail)
    WP->>WP: Darowizna „Oczekująca”
    WP->>T: OAuth + POST /transactions (serwer–serwer)
    T-->>WP: transactionPaymentUrl
    WP-->>D: Przekierowanie do Tpay
    D->>T: Płaci BLIK / przelewem / kartą
    T->>WP: POST powiadomienie + X-JWS-Signature
    WP->>WP: Weryfikacja podpisu JWS (+ md5sum)
    WP->>T: GET /transactions/{id}
    T-->>WP: status, zapłacona kwota
    WP->>WP: Darowizna „Zakończona”, GiveWP wysyła mail z podziękowaniem
    WP-->>T: TRUE
    T-->>D: Powrót na stronę potwierdzenia GiveWP
```

Powrót darczyńcy na stronę **nie** zmienia statusu darowizny. Jako opłaconą może ją oznaczyć wyłącznie zweryfikowane powiadomienie.

Wszystko działa na Waszym obecnym hostingu WordPressa. Nie potrzeba dodatkowego serwera ani usługi w chmurze.

| Element | Za co odpowiada |
|---|---|
| GiveWP | Formularze, darowizny, darczyńcy, raporty, maile, RODO |
| Ta wtyczka | Komunikacja z Tpay, weryfikacja powiadomień, zmiana statusu |
| Tpay | Strona płatności, BLIK, banki, karty, wypłaty |
| Konfiguracja poczty WordPress (poza wtyczką) | Wysyłka maili GiveWP, zob. [Maile](#maile) |

## Wymagania

- WordPress 6.0+, PHP 7.4+ z OpenSSL
- GiveWP 3.x lub 4.x z walutą **PLN**
- HTTPS i możliwość wychodzących połączeń HTTPS do `*.tpay.com`
- Konto Tpay z kluczami **Open API**

## Instalacja

### 1. Instalacja wtyczki

1. Pobierz `ostoja-tpay-givewp-x.y.z.zip` z zakładki [Releases](../../releases).
2. W WordPressie wejdź w **Wtyczki → Dodaj nową → Wyślij wtyczkę na serwer**, wybierz plik ZIP, kliknij **Zainstaluj**, a potem **Włącz**.
   GiveWP musi być wcześniej zainstalowane i włączone.

### 2. Klucze Tpay

Tpay ma dwa osobne konta z osobnymi kluczami:

| | Gdzie | Klucze używane, gdy |
|---|---|---|
| **Produkcja** | Panel Akceptanta Tpay → **Integracja → API** → klucze Open API | „Tryb testowy” GiveWP jest **wyłączony** |
| **Sandbox** | Rejestracja na [register.sandbox.tpay.com](https://register.sandbox.tpay.com), potem [panel.sandbox.tpay.com](https://panel.sandbox.tpay.com) → **Integracja → API** | „Tryb testowy” GiveWP jest **włączony** |

Opcjonalnie: w każdym panelu w **Powiadomienia → Bezpieczeństwo** jest *kod bezpieczeństwa*, który włącza dodatkową weryfikację `md5sum`.

### 3. Konfiguracja kluczy

**Zalecane:** dopisz klucze do `wp-config.php`, powyżej linii `/* That's all, stop editing! */`:

```php
// Produkcja („Tryb testowy” GiveWP wyłączony)
define('OSTOJA_TPAY_CLIENT_ID', 'produkcyjny-client-id');
define('OSTOJA_TPAY_CLIENT_SECRET', 'produkcyjny-client-secret');
define('OSTOJA_TPAY_SECURITY_CODE', 'produkcyjny-kod');            // opcjonalnie

// Sandbox („Tryb testowy” GiveWP włączony)
define('OSTOJA_TPAY_SANDBOX_CLIENT_ID', 'sandbox-client-id');
define('OSTOJA_TPAY_SANDBOX_CLIENT_SECRET', 'sandbox-client-secret');
define('OSTOJA_TPAY_SANDBOX_SECURITY_CODE', 'sandbox-kod');        // opcjonalnie
```

Klucze nie trafią wtedy ani do bazy danych, ani do jej kopii zapasowych, ani do panelu. Wystarczy podać ten zestaw (lub zestawy), którego faktycznie używasz.

**Alternatywnie:** wejdź w **Darowizny → Ustawienia → Bramki płatności → Tpay** i wpisz klucze w grupach *Produkcja* i *Sandbox*. Pola sekretów są „tylko do zapisu”: zapisany sekret nie jest już nigdy wyświetlany, a puste pole przy zapisie zachowuje obecną wartość.

### 4. Włączenie bramki

1. **Darowizny → Ustawienia → Ogólne → Waluta**: ustaw **złoty polski (PLN)**.
2. **Darowizny → Ustawienia → Bramki płatności → Bramki**: włącz **Tpay** dla używanych typów formularzy.
3. **Darowizny → Ustawienia → Bramki płatności → Tpay**: sprawdź tabelę statusu i kliknij **Testuj połączenie** przy każdym skonfigurowanym środowisku.

### 5. Tryb testowy (opcjonalnie)

Żeby wypróbować płatności bez prawdziwych pieniędzy, włącz **„Tryb testowy” GiveWP** (Darowizny → Ustawienia → Bramki płatności → Bramki → *Tryb testowy*). Nowe darowizny idą wtedy do Sandboxa Tpay (`secure.sandbox.tpay.com`) i używają kluczy Sandbox.

Wyłącz tryb testowy, żeby przyjmować prawdziwe płatności. Darowizny rozpoczęte w trybie testowym pozostają weryfikowane w Sandboxie, a prawdziwe – w produkcji, więc obie grupy się nie mieszają.

## Maile

Maile **nie są częścią tej wtyczki**. Wtyczka zmienia tylko status darowizny; GiveWP wysyła potwierdzenia standardową funkcją WordPressa (`wp_mail()`). Sposób wysyłki (SMTP, API dostawcy maili transakcyjnych, domena nadawcy, SPF/DKIM) to konfiguracja WordPressa po stronie strony.

## Rozwiązywanie problemów

| Objaw | Prawdopodobna przyczyna |
|---|---|
| Darczyńca widzi „Nie udało się rozpocząć płatności” | Brak kluczy albo złe klucze dla bieżącego środowiska. Na przykład „Tryb testowy” jest wyłączony, a ustawione są tylko klucze Sandbox, albo klucze Sandbox wpisano jako produkcyjne. Kliknij *Testuj połączenie* i sprawdź notatki darowizny. |
| Darowizna zostaje „Oczekująca” mimo udanej płatności | Powiadomienie nie dociera do strony. Najczęstsze przyczyny: wtyczka bezpieczeństwa (Wordfence), Cloudflare Bot Fight Mode, przekierowanie `www` ↔ bez `www` albo HTTP → HTTPS, tryb konserwacji. Sprawdź **Darowizny → Narzędzia → Logi**. |
| W logach „Tpay: odrzucono powiadomienie z nieprawidłowym podpisem JWS” | Serwer nie może połączyć się z `secure.tpay.com` lub `secure.sandbox.tpay.com` albo żądanie nie pochodziło od Tpay. |

## Bezpieczeństwo

- Sekrety są używane wyłącznie po stronie serwera i nie trafiają do HTML, nawet jako wartość pola hasła.
- Adres powiadomień przyjmuje tylko żądania `POST` podpisane przez Tpay. Adres certyfikatu jest przypięty osobno dla każdego środowiska, więc wtyczka nigdy nie pobiera adresów podanych przez nadawcę. Certyfikat musi prowadzić do głównego certyfikatu Tpay i być ważny.
- Status zmienia się dopiero po ponownym pobraniu transakcji z API Tpay i zgodności ID, `hiddenDescription`, kwoty i waluty. Dodatkowo `tr_id` z powiadomienia musi być równy tytułowi *naszej* transakcji. Sam podpis Tpay dowodzi tylko, że wiadomość wysłał Tpay, więc inny klient Tpay nie może użyć numeru naszej darowizny, żeby oznaczyć ją jako opłaconą lub zwróconą.
- Równoległe powiadomienia tej samej darowizny są przetwarzane po kolei dzięki blokadzie w bazie (`GET_LOCK`), więc nie ma podwójnego zakończenia ani podwójnych maili.
- Każde odrzucenie przed weryfikacją zwraca tę samą odpowiedź `401 FALSE`, więc adres powiadomień nie zdradza, które numery darowizn istnieją. Wpisy o złym podpisie trafiają do logu najwyżej raz na 10 minut.
- Adres płatności musi być w domenie `tpay.com` i używać HTTPS.

Znalazłeś podatność? Zgłoś ją prywatnie przez GitHub Security Advisories, nie w publicznym zgłoszeniu (issue).

## Darczyńca bez konta i bez panelu

GiveWP domyślnie zakłada konto WordPress każdemu nowemu darczyńcy (formularze v3), udostępnia panel darczyńcy, a w REST API publikuje imiona, nazwiska, sumy wpłat i komentarze. **Gdy ta wtyczka jest włączona, wszystko to jest wyłączone.** Darczyńca wypełnia formularz, płaci i dostaje mail. Nie ma do tego przełącznika.

- **Konta:** brak nowych kont, logowania, rejestracji i zmiany hasła przez GiveWP.
- **Strony:** panel darczyńcy, historia wpłat i ściana darczyńców oraz bloki kampanii z darczyńcami, wpłatami, komentarzami i statystykami są wyłączone. Znika też link do panelu na stronie podziękowania.
- **Maile:** znaczniki `{receipt_link}`, `{receipt_link_url}`, `{donation_history_link}` i `{email_access_link}` są puste.
- **Dane i statystyki:** uprawnienia GiveWP i jego REST API są dostępne tylko dla administratorów (`manage_options`); stare `/give-api/` jest wyłączone całkowicie. Role GiveWP Manager, Accountant i Worker tracą dostęp do GiveWP.

Bloki kampanii GiveWP, które pobierają dane przez REST, nie będą działać dla odwiedzających. Formularz darowizny i powiadomienia Tpay działają bez zmian. Wtyczka nie usuwa kont założonych wcześniej. Po jej wyłączeniu wraca domyślne zachowanie GiveWP.

## Dla programistów

```bash
bin/test.sh          # php -l + testy (JWS, blokada kont) na PHP 7.4 i 8.3 (Docker)
DOCKER=0 bin/test.sh # to samo na lokalnym PHP
bin/build-zip.sh     # dist/ostoja-tpay-givewp-<wersja>.zip
```

Nowe wydanie: podbij `Version:` w `ostoja-tpay-givewp/ostoja-tpay-givewp.php` i `Stable tag` w `readme.txt`, a potem wypchnij tag `vX.Y.Z`. GitHub Actions uruchomi testy i dołączy plik ZIP do GitHub Release.


## Wyłączenie odpowiedzialności

Wtyczka jest **darmowym łącznikiem** między GiveWP a Tpay, udostępnianym **„tak jak jest”, bez jakiejkolwiek gwarancji** i bez odpowiedzialności autorów (zob. sekcje 11–12 [licencji GPL](LICENSE)). Używasz jej na własne ryzyko. Za konto i umowę z Tpay, konfigurację oraz zgodność z prawem (w tym obowiązki RODO wobec darczyńców) odpowiada właściciel strony. Płatności obsługuje Tpay na podstawie umowy między właścicielem strony a Tpay.

## Licencja

GPL-2.0-or-later, zob. [LICENSE](LICENSE).

*Tpay jest znakiem towarowym Krajowego Integratora Płatności S.A. GiveWP jest znakiem towarowym swoich właścicieli. Projekt jest niezależny i nie jest powiązany z żadną z tych firm ani przez nie wspierany.*
