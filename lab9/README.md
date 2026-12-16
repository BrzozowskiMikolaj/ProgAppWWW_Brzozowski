# Laboratorium 9 (v1.8)

## Uruchomienie projektu

1. Skopiuj folder `lab9` do `htdocs` w XAMPP i uruchom Apache oraz MySQL.
2. W folderze `lab9` zainstaluj zależności PHP przez Composera:
   ```
   composer install
   ```
3. W phpMyAdmin utwórz bazę `moja_strona_lab9` i zaimportuj pliki:
   - `sql/schema.sql`
   - `sql/seed.sql`
   - `sql/08_admin.sql`
4. Utwórz w MySQL trzech użytkowników z osobnymi uprawnieniami:
   - `cms_reader` - tylko `SELECT` na `moja_strona_lab9.page_list`
   - `admin` - `SELECT, INSERT, UPDATE, DELETE` na `moja_strona_lab9.page_list`
   - `cms_auth` - `SELECT, UPDATE` na `moja_strona_lab9.admin_accounts`
5. Dodaj lokalnie konto administratora w tabeli `admin_accounts` (np. login `admin`, email `admin@sm.test` i hasło zahashowane przez `password_hash` z `PASSWORD_DEFAULT`).
6. Skopiuj pliki `*.example.php` jako zwykłe `.php` i uzupełnij w nich swoje dane:
   - `cfg.example.php` jako `cfg.php`
   - `cfg_mail.example.php` jako `cfg_mail.php`
   - `cfg_auth.example.php` jako `cfg_auth.php`
   - `admin/cfg_admin.example.php` jako `admin/cfg_admin.php`
7. Uruchom Mailpit w osobnym terminalu:
   ```
   mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
   ```
   Skrzynka testowa działa pod adresem `http://127.0.0.1:8025`.
8. Strona sklepu działa pod `http://localhost/lab9/index.php`, a panel pod `http://localhost/lab9/admin/admin.php`.


## Sprawdzenie działania przed i po zmianach

### 1. Widoki i katalog
- Kroki: Otwarto stronę główną, Filmy i sprawdzono ładowanie stylów oraz zapytania AJAX do `status.php`. Następnie otwarto nieistniejący alias (`index.php?idp=brak`) i przetestowano filtrowanie oraz zapis wyboru produktu w `lab4.php`.
- Oczekiwany wynik: Strona główna, Filmy, style i AJAX do status.php działają. Nieznany alias daje 404. Katalog filtruje produkty i zapamiętuje wybór.
- Wynik przed zmianami: Działa zgodnie z oczekiwaniami (nieznany alias zwrócił 404, wybór w katalogu został zapamiętany).
- Wynik po zmianach: Działa zgodnie z oczekiwaniami, brak różnic względem stanu wyjściowego.

### 2. Edycja i dostęp do CMS
- Kroki: W panelu `admin/admin.php` zapisano podstronę jako szkic, sprawdzono menu publiczne, następnie opublikowano podstronę. Po wylogowaniu otwarto ponownie ten sam adres edycji.
- Oczekiwany wynik: Zapisz treść szkicu. Strona pojawia się w menu dopiero po publikacji. Po wylogowaniu ten sam adres edycji nie pokazuje formularza.
- Wynik przed zmianami: Działa zgodnie z oczekiwaniami.
- Wynik po zmianach: Działa zgodnie z oczekiwaniami, brak różnic względem stanu wyjściowego.

### 3. Kontakt i poczta
- Kroki: Wysłano poprawne zgłoszenie na `index.php?idp=kontakt`, sprawdzono zakładkę Sieć i Mailpit, a potem odświeżono stronę. Następnie zatrzymano Mailpit, odczekano limit 30 s i wysłano formularz ponownie. Po teście ponownie uruchomiono Mailpit.
- Oczekiwany wynik: Poprawne zgłoszenie daje 303 i jedną wiadomość w Mailpit. Odświeżenie nie ponawia wysyłki. Przy wyłączonym Mailpit po upływie limitu widzisz 503. Włącz pocztę po próbie.
- Wynik przed zmianami: Działa zgodnie z oczekiwaniami (POST 303, 1 nowa wiadomość w Mailpit, przy wyłączonym Mailpit zwrócono 503).
- Wynik po zmianach: Działa zgodnie z oczekiwaniami, brak różnic względem stanu wyjściowego.

