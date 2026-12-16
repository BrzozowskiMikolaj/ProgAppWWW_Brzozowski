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
- Wynik po zmianach: (do uzupełnienia)

### 2. Edycja i dostęp do CMS
- Kroki: W panelu `admin/admin.php` zapisano podstronę jako szkic, sprawdzono menu publiczne, następnie opublikowano podstronę. Po wylogowaniu otwarto ponownie ten sam adres edycji.
- Oczekiwany wynik: Zapisz treść szkicu. Strona pojawia się w menu dopiero po publikacji. Po wylogowaniu ten sam adres edycji nie pokazuje formularza.
- Wynik przed zmianami: Działa zgodnie z oczekiwaniami.
- Wynik po zmianach: (do uzupełnienia)

### 3. Kontakt i poczta
- Kroki: Wysłano poprawne zgłoszenie na `index.php?idp=kontakt`, sprawdzono zakładkę Sieć i Mailpit, a potem odświeżono stronę. Następnie zatrzymano Mailpit, odczekano limit 30 s i wysłano formularz ponownie. Po teście ponownie uruchomiono Mailpit.
- Oczekiwany wynik: Poprawne zgłoszenie daje 303 i jedną wiadomość w Mailpit. Odświeżenie nie ponawia wysyłki. Przy wyłączonym Mailpit po upływie limitu widzisz 503. Włącz pocztę po próbie.
- Wynik przed zmianami: Działa zgodnie z oczekiwaniami (POST 303, 1 nowa wiadomość w Mailpit, przy wyłączonym Mailpit zwrócono 503).
- Wynik po zmianach: (do uzupełnienia)

### 4. Reset hasła i sesja
- Kroki: W pierwszym oknie przeglądarki zalogowano się do CMS i zapisano wybór produktu w `lab4.php`. W oknie prywatnym zresetowano hasło przez `reset_hasla.php`, sprawdzono ponowne użycie linku oraz logowanie nowym hasłem, a potem odświeżono pierwsze okno.
- Oczekiwany wynik: Zaloguj się i zapisz wybór w katalogu w pierwszym profilu przeglądarki. W drugim zresetuj hasło. Użyty link daje 400, nowe hasło działa. W pierwszym profilu po odświeżeniu dostęp do panelu znika, wybór zostaje.
- Wynik przed zmianami: Działa zgodnie z oczekiwaniami (użyty link zwrócił 400, stara sesja straciła dostęp do CMS, wybór w katalogu został).
- Wynik po zmianach: (do uzupełnienia)

### 5. Błąd danych przy edycji
- Kroki: W zalogowanym panelu otwarto ręcznie adres edycji z parametrem `id=0` i sprawdzono kod HTTP w zakładce Sieć oraz stan tabeli `page_list`.
- Oczekiwany wynik: W zalogowanym panelu otwórz własny adres edycji z id równym 0. Serwer odrzuca ten identyfikator kodem 400. Treści w bazie pozostają bez zmian
- Wynik przed zmianami: Działa zgodnie z oczekiwaniami (zwrócono kod 400, baza bez zmian).
- Wynik po zmianach: (do uzupełnienia)


## Porządkowanie kodu (v1.8)

- W zmienianych plikach (`contact.php`, `admin/admin.php`) zastosowano styl PHP-FIG: wcięcia na 4 spacje bez tabulatorów, jedna instrukcja w wierszu oraz klamra otwierająca `{` funkcji w nowym wierszu.
- W `contact.php` wydzielono funkcję `WalidujDaneKontaktu()`, która sprawdza typy danych, format adresu e-mail i długości pól. Funkcja `WyslijMailKontakt()` korzysta z jej wyniku do wyświetlenia błędu (400) albo wysłania wiadomości przez SMTP.
- Funkcja `SprawdzSesjeAdmina()` (sprawdzająca zalogowanie i `session_version`) była już wydzielona w Lab 8, dlatego zamiast niej w `admin/admin.php` usunięto powtórzenie w zapisie podstron — wydzielono funkcję `WalidujDanePodstrony()`, która wspólnie waliduje tytuł, status i oczyszcza treść przez HTMLPurifier dla akcji `zapisz_edycje` oraz `zapisz_dodanie`. Dzięki temu reguły walidacji i limit 60 000 bajtów są w jednym miejscu.
- Dodano komentarze PHPDoc (`/** ... */`) z opisem parametrów, zwracanych wartości i skutków ubocznych dla kluczowych funkcji `WalidujDaneKontaktu()`, `WyslijMailKontakt()`, `PrzypomnijHaslo()`, `SprawdzSesjeAdmina()`, `WalidujDanePodstrony()` oraz `EdytujPodstrone()`.
