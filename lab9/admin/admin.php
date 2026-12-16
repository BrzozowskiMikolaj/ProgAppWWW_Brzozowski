<?php

$czyHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $czyHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

if (empty($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Usuwa z sesji wyłącznie klucze związane z logowaniem do panelu CMS.
 *
 * Skutek uboczny: modyfikuje $_SESSION, nie naruszając danych katalogu (lab4.php).
 *
 * @return void
 */
function WyczyscStanLogowaniaPanelu(): void
{
    unset(
        $_SESSION['admin_zalogowany'],
        $_SESSION['admin_id'],
        $_SESSION['admin_session_version']
    );
}

/**
 * Sprawdza, czy administrator jest zalogowany i czy jego session_version zgadza się z bazą.
 *
 * Skutek uboczny: wykonuje zapytanie SELECT na tabeli admin_accounts; w razie niezgodności
 * czyści stan logowania panelu w sesji.
 *
 * @param PDO $pdoAuth Połączenie PDO z uprawnieniem SELECT na admin_accounts.
 * @return bool True, gdy sesja administratora jest aktywna i aktualna; inaczej false.
 */
function SprawdzSesjeAdmina(PDO $pdoAuth): bool
{
    if (
        empty($_SESSION['admin_zalogowany'])
        || !isset($_SESSION['admin_id'], $_SESSION['admin_session_version'])
    ) {
        return false;
    }

    $adminId = filter_var($_SESSION['admin_id'], FILTER_VALIDATE_INT);
    $sesjaWersja = filter_var($_SESSION['admin_session_version'], FILTER_VALIDATE_INT);
    if (!$adminId || $adminId < 1 || !$sesjaWersja || $sesjaWersja < 1) {
        WyczyscStanLogowaniaPanelu();
        return false;
    }

    $stmt = $pdoAuth->prepare('SELECT session_version FROM admin_accounts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $adminId]);
    $konto = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($konto === false || (int) $konto['session_version'] !== (int) $sesjaWersja) {
        WyczyscStanLogowaniaPanelu();
        return false;
    }

    return true;
}

/**
 * Oczyszcza kod HTML podstrony za pomocą HTMLPurifier (z dozwolonym iframe YouTube).
 *
 * @param string $html Surowa treść HTML z formularza CMS.
 * @return string Oczyszczony i przycięty kod HTML.
 */
function OczyscHtml(string $html): string
{
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Core.Encoding', 'UTF-8');
    $config->set('Attr.EnableID', true);
    $config->set('HTML.SafeIframe', true);
    $config->set('URI.SafeIframeRegexp', '%^https://www\.youtube\.com/embed/[A-Za-z0-9_-]+(\?.*)?$%');
    $config->set('Attr.AllowedFrameTargets', ['_blank']);

    $purifier = new HTMLPurifier($config);
    return trim($purifier->purify($html));
}

/**
 * Waliduje wspólne pola formularza podstrony (tytuł, treść HTML i status) oraz oczyszcza HTML.
 *
 * @param mixed $tytulRaw  Surowa wartość pola page_title z POST.
 * @param mixed $trescRaw  Surowa wartość pola page_content z POST.
 * @param mixed $statusRaw Surowa wartość pola status z POST (null lub '1').
 * @return array{poprawne: bool, blad: string, dane: array{page_title: string, page_content: string, status: int}, tresc_oczyszczona: string}
 */
function WalidujDanePodstrony(mixed $tytulRaw, mixed $trescRaw, mixed $statusRaw): array
{
    $statusPoprawny = ($statusRaw === null || $statusRaw === '1');
    $status = ($statusRaw === '1') ? 1 : 0;
    $tytul = is_string($tytulRaw) ? trim($tytulRaw) : '';
    $tresc = is_string($trescRaw) ? $trescRaw : '';

    $wynik = [
        'poprawne' => false,
        'blad' => '',
        'dane' => [
            'page_title' => $tytul,
            'page_content' => $tresc,
            'status' => $status,
        ],
        'tresc_oczyszczona' => '',
    ];

    if (!is_string($tytulRaw) || !is_string($trescRaw) || !$statusPoprawny) {
        $wynik['blad'] = 'Nieprawidłowe dane formularza (400).';
        return $wynik;
    }

    if ($tytul === '' || mb_strlen($tytul, 'UTF-8') > 255) {
        $wynik['blad'] = 'Tytuł musi mieć od 1 do 255 znaków.';
        return $wynik;
    }

    $trescOczyszczona = OczyscHtml($tresc);
    if ($trescOczyszczona === '' || strlen($trescOczyszczona) > 60000) {
        $wynik['blad'] = 'Treść po oczyszczeniu musi być niepusta i mieścić się w 60 000 bajtów.';
        return $wynik;
    }

    $wynik['poprawne'] = true;
    $wynik['tresc_oczyszczona'] = $trescOczyszczona;
    return $wynik;
}

/**
 * Generuje kod HTML formularza logowania do panelu CMS.
 *
 * @param string $blad Opcjonalny komunikat błędu logowania.
 * @return string Gotowy fragment HTML formularza.
 */
function FormularzLogowania(string $blad = ''): string
{
    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
    $html = '<h2>Logowanie do panelu CMS</h2>';
    if ($blad !== '') {
        $html .= '<p class="komunikat-blad">' . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $html .= '<form action="admin.php" method="POST" class="formularz-cms">';
    $html .= '<input type="hidden" name="akcja" value="zaloguj">';
    $html .= '<input type="hidden" name="csrf_admin" value="' . $token . '">';
    $html .= '<label for="login">Login:</label>';
    $html .= '<input type="text" id="login" name="login" required>';
    $html .= '<label for="haslo">Hasło:</label>';
    $html .= '<input type="password" id="haslo" name="haslo" required>';
    $html .= '<button type="submit">Zaloguj</button>';
    $html .= '</form>';
    $html .= '<p class="akcje-cms"><a href="../reset_hasla.php">Nie pamiętam hasła</a></p>';

    return $html;
}

/**
 * Pobiera z bazy listę wszystkich podstron i zwraca tabelę HTML z akcjami.
 *
 * @param PDO $pdo Połączenie PDO z uprawnieniami do tabeli page_list.
 * @return string Gotowy fragment HTML z tabelą podstron.
 */
function ListaPodstron(PDO $pdo): string
{
    $stmt = $pdo->query('SELECT id, alias, page_title, status FROM page_list ORDER BY id');

    $html = '<h2>Lista podstron</h2>';
    $html .= '<p class="akcje-cms">';
    $html .= '<a href="admin.php?akcja=dodaj">Nowa podstrona</a>';
    $html .= '<a href="../index.php">Wróć do sklepu</a>';
    $html .= '</p>';

    $html .= '<table class="tabela-cms">';
    $html .= '<thead><tr>';
    $html .= '<th scope="col">ID</th>';
    $html .= '<th scope="col">Alias</th>';
    $html .= '<th scope="col">Tytuł</th>';
    $html .= '<th scope="col">Status</th>';
    $html .= '<th scope="col">Akcje</th>';
    $html .= '</tr></thead><tbody>';

    while ($wiersz = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id = (int) $wiersz['id'];
        $alias = htmlspecialchars($wiersz['alias'], ENT_QUOTES, 'UTF-8');
        $tytul = htmlspecialchars($wiersz['page_title'], ENT_QUOTES, 'UTF-8');
        $statusTekst = ((int) $wiersz['status'] === 1) ? 'Opublikowana (1)' : 'Szkic (0)';

        $html .= '<tr>';
        $html .= '<td>' . $id . '</td>';
        $html .= '<td>' . $alias . '</td>';
        $html .= '<td>' . $tytul . '</td>';
        $html .= '<td>' . $statusTekst . '</td>';
        $html .= '<td class="akcje-cms">';
        $html .= '<a href="admin.php?akcja=edytuj&amp;id=' . $id . '">Edytuj</a>';
        $html .= '<a href="admin.php?akcja=usun&amp;id=' . $id . '">Usuń</a>';
        $html .= '</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    return $html;
}

/**
 * Buduje formularz HTML dodawania lub edycji podstrony.
 *
 * @param string               $tryb Tryb pracy formularza ('edytuj' lub 'dodaj').
 * @param array<string, mixed> $dane Dane do wypełnienia pól formularza.
 * @param string               $blad Opcjonalny komunikat błędu walidacji.
 * @return string Gotowy fragment HTML formularza.
 */
function FormularzPodstrony(string $tryb, array $dane, string $blad = ''): string
{
    $czyEdycja = ($tryb === 'edytuj');
    $id = isset($dane['id']) ? (int) $dane['id'] : 0;
    $alias = htmlspecialchars($dane['alias'] ?? '', ENT_QUOTES, 'UTF-8');
    $tytul = htmlspecialchars($dane['page_title'] ?? '', ENT_QUOTES, 'UTF-8');
    $tresc = htmlspecialchars($dane['page_content'] ?? '', ENT_QUOTES, 'UTF-8');
    $zaznaczony = ((int) ($dane['status'] ?? 0) === 1) ? ' checked' : '';
    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');

    $naglowek = $czyEdycja ? 'Edycja podstrony (ID: ' . $id . ')' : 'Nowa podstrona';
    $actionUrl = $czyEdycja ? 'admin.php?akcja=edytuj&amp;id=' . $id : 'admin.php?akcja=dodaj';
    $akcjaPost = $czyEdycja ? 'zapisz_edycje' : 'zapisz_dodanie';
    $tekstPrzycisku = $czyEdycja ? 'Zapisz zmiany' : 'Dodaj podstronę';

    $html = '<h2>' . $naglowek . '</h2>';
    if ($blad !== '') {
        $html .= '<p class="komunikat-blad">' . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $html .= '<form action="' . $actionUrl . '" method="POST" class="formularz-cms">';
    $html .= '<input type="hidden" name="akcja" value="' . $akcjaPost . '">';
    if ($czyEdycja) {
        $html .= '<input type="hidden" name="id" value="' . $id . '">';
    }
    $html .= '<input type="hidden" name="csrf_admin" value="' . $token . '">';

    if ($czyEdycja) {
        $html .= '<label for="alias">Alias (bez możliwości zmiany):</label>';
        $html .= '<input type="text" id="alias" value="' . $alias . '" disabled>';
    } else {
        $html .= '<label for="alias">Alias (1–20 znaków: małe litery a-z, cyfry, łącznik):</label>';
        $html .= '<input type="text" id="alias" name="alias" value="' . $alias . '" maxlength="20" pattern="[a-z0-9-]{1,20}" required>';
    }

    $html .= '<label for="page_title">Tytuł podstrony:</label>';
    $html .= '<input type="text" id="page_title" name="page_title" value="' . $tytul . '" maxlength="255" required>';

    $html .= '<label for="page_content">Treść HTML:</label>';
    $html .= '<textarea id="page_content" name="page_content" rows="12" required>' . $tresc . '</textarea>';

    $html .= '<label class="pole-checkbox" for="status">';
    $html .= '<input type="checkbox" id="status" name="status" value="1"' . $zaznaczony . '> Opublikowana (widoczna w sklepie)';
    $html .= '</label>';

    $html .= '<div class="akcje-cms">';
    $html .= '<button type="submit">' . $tekstPrzycisku . '</button>';
    $html .= '<a href="admin.php?akcja=lista">Wróć do listy</a>';
    $html .= '</div>';
    $html .= '</form>';

    return $html;
}

/**
 * Pobiera podstronę do edycji i zwraca formularz edycji albo komunikat błędu.
 *
 * Skutek uboczny: ustawia kod HTTP 400 (błędne ID) lub 404 (brak rekordu).
 *
 * @param PDO                  $pdo      Połączenie PDO do tabeli page_list.
 * @param mixed                $id       Identyfikator podstrony z GET lub POST.
 * @param array<string, mixed> $danePost Dane zachowane po nieudanej walidacji POST.
 * @param string               $blad     Opcjonalny komunikat błędu.
 * @return string Gotowy fragment HTML widoku edycji.
 */
function EdytujPodstrone(PDO $pdo, mixed $id, array $danePost = [], string $blad = ''): string
{
    $id = filter_var($id, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        http_response_code(400);
        return '<h2>Edycja podstrony</h2><p class="komunikat-blad">Nieprawidłowe ID podstrony.</p><p><a href="admin.php">Wróć do listy</a></p>';
    }

    $stmt = $pdo->prepare('SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $strona = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($strona === false) {
        http_response_code(404);
        return '<h2>Edycja podstrony</h2><p class="komunikat-blad">Nie znaleziono podstrony o podanym ID.</p><p><a href="admin.php">Wróć do listy</a></p>';
    }

    if (!empty($danePost)) {
        $strona['page_title'] = $danePost['page_title'];
        $strona['page_content'] = $danePost['page_content'];
        $strona['status'] = $danePost['status'];
    }

    return FormularzPodstrony('edytuj', $strona, $blad);
}

/**
 * Zwraca formularz dodawania nowej podstrony.
 *
 * @param array<string, mixed> $danePost Dane zachowane po nieudanej walidacji POST.
 * @param string               $blad     Opcjonalny komunikat błędu.
 * @return string Gotowy fragment HTML formularza dodawania.
 */
function DodajNowaPodstrone(array $danePost = [], string $blad = ''): string
{
    $dane = [
        'alias' => $danePost['alias'] ?? '',
        'page_title' => $danePost['page_title'] ?? '',
        'page_content' => $danePost['page_content'] ?? '',
        'status' => $danePost['status'] ?? 0,
    ];

    return FormularzPodstrony('dodaj', $dane, $blad);
}

/**
 * Wyświetla ekran potwierdzenia usunięcia podstrony albo komunikat błędu.
 *
 * Skutek uboczny: ustawia kod HTTP 400 (błędne ID) lub 404 (brak rekordu).
 *
 * @param PDO    $pdo  Połączenie PDO do tabeli page_list.
 * @param mixed  $id   Identyfikator podstrony z GET lub POST.
 * @param string $blad Opcjonalny komunikat błędu.
 * @return string Gotowy fragment HTML ekranu potwierdzenia.
 */
function UsunPodstrone(PDO $pdo, mixed $id, string $blad = ''): string
{
    $id = filter_var($id, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        http_response_code(400);
        return '<h2>Usuwanie podstrony</h2><p class="komunikat-blad">Nieprawidłowe ID podstrony.</p><p><a href="admin.php">Wróć do listy</a></p>';
    }

    $stmt = $pdo->prepare('SELECT id, alias, page_title FROM page_list WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $strona = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($strona === false) {
        http_response_code(404);
        return '<h2>Usuwanie podstrony</h2><p class="komunikat-blad">Nie znaleziono podstrony o podanym ID.</p><p><a href="admin.php">Wróć do listy</a></p>';
    }

    $tytul = htmlspecialchars($strona['page_title'], ENT_QUOTES, 'UTF-8');
    $alias = htmlspecialchars($strona['alias'], ENT_QUOTES, 'UTF-8');
    $token = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');

    $html = '<h2>Potwierdź usunięcie podstrony</h2>';
    if ($blad !== '') {
        $html .= '<p class="komunikat-blad">' . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $html .= '<p>Czy na pewno chcesz usunąć podstronę <strong>' . $tytul . '</strong> (ID: ' . $id . ', alias: <code>' . $alias . '</code>)?</p>';
    $html .= '<form action="admin.php?akcja=usun&amp;id=' . $id . '" method="POST" class="formularz-cms">';
    $html .= '<input type="hidden" name="akcja" value="potwierdz_usuniecie">';
    $html .= '<input type="hidden" name="id" value="' . $id . '">';
    $html .= '<input type="hidden" name="csrf_admin" value="' . $token . '">';
    $html .= '<div class="akcje-cms">';
    $html .= '<button type="submit">Potwierdź usunięcie</button>';
    $html .= '<a href="admin.php?akcja=lista">Anuluj</a>';
    $html .= '</div>';
    $html .= '</form>';

    return $html;
}

$bladLogowania = '';
$bladFormularza = '';
$komunikatSukces = '';
$daneFormularza = [];
$trescWidoku = '';
$czyZalogowany = false;

if (!empty($_SESSION['komunikat_sukces'])) {
    $komunikatSukces = $_SESSION['komunikat_sukces'];
    unset($_SESSION['komunikat_sukces']);
}

try {
    require_once __DIR__ . '/../cfg_auth.php';
    require_once __DIR__ . '/cfg_admin.php';

    $czyZalogowany = SprawdzSesjeAdmina($pdoAuth);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $tokenPost = $_POST['csrf_admin'] ?? null;
        $tokenPoprawny = is_string($tokenPost) && hash_equals($_SESSION['csrf_admin'], $tokenPost);
        $akcjaPost = isset($_POST['akcja']) && is_string($_POST['akcja']) ? $_POST['akcja'] : '';

        if (!$tokenPoprawny) {
            http_response_code(403);
            if ($akcjaPost === 'zaloguj' || !$czyZalogowany) {
                $bladLogowania = 'Brak lub nieprawidłowy token CSRF (403).';
            } else {
                $bladFormularza = 'Brak lub nieprawidłowy token CSRF (403).';
            }
        } elseif ($akcjaPost === 'zaloguj') {
            $loginRaw = $_POST['login'] ?? null;
            $hasloRaw = $_POST['haslo'] ?? null;

            if (!is_string($loginRaw) || !is_string($hasloRaw)) {
                http_response_code(400);
                $bladLogowania = 'Nieprawidłowy format danych logowania.';
            } else {
                $login = trim($loginRaw);
                $stmtKonto = $pdoAuth->prepare(
                    'SELECT id, password_hash, session_version FROM admin_accounts WHERE login = :login LIMIT 1'
                );
                $stmtKonto->execute([':login' => $login]);
                $konto = $stmtKonto->fetch(PDO::FETCH_ASSOC);

                if ($konto !== false && password_verify($hasloRaw, $konto['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['admin_zalogowany'] = true;
                    $_SESSION['admin_id'] = (int) $konto['id'];
                    $_SESSION['admin_session_version'] = (int) $konto['session_version'];
                    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
                    header('Location: admin.php', true, 303);
                    exit;
                } else {
                    $bladLogowania = 'Nieprawidłowy login lub hasło';
                }
            }
        } elseif (!$czyZalogowany) {
            http_response_code(403);
            $bladLogowania = 'Brak uprawnień do wykonania operacji (403).';
        } elseif ($akcjaPost === 'wyloguj') {
            WyczyscStanLogowaniaPanelu();
            unset($_SESSION['csrf_admin']);
            header('Location: admin.php', true, 303);
            exit;
        } elseif ($akcjaPost === 'zapisz_edycje') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $walidacja = WalidujDanePodstrony(
                $_POST['page_title'] ?? null,
                $_POST['page_content'] ?? null,
                $_POST['status'] ?? null
            );
            $daneFormularza = $walidacja['dane'];

            if (!$id || $id < 1) {
                http_response_code(400);
                $bladFormularza = 'Nieprawidłowe dane formularza (400).';
            } elseif (!$walidacja['poprawne']) {
                http_response_code(400);
                $bladFormularza = $walidacja['blad'];
            } else {
                $stmtSprawdz = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id LIMIT 1');
                $stmtSprawdz->execute([':id' => $id]);
                $istniejaca = $stmtSprawdz->fetch(PDO::FETCH_ASSOC);

                if ($istniejaca === false) {
                    http_response_code(404);
                    $bladFormularza = 'Wybrana podstrona nie istnieje (404).';
                } elseif ($istniejaca['alias'] === 'glowna' && $daneFormularza['status'] === 0) {
                    http_response_code(409);
                    $bladFormularza = 'Strony glowna nie wolno wyłączać (409).';
                } else {
                    $stmtUpdate = $pdoAdmin->prepare(
                        'UPDATE page_list SET page_title = :tytul, page_content = :tresc, status = :status WHERE id = :id'
                    );
                    $stmtUpdate->execute([
                        ':tytul' => $daneFormularza['page_title'],
                        ':tresc' => $walidacja['tresc_oczyszczona'],
                        ':status' => $daneFormularza['status'],
                        ':id' => $id,
                    ]);

                    $_SESSION['komunikat_sukces'] = 'Zapisano zmiany w podstronie (ID: ' . $id . ').';
                    header('Location: admin.php?akcja=lista', true, 303);
                    exit;
                }
            }
        } elseif ($akcjaPost === 'zapisz_dodanie') {
            $aliasRaw = $_POST['alias'] ?? null;
            $alias = is_string($aliasRaw) ? trim($aliasRaw) : '';
            $walidacja = WalidujDanePodstrony(
                $_POST['page_title'] ?? null,
                $_POST['page_content'] ?? null,
                $_POST['status'] ?? null
            );
            $daneFormularza = array_merge(['alias' => $alias], $walidacja['dane']);

            if (!is_string($aliasRaw)) {
                http_response_code(400);
                $bladFormularza = 'Nieprawidłowe dane formularza (400).';
            } elseif (!preg_match('/^[a-z0-9-]{1,20}$/', $alias)) {
                http_response_code(400);
                $bladFormularza = 'Alias musi mieć 1–20 znaków: małe litery a-z, cyfry lub łącznik (-).';
            } elseif (!$walidacja['poprawne']) {
                http_response_code(400);
                $bladFormularza = $walidacja['blad'];
            } else {
                try {
                    $stmtInsert = $pdoAdmin->prepare(
                        'INSERT INTO page_list (alias, page_title, page_content, status) VALUES (:alias, :tytul, :tresc, :status)'
                    );
                    $stmtInsert->execute([
                        ':alias' => $alias,
                        ':tytul' => $daneFormularza['page_title'],
                        ':tresc' => $walidacja['tresc_oczyszczona'],
                        ':status' => $daneFormularza['status'],
                    ]);

                    $noweId = $pdoAdmin->lastInsertId();
                    $_SESSION['komunikat_sukces'] = 'Dodano nową podstronę (ID: ' . $noweId . ').';
                    header('Location: admin.php?akcja=lista', true, 303);
                    exit;
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        http_response_code(409);
                        $bladFormularza = 'Podstrona o podanym aliasie już istnieje (409).';
                    } else {
                        throw $e;
                    }
                }
            }
        } elseif ($akcjaPost === 'potwierdz_usuniecie') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

            if (!$id || $id < 1) {
                http_response_code(400);
                $bladFormularza = 'Nieprawidłowe ID podstrony (400).';
            } else {
                $stmtSprawdz = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id LIMIT 1');
                $stmtSprawdz->execute([':id' => $id]);
                $istniejaca = $stmtSprawdz->fetch(PDO::FETCH_ASSOC);

                if ($istniejaca === false) {
                    http_response_code(404);
                    $bladFormularza = 'Wybrana podstrona nie istnieje (404).';
                } elseif ($istniejaca['alias'] === 'glowna') {
                    http_response_code(409);
                    $bladFormularza = 'Strony glowna nie wolno usuwać (409).';
                } else {
                    $stmtDelete = $pdoAdmin->prepare('DELETE FROM page_list WHERE id = :id');
                    $stmtDelete->execute([':id' => $id]);

                    $_SESSION['komunikat_sukces'] = 'Usunięto podstronę (ID: ' . $id . ').';
                    header('Location: admin.php?akcja=lista', true, 303);
                    exit;
                }
            }
        } else {
            http_response_code(400);
            $bladFormularza = 'Nieznana akcja formularza (400).';
        }
    }

    $dozwoloneAkcje = ['lista', 'dodaj', 'edytuj', 'usun'];
    $akcjaWidoku = 'lista';
    if (isset($_GET['akcja']) && is_string($_GET['akcja']) && in_array($_GET['akcja'], $dozwoloneAkcje, true)) {
        $akcjaWidoku = $_GET['akcja'];
    }

    if (!$czyZalogowany) {
        $trescWidoku = FormularzLogowania($bladLogowania);
    } elseif ($akcjaWidoku === 'lista') {
        $trescWidoku = ListaPodstron($pdoAdmin);
    } elseif ($akcjaWidoku === 'dodaj') {
        $trescWidoku = DodajNowaPodstrone($daneFormularza, $bladFormularza);
    } elseif ($akcjaWidoku === 'edytuj') {
        $idEdycji = $_POST['id'] ?? ($_GET['id'] ?? null);
        $trescWidoku = EdytujPodstrone($pdoAdmin, $idEdycji, $daneFormularza, $bladFormularza);
    } elseif ($akcjaWidoku === 'usun') {
        $idUsuniecia = $_POST['id'] ?? ($_GET['id'] ?? null);
        $trescWidoku = UsunPodstrone($pdoAdmin, $idUsuniecia, $bladFormularza);
    }
} catch (PDOException $e) {
    error_log('Błąd bazy danych w admin/admin.php: ' . $e->getMessage());
    http_response_code(500);
    $trescWidoku = '<h2>Błąd 500 – Błąd serwera</h2><p class="komunikat-blad">Wystąpił błąd bazy danych. Spróbuj ponownie później.</p>';
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel CMS - Sklep</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<header>
    <h1>Panel CMS</h1>
    <nav>
        <a href="../index.php">Wróć do sklepu</a>
        <a href="../lab4.php">Katalog PHP</a>
        <?php if ($czyZalogowany): ?>
            <a href="admin.php?akcja=lista">Lista podstron</a>
            <a href="admin.php?akcja=dodaj">Nowa podstrona</a>
        <?php endif; ?>
    </nav>
</header>
<main>
    <?php if ($czyZalogowany): ?>
        <form action="admin.php" method="POST" class="formularz-cms">
            <input type="hidden" name="akcja" value="wyloguj">
            <input type="hidden" name="csrf_admin" value="<?php echo htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit">Wyloguj</button>
        </form>
    <?php endif; ?>

    <?php if ($komunikatSukces !== ''): ?>
        <p class="komunikat-sukces"><?php echo htmlspecialchars($komunikatSukces, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php echo $trescWidoku; ?>
</main>
</body>
</html>
