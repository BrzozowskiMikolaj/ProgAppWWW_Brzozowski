# Laboratorium 8 (v1.7)

## Uruchomienie projektu

1. Skopiuj folder `lab8` do `htdocs` w XAMPP i uruchom Apache oraz MySQL.
2. W folderze `lab8` zainstaluj zależności PHP przez Composera:
   ```
   composer install
   ```
3. W phpMyAdmin utwórz bazę `moja_strona_lab8` i zaimportuj pliki:
   - `sql/schema.sql`
   - `sql/seed.sql`
   - `sql/08_admin.sql`
4. Utwórz w MySQL trzech użytkowników z osobnymi uprawnieniami:
   - `cms_reader` - tylko `SELECT` na `moja_strona_lab8.page_list`
   - `admin` - `SELECT, INSERT, UPDATE, DELETE` na `moja_strona_lab8.page_list`
   - `cms_auth` - `SELECT, UPDATE` na `moja_strona_lab8.admin_accounts`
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
8. Strona sklepu działa pod `http://localhost/lab8/index.php`, a panel pod `http://localhost/lab8/admin/admin.php`.

## Połączenia PDO

- `cfg.php` (`$pdo`) - odczyt opublikowanych podstron z `page_list` na stronie publicznej.
- `admin/cfg_admin.php` (`$pdoAdmin`) - odczyt, dodawanie, edycja i usuwanie podstron z `page_list` w panelu CMS. - `cfg_auth.php` (`$pdoAuth`) - logowanie administratora, sprawdzanie `session_version` oraz obsługa resetu hasła w tabeli `admin_accounts`.

## Przebieg kontaktu i resetu hasła

### Formularz kontaktowy (`index.php?idp=kontakt`)
1. Wejście metodą GET uruchamia sesję, generuje token CSRF i wyświetla formularz z `PokazKontakt()`.
2. Wysłanie formularza metodą POST wywołuje `WyslijMailKontakt()` z `contact.php`:
   - brak lub błędny token CSRF zwraca kod 403,
   - ponowna wysyłka przed upływem 30 sekund zwraca kod 429,
   - błędny email, zła długość tematu (3-120) lub treści (10-2000) albo przesłanie tablicy zwraca kod 400 i wraca do formularza z zachowaniem wpisanych pól,
   - po walidacji wiadomość jest wysyłana przez PHPMailer na lokalny SMTP (From i To z `cfg_mail.php`, adres klienta w Reply-To, stały temat w nagłówku),
   - jeśli Mailpit nie działa, błąd trafia do logu, a użytkownik dostaje kod 503 i ogólny komunikat,
   - po udanej wysyłce zapisywany jest czas próby i komunikat w sesji, a potem następuje przekierowanie 303 (PRG) na GET.

### Reset hasła (`reset_hasla.php`)
1. Prośba o link (POST obsługiwany przez `PrzypomnijHaslo()`):
   - sprawdzany jest token CSRF (403), limit 30 sekund w sesji (429) i poprawność adresu email (400),
   - jeśli adres jest w `admin_accounts`, losowany jest kod przez `bin2hex(random_bytes(32))`, w bazie zapisuje się jego hash SHA-256 i czas ważności 15 minut w UTC, a na email konta wysyłany jest link `reset_hasla.php?token=...`,
   - przy awarii SMTP błąd trafia tylko do logu bez treści maila,
   - zawsze zwracane jest przekierowanie 303 i ten sam komunikat po GET, niezależnie od tego czy konto istnieje.
