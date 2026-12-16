<?php

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/cfg_mail.php';

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Wysyła wiadomość tekstową przez lokalny serwer SMTP (PHPMailer).
 *
 * Skutek uboczny: nawiązuje połączenie SMTP i wysyła e-mail; w razie błędu
 * zapisuje komunikat techniczny w logu serwera (error_log).
 *
 * @param string      $odbiorca Adres e-mail odbiorcy.
 * @param string      $temat    Temat wiadomości.
 * @param string      $tresc    Treść tekstowa wiadomości (UTF-8).
 * @param string|null $replyTo  Opcjonalny adres do nagłówka Reply-To.
 * @return bool True, gdy wiadomość została wysłana; false w razie błędu SMTP.
 */
function WyslijWiadomoscSmtp(string $odbiorca, string $temat, string $tresc, ?string $replyTo = null): bool
{
    global $mailSmtpHost, $mailSmtpPort, $mailNadawca, $mailNazwaNadawcy;

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = $mailSmtpHost;
        $mail->Port = (int) $mailSmtpPort;
        $mail->SMTPAuth = false;
        $mail->SMTPAutoTLS = false;

        $mail->CharSet = 'UTF-8';
        $mail->isHTML(false);

        $mail->setFrom($mailNadawca, $mailNazwaNadawcy);
        $mail->addAddress($odbiorca);

        if ($replyTo !== null && $replyTo !== '') {
            $mail->addReplyTo($replyTo);
        }

        $mail->Subject = $temat;
        $mail->Body = $tresc;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Błąd wysyłki SMTP w contact.php: ' . $mail->ErrorInfo);
        return false;
    }
}

/**
 * Zwraca token CSRF dla formularza kontaktowego, generując go przy pierwszym wywołaniu.
 *
 * Skutek uboczny: zapisuje token w $_SESSION['csrf_kontakt'], jeśli jeszcze nie istnieje.
 *
 * @return string 64-znakowy token szesnastkowy.
 */
