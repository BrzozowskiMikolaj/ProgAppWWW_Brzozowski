# Laboratorium 7 (v1.6)

## Instrukcja uruchomienia
1. Skopiuj katalog `lab7` do `htdocs` w XAMPP.
2. Uruchom usługi **Apache** oraz **MySQL** w panelu XAMPP.
3. Zainstaluj zależności (HTML Purifier) w katalogu `lab7` poleceniem `composer install` (lub `composer require ezyang/htmlpurifier`).
4. W phpMyAdmin zaimportuj `sql/schema.sql` oraz `sql/seed.sql` do bazy `moja_strona`.
5. Utwórz dwa konta bazodanowe:
   - tylko do odczytu (`SELECT` na `moja_strona.page_list`) dla publicznego `cfg.php`,
   - administracyjne (`SELECT, INSERT, UPDATE, DELETE` na `moja_strona.page_list`) dla `admin/cfg_admin.php`.
6. Skopiuj `cfg.example.php` jako `cfg.php` oraz `admin/cfg_admin.example.php` jako `admin/cfg_admin.php` i uzupełnij dane dostępu (w tym skrót hasła z `password_hash()`).
7. Otwórz sklep pod adresem `http://localhost/lab7/index.php` oraz panel CMS pod `http://localhost/lab7/admin/admin.php`.

## Pseudokod obsługi zapisu (POST)
## Pseudokod obsługi zapisu (POST)

```text
Uruchom sesję (HttpOnly, SameSite=Lax, Secure przy HTTPS)
W bloku try:
    Wczytaj konfigurację admina (admin/cfg_admin.php) i HTML Purifier

    Jeśli metoda żądania == POST:
        1. [SPRAWDZENIE CSRF]
           Jeśli brak $_POST['csrf_admin'] lub hash_equals($_SESSION['csrf_admin'],$_POST['csrf_admin']) == false:
               ustaw HTTP 403, przerwij operację (brak zmian w bazie)

        2. Jeśli akcja == 'zaloguj':
           Sprawdź typ login/hasło (błąd -> HTTP 400)
           Zweryfikuj login oraz password_verify(hasło, skrót):
               sukces -> session_regenerate_id(true), ustaw $_SESSION['admin_zalogowany'] = true,
                         wygeneruj nowy token $_SESSION['csrf_admin'], przekieruj HTTP 303 (PRG)
               błąd   -> wyświetl formularz z komunikatem „Nieprawidłowy login lub hasło”

        3. [SPRAWDZENIE UPRAWNIEŃ NA SERWERZE – przed każdą operacją zapisu/wylogowania]
           Jeśli brak $_SESSION['admin_zalogowany'] lub wartość != true:
               ustaw HTTP 403, przerwij operację (brak zmian w bazie)

        4. Jeśli akcja == 'wyloguj':
           Usuń $_SESSION['admin_zalogowany'] i$_SESSION['csrf_admin'] (zachowaj wybór z lab4.php)
           Przekieruj HTTP 303 na admin.php

        5. Jeśli akcja == 'zapisz_dodanie' / 'zapisz_edycje' / 'potwierdz_usuniecie':
           - Zweryfikuj typy, formaty i limity danych (błąd -> HTTP 400)
           - Dla dodania i edycji: oczyść treść HTML przez HTML Purifier (pusta lub > 60 000 B -> HTTP 400)
           - Dla edycji i usunięcia: sprawdź istnienie rekordu po id (brak -> HTTP 404)
           - Sprawdź ochronę strony 'glowna' przed usunięciem i wyłączeniem (naruszenie -> HTTP 409)
           - Wykonaj zapytanie parametryzowane PDO (INSERT / UPDATE WHERE id = :id / DELETE WHERE id = :id)
             (duplikat aliasu UNIQUE w INSERT -> HTTP 409)
           - Zapisz komunikat sukcesu w sesji i przekieruj HTTP 303 na listę (PRG -> GET 200)

W bloku catch (PDOException):
    Zapisz szczegóły błędu w lokalnym logu (error_log)
    Ustaw HTTP 500 i wyświetl ogólny komunikat bez danych technicznych
```
## Wyniki prób

### Dostęp do panelu
* **Oczekiwany wynik:** Bez logowania widać formularz, a nie listę ani edytor. Bezpośredni POST
  dodania, edycji i usunięcia daje 403; baza pozostaje bez zmian.
* **Rzeczywisty wynik:** zgodny z oczekiwanym

### Logowanie i sesja
* **Oczekiwany wynik:** Błędne hasło ponownie pokazuje formularz i nie ustawia flagi. Poprawne
  logowanie zmienia id sesji i otwiera panel. Po wylogowaniu zapis jest
  zablokowany, a wcześniejszy wybór w katalogu pozostaje.
* **Rzeczywisty wynik:** zgodny z oczekiwanym

### Dodanie i publikacja
* **Oczekiwany wynik:** Dodaj szkic, potem go opublikuj. Zmieniają się menu i dostępność adresu
  publicznego. Powtórzony alias daje 409 bez utworzenia rekordu.
* **Rzeczywisty wynik:** zgodny z oczekiwanym

### Edycja i odświeżenie
* **Oczekiwany wynik:** Zmień tytuł i treść. Id i alias pozostają te same. Widać POST 303, potem
  GET 200; odświeżenie nie ponawia operacji. Zapis niezmienionych pól też
  kończy się sukcesem.
* **Rzeczywisty wynik:** zgodny z oczekiwanym

### Usuwanie i strona główna
* **Oczekiwany wynik:** GET i anulowanie nie usuwają. Potwierdzony POST usuwa tylko wskazany
  rekord. Usunięcie lub wyłączenie glowna daje 409. Inne strony działają.
* **Rzeczywisty wynik:** zgodny z oczekiwanym

### Walidacja i token CSRF
* **Oczekiwany wynik:** Sprawdź pusty tytuł, id równe 0, tablicę zamiast id i niepoprawny alias: 400.
  Nieistniejące dodatnie id: 404. Brak lub zmiana tokenu: 403. Dane nie
  zmieniają się.
* **Rzeczywisty wynik:** zgodny z oczekiwanym

### Treść HTML i stare funkcje
* **Oczekiwany wynik:** Próba wstawienia skryptu, zdarzenia onclick i zamknięcia textarea nie
  uruchamia kodu w panelu ani sklepie. Zachowane są polskie znaki, trzy filmy,
  AJAX i katalog z sesją.
* **Rzeczywisty wynik:** zgodny z oczekiwanym

### Awaria połączenia panelu
* **Oczekiwany wynik:** Błędny port w cfg_admin.php daje 500 bez szczegółów technicznych.
  Publiczny odczyt przez cfg.php nadal działa. Przywróć port po próbie.
* **Rzeczywisty wynik:** zgodny z oczekiwanym