### 4. Reset hasła i sesja
- Kroki: W pierwszym oknie przeglądarki zalogowano się do CMS i zapisano wybór produktu w `lab4.php`. W oknie prywatnym zresetowano hasło przez `reset_hasla.php`, sprawdzono ponowne użycie linku oraz logowanie nowym hasłem, a potem odświeżono pierwsze okno.
- Oczekiwany wynik: Zaloguj się i zapisz wybór w katalogu w pierwszym profilu przeglądarki. W drugim zresetuj hasło. Użyty link daje 400, nowe hasło działa. W pierwszym profilu po odświeżeniu dostęp do panelu znika, wybór zostaje.
- Wynik przed zmianami: Działa zgodnie z oczekiwaniami (użyty link zwrócił 400, stara sesja straciła dostęp do CMS, wybór w katalogu został).
- Wynik po zmianach: Działa zgodnie z oczekiwaniami, brak różnic względem stanu wyjściowego.

### 5. Błąd danych przy edycji
- Kroki: W zalogowanym panelu otwarto ręcznie adres edycji z parametrem `id=0` i sprawdzono kod HTTP w zakładce Sieć oraz stan tabeli `page_list`.
- Oczekiwany wynik: W zalogowanym panelu otwórz własny adres edycji z id równym 0. Serwer odrzuca ten identyfikator kodem 400. Treści w bazie pozostają bez zmian
- Wynik przed zmianami: Działa zgodnie z oczekiwaniami (zwrócono kod 400, baza bez zmian).
- Wynik po zmianach: Działa zgodnie z oczekiwaniami, brak różnic względem stanu wyjściowego.

### 6. Start z czystej kopii
- Kroki: Sklonowano repozytorium do nowego katalogu, wykonano composer install, odtworzono pliki konfiguracyjne na podstawie *.example.php oraz zweryfikowano działanie bazy, konta administratora i serwera Mailpit zgodnie z README.
- Oczekiwany wynik: W nowej kopii z Git wykonaj composer install. Odtwórz bazę, konto, konfiguracje i pocztę według README. Sklep, panel i wysyłka działają z tej kopii.
- Wynik po zmianach: Działa zgodnie z oczekiwaniami — sklep, logowanie do panelu oraz wysyłka formularza do Mailpit uruchomiły się bez błędów.


## Porządkowanie kodu (v1.8)

- W zmienianych plikach (`contact.php`, `admin/admin.php`) zastosowano styl PHP-FIG: wcięcia na 4 spacje bez tabulatorów, jedna instrukcja w wierszu oraz klamra otwierająca `{` funkcji w nowym wierszu.
- W `contact.php` wydzielono funkcję `WalidujDaneKontaktu()`, która sprawdza typy danych, format adresu e-mail i długości pól. Funkcja `WyslijMailKontakt()` korzysta z jej wyniku do wyświetlenia błędu (400) albo wysłania wiadomości przez SMTP.
- Funkcja `SprawdzSesjeAdmina()` (sprawdzająca zalogowanie i `session_version`) była już wydzielona w Lab 8, dlatego zamiast niej w `admin/admin.php` usunięto powtórzenie w zapisie podstron — wydzielono funkcję `WalidujDanePodstrony()`, która wspólnie waliduje tytuł, status i oczyszcza treść przez HTMLPurifier dla akcji `zapisz_edycje` oraz `zapisz_dodanie`. Dzięki temu reguły walidacji i limit 60 000 bajtów są w jednym miejscu.
- Dodano komentarze PHPDoc (`/** ... */`) z opisem parametrów, zwracanych wartości i skutków ubocznych dla kluczowych funkcji `WalidujDaneKontaktu()`, `WyslijMailKontakt()`, `PrzypomnijHaslo()`, `SprawdzSesjeAdmina()`, `WalidujDanePodstrony()` oraz `EdytujPodstrone()`.