2. Ustawienie nowego hasła:
   - na stronie ustawione są nagłówki `Cache-Control: no-store` i `Referrer-Policy: no-referrer`,
   - wejście przez GET z poprawnym i ważnym kodem pokazuje formularz nowego hasła bez zużywania linku; błędny, zużyty lub wygasły kod daje 400,
   - wysłanie POST sprawdza CSRF (403), format kodu (64 znaki hex), zgodność haseł i długość (12 znaków do 72 bajtów, inaczej 400),
   - jednym zapytaniem UPDATE zapisywany jest nowy hash hasła, pola resetu są czyszczone do NULL, a `session_version` rośnie o 1 (pod warunkiem zgodności hasha kodu i terminu ważności większego niż `UTC_TIMESTAMP()`),
   - jeśli zmienił się 1 wiersz, następuje przekierowanie 303 na logowanie; w przeciwnym razie zwracany jest kod 400.

## Wyniki prób

### 1. Kontakt i odświeżenie
- Kroki: Wysłano wiadomość z polskimi znakami przez `index.php?idp=kontakt`, sprawdzono zakładkę Sieć i Mailpit, a potem odświeżono stronę.
- Oczekiwany wynik: Wyślij wiadomość z polskimi znakami. Jest jeden e-mail z poprawnymi From, To i Reply-To. Po POST 303 następuje GET; odświeżenie nie wysyła drugi raz.
- Rzeczywisty wynik: Zgodny z oczekiwanym.

### 2. Błędy i awaria poczty
- Kroki: Wysłano błędny email i puste pole, zmodyfikowano token CSRF w Inspektorze, wysłano drugą wiadomość od razu po pierwszej, a na koniec zatrzymano Mailpit i wysłano formularz po upływie 30 sekund.
- Oczekiwany wynik: Błędny e-mail lub puste pole: 400. Brak CSRF: 403. Zbyt szybka ponowna wysyłka: 429. Przy wyłączonym Mailpit, po upływie limitu, kontakt daje 503.
- Rzeczywisty wynik: Zgodny z oczekiwanym.

### 3. Prośba o link
- Kroki: W `reset_hasla.php` wysłano prośbę dla istniejącego konta (`admin@sm.test`) i po 30 sekundach dla nieistniejącego adresu. Sprawdzono Mailpit i tabelę `admin_accounts`.
- Oczekiwany wynik: Znany i nieznany adres dają ten sam komunikat i kod odpowiedzi. Mailpit odbiera link tylko dla istniejącego konta. W bazie jest skrót kodu; w wiadomości nie ma hasła.
- Rzeczywisty wynik: Zgodny z oczekiwanym.

### 4. Zmiana hasła i sesja
- Kroki: Zalogowano się do panelu i wybrano produkt w `lab4.php`. Otwarto link resetujący dwa razy przez GET, a następnie ustawiono nowe hasło. Sprawdzono logowanie starym i nowym hasłem oraz wcześniejszą sesję.
- Oczekiwany wynik: Dwa wejścia przez GET nie zużywają linku. Po zmianie stare hasło jest odrzucane, a nowe pozwala się zalogować. Sesja sprzed resetu traci dostęp do CMS, ale zachowuje wybór produktu.
- Rzeczywisty wynik: Zgodny z oczekiwanym.

### 5. Ważność linku
- Kroki: Sprawdzono ponowne użycie zużytego linku, użycie starego linku po wygenerowaniu nowego oraz ręcznie cofnięto `reset_expires_at` w bazie na datę z przeszłości.
- Oczekiwany wynik: Użyty i zastąpiony link dają 400. Ustaw lokalnie termin ważności na czas przeszły. Próba z wygasłym linkiem też daje 400 i nie zmienia hasła.
- - Rzeczywisty wynik: Zgodny z oczekiwanym.


### 6. Funkcje z poprzednich zajęć
- Kroki: Przetestowano edycję i dodawanie podstron w panelu, ukrycie szkicu na stronie głównej, działanie `lab4.php`, filmów oraz AJAX. Po testach przywrócono dane i uruchomiono Mailpit.
- Oczekiwany wynik: Panel nadal zapisuje podstrony, szkic jest ukryty, a katalog, filmy i AJAX działają. Przywróć ustawienia i dane testowe po próbach.
- Rzeczywisty wynik: Zgodny z oczekiwanym.