function PobierzTokenCsrfKontaktu(): string
{
    if (empty($_SESSION['csrf_kontakt']) || !is_string($_SESSION['csrf_kontakt'])) {
        $_SESSION['csrf_kontakt'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_kontakt'];
}

/**
 * Waliduje dane przesłane z formularza kontaktowego (typ, format e-mail i długości pól).
 *
 * @param mixed $emailRaw Surowa wartość pola e-mail z żądania POST.
 * @param mixed $tematRaw Surowa wartość pola temat z żądania POST.
 * @param mixed $trescRaw Surowa wartość pola treść z żądania POST.
 * @return array{poprawne: bool, blad: string, dane: array{email: string, temat: string, tresc: string}}
 */
function WalidujDaneKontaktu(mixed $emailRaw, mixed $tematRaw, mixed $trescRaw): array
{
    $wynik = [
        'poprawne' => false,
        'blad' => '',
        'dane' => [
            'email' => '',
            'temat' => '',
            'tresc' => '',
        ],
    ];

    if (!is_string($emailRaw) || !is_string($tematRaw) || !is_string($trescRaw)) {
        $wynik['blad'] = 'Nieprawidłowy format danych formularza (400).';
        return $wynik;
    }

    $email = trim($emailRaw);
    $temat = trim($tematRaw);
    $tresc = trim($trescRaw);

    $wynik['dane'] = [
        'email' => $email,
        'temat' => $temat,
        'tresc' => $tresc,
    ];

    $dlugoscTematu = mb_strlen($temat, 'UTF-8');
    $dlugoscTresci = mb_strlen($tresc, 'UTF-8');

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $wynik['blad'] = 'Podaj poprawny adres e-mail.';
        return $wynik;
    }

    if ($dlugoscTematu < 3 || $dlugoscTematu > 120) {
        $wynik['blad'] = 'Temat musi mieć od 3 do 120 znaków.';
        return $wynik;
    }

    if ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {
        $wynik['blad'] = 'Treść wiadomości musi mieć od 10 do 2000 znaków.';
        return $wynik;
    }

    $wynik['poprawne'] = true;
    return $wynik;
}

/**
 * Obsługuje wysłanie formularza kontaktowego (CSRF, limit czasu, walidacja i SMTP).
 *
 * Skutek uboczny: ustawia kod odpowiedzi HTTP (400, 403, 429 lub 503), wysyła wiadomość
 * przez SMTP, zapisuje czas próby i komunikat w sesji oraz wykonuje przekierowanie 303 (PRG).
 *
 * @return array{blad: string, dane: array{email: string, temat: string, tresc: string}}
 */
function WyslijMailKontakt(): array
{
    global $mailOdbiorcaKontaktu;

    $wynik = [
        'blad' => '',
        'dane' => [
            'email' => '',
            'temat' => '',
            'tresc' => '',
        ],
    ];

    $tokenPost = $_POST['csrf_kontakt'] ?? null;
    $tokenSesji = $_SESSION['csrf_kontakt'] ?? '';
    if (!is_string($tokenPost) || $tokenSesji === '' || !hash_equals($tokenSesji, $tokenPost)) {
        http_response_code(403);
        $wynik['blad'] = 'Brak lub nieprawidłowy token CSRF (403).';
        return $wynik;
    }

    $teraz = time();
    $ostatniaProba = isset($_SESSION['ostatni_kontakt']) ? (int) $_SESSION['ostatni_kontakt'] : 0;
    if ($ostatniaProba > 0 && ($teraz - $ostatniaProba) < 30) {
        http_response_code(429);
        $pozostalo = 30 - ($teraz - $ostatniaProba);
        $wynik['blad'] = 'Zbyt częste wysyłanie wiadomości. Spróbuj ponownie za ' . $pozostalo . ' s (429).';
        return $wynik;
    }

    $walidacja = WalidujDaneKontaktu(
        $_POST['email'] ?? null,
        $_POST['temat'] ?? null,
        $_POST['tresc'] ?? null
    );

    $wynik['dane'] = $walidacja['dane'];

    if (!$walidacja['poprawne']) {
        http_response_code(400);
        $wynik['blad'] = $walidacja['blad'];
        return $wynik;
    }

    $email = $walidacja['dane']['email'];
    $temat = $walidacja['dane']['temat'];
    $tresc = $walidacja['dane']['tresc'];

    $stalyTematNaglowka = 'Wiadomość z formularza kontaktowego';
    $pelnaTresc = "Nadawca (Reply-To): {$email}\n"
        . "Temat klienta: {$temat}\n\n"
        . "Treść wiadomości:\n{$tresc}\n";

    $wyslano = WyslijWiadomoscSmtp($mailOdbiorcaKontaktu, $stalyTematNaglowka, $pelnaTresc, $email);

    if (!$wyslano) {
        http_response_code(503);
        $wynik['blad'] = 'Usługa pocztowa jest chwilowo niedostępna. Spróbuj ponownie później (503).';
        return $wynik;
    }

    $_SESSION['ostatni_kontakt'] = $teraz;
    $_SESSION['kontakt_sukces'] = 'Wiadomość została wysłana. Dziękujemy za kontakt.';
    header('Location: index.php?idp=kontakt', true, 303);
    exit;
}

/**
 * Generuje kod HTML formularza kontaktowego wraz z komunikatami i zachowanymi polami.
 *
 * Skutek uboczny: odczytuje i usuwa jednorazowy komunikat $_SESSION['kontakt_sukces'].
 *
 * @param array{blad?: string, dane?: array{email?: string, temat?: string, tresc?: string}} $stan
 * @return string Gotowy fragment HTML formularza.
 */
function PokazKontakt(array $stan = []): string
{
    $token = htmlspecialchars(PobierzTokenCsrfKontaktu(), ENT_QUOTES, 'UTF-8');
    $blad = $stan['blad'] ?? '';
    $dane = $stan['dane'] ?? ['email' => '', 'temat' => '', 'tresc' => ''];

    $sukces = '';
    if (!empty($_SESSION['kontakt_sukces'])) {
        $sukces = $_SESSION['kontakt_sukces'];
        unset($_SESSION['kontakt_sukces']);
    }

    $emailVal = htmlspecialchars($dane['email'] ?? '', ENT_QUOTES, 'UTF-8');
    $tematVal = htmlspecialchars($dane['temat'] ?? '', ENT_QUOTES, 'UTF-8');
    $trescVal = htmlspecialchars($dane['tresc'] ?? '', ENT_QUOTES, 'UTF-8');

    $html = '<section class="sekcja-kontakt">';
    $html .= '<h3>Formularz kontaktowy</h3>';

    if ($sukces !== '') {
        $html .= '<p class="komunikat-sukces">' . htmlspecialchars($sukces, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    if ($blad !== '') {
        $html .= '<p class="komunikat-blad">' . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $html .= '<form action="index.php?idp=kontakt" method="POST" class="formularz-cms">';
    $html .= '<input type="hidden" name="csrf_kontakt" value="' . $token . '">';

    $html .= '<label for="kontakt-email">Twój adres e-mail:</label>';
    $html .= '<input type="email" id="kontakt-email" name="email" value="' . $emailVal . '" required>';

    $html .= '<label for="kontakt-temat">Temat (3–120 znaków):</label>';
    $html .= '<input type="text" id="kontakt-temat" name="temat" value="' . $tematVal . '" minlength="3" maxlength="120" required>';

    $html .= '<label for="kontakt-tresc">Treść wiadomości (10–2000 znaków):</label>';
    $html .= '<textarea id="kontakt-tresc" name="tresc" rows="6" minlength="10" maxlength="2000" required>' . $trescVal . '</textarea>';

    $html .= '<button type="submit">Wyślij wiadomość</button>';
    $html .= '</form>';
    $html .= '</section>';

    return $html;
}

/**
 * Zwraca token CSRF dla formularza resetu hasła, generując go przy pierwszym wywołaniu.
 *
 * Skutek uboczny: zapisuje token w $_SESSION['csrf_reset'], jeśli jeszcze nie istnieje.
 *
 * @return string 64-znakowy token szesnastkowy.
 */
function PobierzTokenCsrfResetu(): string
{
    if (empty($_SESSION['csrf_reset']) || !is_string($_SESSION['csrf_reset'])) {
        $_SESSION['csrf_reset'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_reset'];
}

/**
 * Obsługuje prośbę o link do resetu hasła administratora.
 *
 * Skutek uboczny: zapisuje hash jednorazowego tokenu i czas wygaśnięcia w tabeli
 * admin_accounts, wysyła wiadomość z linkiem przez SMTP, zapisuje komunikat i czas
 * próby w sesji oraz przekierowuje kodem 303 (PRG).
 *
 * @param PDO $pdoAuth Połączenie PDO z uprawnieniami SELECT i UPDATE na admin_accounts.
 * @return array{blad: string, email: string}
 */
function PrzypomnijHaslo(PDO $pdoAuth): array
{
    global $appBaseUrl;

    $wynik = [
        'blad' => '',
        'email' => '',
    ];

    $tokenPost = $_POST['csrf_reset'] ?? null;
    $tokenSesji = $_SESSION['csrf_reset'] ?? '';
    if (!is_string($tokenPost) || $tokenSesji === '' || !hash_equals($tokenSesji, $tokenPost)) {
        http_response_code(403);
        $wynik['blad'] = 'Brak lub nieprawidłowy token CSRF (403).';
        return $wynik;
    }

    $teraz = time();
    $ostatniaProba = isset($_SESSION['ostatni_reset']) ? (int) $_SESSION['ostatni_reset'] : 0;
    if ($ostatniaProba > 0 && ($teraz - $ostatniaProba) < 30) {
        http_response_code(429);
        $pozostalo = 30 - ($teraz - $ostatniaProba);
        $wynik['blad'] = 'Zbyt częste prośby o reset hasła. Spróbuj ponownie za ' . $pozostalo . ' s (429).';
        return $wynik;
    }

    $emailRaw = $_POST['email'] ?? null;
    if (!is_string($emailRaw)) {
        http_response_code(400);
        $wynik['blad'] = 'Nieprawidłowy format adresu e-mail (400).';
        return $wynik;
    }

    $email = trim($emailRaw);
    $wynik['email'] = $email;

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        http_response_code(400);
        $wynik['blad'] = 'Podaj poprawny adres e-mail (400).';
        return $wynik;
    }

    $stmt = $pdoAuth->prepare('SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $konto = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($konto !== false) {
        $kod = bin2hex(random_bytes(32));
        $kodHash = hash('sha256', $kod);

        $stmtUpdate = $pdoAuth->prepare(
            'UPDATE admin_accounts
             SET reset_token_hash = :hash,
                 reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
             WHERE id = :id'
        );
        $stmtUpdate->execute([
            ':hash' => $kodHash,
            ':id' => (int) $konto['id'],
        ]);

        $link = rtrim($appBaseUrl, '/') . '/reset_hasla.php?token=' . $kod;
        $temat = 'Reset hasła do panelu CMS';
        $tresc = "Otrzymaliśmy prośbę o ustawienie nowego hasła do panelu CMS.\n\n"
            . "Aby ustawić nowe hasło, otwórz poniższy link (ważny 15 minut):\n"
            . $link . "\n\n"
            . "Jeśli to nie Ty wysłałeś prośbę, zignoruj tę wiadomość.\n";

        $wyslano = WyslijWiadomoscSmtp($konto['email'], $temat, $tresc);
        if (!$wyslano) {
            error_log('Nie udało się wysłać e-maila z linkiem resetu hasła dla konta ID: ' . (int) $konto['id']);
        }
    }

    $_SESSION['ostatni_reset'] = $teraz;
    $_SESSION['reset_komunikat'] = 'Jeśli adres należy do konta, sprawdź skrzynkę';
    header('Location: reset_hasla.php', true, 303);
    exit;
}