## Przepływ danych (cztery wybrane żądania)

### 1. Odczyt podstrony
- Metoda i adres: GET index.php?idp=alias (domyślnie glowna).
- Pola wejściowe: parametr idp z tablicy GET.
- Sprawdzenie danych: index.php sprawdza czy parametr jest tekstem, usuwa białe znaki i weryfikuje format aliasu (małe litery, cyfry, łącznik). Pliki PHP dołączane są wyłącznie ze stałych ścieżek, a alias wskazuje rekord w bazie.
- Operacja na bazie: funkcja PokazPodstrone() z pliku showpage.php wykonuje zapytanie SELECT z prepare() i execute() na tabeli page_list dla danego aliasu i status = 1 (użytkownik cms_reader).
- Wynik: przy znalezieniu strony serwer zwraca kod 200 (tytuł kodowany przez htmlspecialchars(), treść wcześniej oczyszczona przez HTMLPurifier); przy błędnym aliasie lub braku opublikowanej strony zwraca 404.

### 2. Zapis edycji w CMS
- Metoda i adres: POST admin/admin.php?akcja=edytuj&id=numer.
- Pola wejściowe: akcja (zapisz_edycje), csrf_admin, id, page_title, page_content, status.
- Sprawdzenie danych: najpierw SprawdzSesjeAdmina() sprawdza zalogowanie i zgodność session_version, potem weryfikowany jest token CSRF (hash_equals), poprawność id (liczba całkowita >= 1) oraz funkcja WalidujDanePodstrony() sprawdzająca tytuł (1-255 znaków), status i czyszcząca HTML przez OczyscHtml() (HTMLPurifier, limit 60 000 bajtów).
- Operacja na bazie: zapytanie SELECT sprawdza czy rekord istnieje i czy nie wyłączamy strony glowna, a następnie UPDATE na page_list przez prepare() i execute() (użytkownik admin) zapisuje zmiany.
- Wynik: po zapisie ustawiany jest komunikat w sesji i przekierowanie 303 na listę podstron; w razie błędu zwracany jest kod 403 (brak sesji lub CSRF), 400 (błędne dane), 404 (brak rekordu) albo 409 (próba wyłączenia strony glowna).

### 3. Wysyłka formularza kontaktowego
- Metoda i adres: POST index.php?idp=kontakt.
- Pola wejściowe: csrf_kontakt, email, temat, tresc.
- Sprawdzenie danych: WyslijMailKontakt() w contact.php weryfikuje token CSRF, limit 30 sekund w sesji oraz wywołuje WalidujDaneKontaktu() (sprawdzenie typów, poprawności adresu e-mail, długości tematu 3-120 i treści 10-2000).
- Operacja na poczcie: WyslijWiadomoscSmtp() wysyła wiadomość przez PHPMailer na lokalny serwer SMTP (Mailpit). Adres nadawcy i odbiorcy pochodzi z cfg_mail.php, a e-mail klienta trafia wyłącznie do pola Reply-To.
- Wynik: sukces zapisuje czas próby i komunikat w sesji oraz robi przekierowanie 303 (PRG); błąd zwraca 403 (CSRF), 429 (zbyt częsta wysyłka), 400 (błąd walidacji z zachowaniem pól) lub 503 (awaria poczty).

### 4. Ustawienie nowego hasła
- Metoda i adres: POST reset_hasla.php (po wcześniejszym otwarciu linku GET reset_hasla.php?token=kod).
- Pola wejściowe: csrf_reset, token, haslo, haslo_powtorz.
- Sprawdzenie danych: weryfikacja tokenu CSRF, formatu kodu resetu (64 znaki szesnastkowe), zgodności obu haseł oraz długości hasła (od 12 znaków do 72 bajtów).
- Operacja na bazie: jedno zapytanie UPDATE na tabeli admin_accounts przez prepare() i execute() (użytkownik cms_auth). Przy zgodnym skrócie SHA-256 i ważnym terminie (reset_expires_at > UTC_TIMESTAMP()) zapisuje nowy hash hasła, zeruje pola resetu do NULL i zwiększa session_version o 1.
- Wynik: jeśli zaktualizowano 1 wiersz, następuje przekierowanie 303 na stronę logowania; przy błędnym, zużytym lub wygasłym tokenie (albo słabym haśle) zwracany jest kod 400, a przy błędnym CSRF kod 403.

## Zapytania SQL, użycie LIMIT i plan EXPLAIN

### 1. Pobranie strony po aliasie (showpage.php)
- Zapytanie: SELECT z warunkiem WHERE alias = :alias AND status = 1 LIMIT 1.
- Oczekiwana liczba wierszy: 0 lub 1.
- Co to zapewnia: kolumna alias ma klucz unikalny (uq_alias), więc porównanie przez równość może wskazać najwyżej jeden wiersz. Dodatkowo LIMIT 1 jawnie ogranicza wynik odczytu do jednego rekordu, a warunek status = 1 odfiltrowuje szkice.

### 2. Lista stron w menu (includes/naglowek.php)
- Zapytanie: SELECT z warunkiem WHERE status = 1 ORDER BY id.
- Oczekiwana liczba wierszy: wszystkie opublikowane podstrony (0 lub więcej).
- Co to zapewnia: brak LIMIT pozwala wyświetlić całe menu bez ucinania pozycji, warunek status = 1 ukrywa szkice, a ORDER BY id utrzymuje stałą kolejność linków.

### 3. Zapis edycji podstrony po id (admin/admin.php)
- Zapytanie: UPDATE page_list SET ... WHERE id = :id (analogicznie przy DELETE).
- Oczekiwana liczba zmienionych wierszy: 0 lub 1.
- Co to zapewnia: o wyborze rekordu przy zapisie decyduje warunek WHERE z porównaniem równości dla kolumny id, która jest kluczem głównym (PRIMARY KEY), więc w bazie istnieje maksymalnie jeden taki wiersz.

### Plan wykonania (EXPLAIN)
Dla zapytania odczytującego opublikowaną stronę po aliasie (EXPLAIN SELECT id, alias, page_title, page_content FROM page_list WHERE alias = 'glowna' AND status = 1 LIMIT 1):
- Wartość w kolumnie key: uq_alias (type: const, rows: 1).
- Wyjaśnienie: baza wybrała unikalny indeks uq_alias założony na kolumnie alias, dzięki czemu od razu odnalazła jeden konkretny wiersz bez przeglądania całej tabeli.

## Struktura plików projektu

- Widoki publiczne: index.php (główny widok sklepu i podstron), lab4.php (katalog produktów), includes/naglowek.php (menu i nagłówek), includes/produkty.php (dane katalogu), status.php (odpowiedź AJAX), css/style.css, js/main.js, js/lab3.js.
- Dostęp do bazy danych: cfg.php (połączenie cms_reader do odczytu podstron), cfg_auth.php (połączenie cms_auth do kont i resetu hasła), admin/cfg_admin.php (połączenie admin do edycji CMS), showpage.php (pobieranie opublikowanych podstron z page_list) oraz szablony *.example.php i skrypty w folderze sql/.
- Panel CMS i logowanie: admin/admin.php (logowanie, lista, dodawanie, edycja i usuwanie podstron), reset_hasla.php (obsługa linków resetujących i ustawianie nowego hasła).
- Wysyłka poczty: contact.php (formularz kontaktowy, walidacja, wysyłka SMTP przez PHPMailer i generowanie linku resetu), cfg_mail.php (ustawienia lokalnego SMTP Mailpit i adres aplikacji).
