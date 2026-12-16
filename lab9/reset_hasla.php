<?php
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$czyHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $czyHttps,
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

require_once __DIR__ . '/contact.php';

$tokenCsrf = PobierzTokenCsrfResetu();
$komunikatInfo = '';
$blad = '';
$emailWartosc = '';
$trybWidoku = 'prosba';
$tokenDoFormularza = '';

if (!empty($_SESSION['reset_komunikat'])) {
    $komunikatInfo = $_SESSION['reset_komunikat'];
    unset($_SESSION['reset_komunikat']);
}

try {
    require_once __DIR__ . '/cfg_auth.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $akcjaPost = isset($_POST['akcja']) && is_string($_POST['akcja']) ? $_POST['akcja'] : '';

        if ($akcjaPost === 'prosba_reset') {
            $stan = PrzypomnijHaslo($pdoAuth);
            $blad = $stan['blad'];
            $emailWartosc = $stan['email'];
            $trybWidoku = 'prosba';
        } elseif ($akcjaPost === 'ustaw_haslo') {
            $trybWidoku = 'nowe_haslo';
            $csrfPost = $_POST['csrf_reset'] ?? null;
            $tokenPost = $_POST['token'] ?? null;
            $hasloRaw = $_POST['haslo'] ?? null;
            $hasloPowtorzRaw = $_POST['haslo_powtorz'] ?? null;

            if (!is_string($csrfPost) || !hash_equals($tokenCsrf, $csrfPost)) {
                http_response_code(403);
                $blad = 'Brak lub nieprawidłowy token CSRF (403).';
            } elseif (!is_string($tokenPost) || !preg_match('/^[0-9a-f]{64}$/', $tokenPost)) {
                http_response_code(400);
                $blad = 'Link resetujący jest nieprawidłowy, zużyty lub wygasł (400).';
                $trybWidoku = 'blad_tokenu';
            } elseif (!is_string($hasloRaw) || !is_string($hasloPowtorzRaw)) {
                http_response_code(400);
                $blad = 'Nieprawidłowy format danych hasła (400).';
                $tokenDoFormularza = $tokenPost;
            } elseif ($hasloRaw !== $hasloPowtorzRaw) {
                http_response_code(400);
                $blad = 'Podane hasła muszą być identyczne (400).';
                $tokenDoFormularza = $tokenPost;
            } elseif (mb_strlen($hasloRaw, 'UTF-8') < 12 || strlen($hasloRaw) > 72) {
                http_response_code(400);
                $blad = 'Hasło musi mieć co najmniej 12 znaków i najwyżej 72 bajty (400).';
                $tokenDoFormularza = $tokenPost;
            } else {
                $kodHash = hash('sha256', $tokenPost);
                $nowyHashHasla = password_hash($hasloRaw, PASSWORD_DEFAULT);

                $stmtUpdate = $pdoAuth->prepare(
                    'UPDATE admin_accounts
                     SET password_hash = :haslo_hash,
                         reset_token_hash = NULL,
                         reset_expires_at = NULL,
                         session_version = session_version + 1
                     WHERE reset_token_hash = :kod_hash
                       AND reset_expires_at > UTC_TIMESTAMP()'
                );
                $stmtUpdate->execute([
                    ':haslo_hash' => $nowyHashHasla,
                    ':kod_hash' => $kodHash
                ]);

                if ($stmtUpdate->rowCount() === 1) {
                    $_SESSION['komunikat_sukces'] = 'Nowe hasło zostało ustawione. Zaloguj się ponownie.';
                    header('Location: admin/admin.php', true, 303);
                    exit;
                } else {
                    http_response_code(400);
                    $blad = 'Link resetujący jest nieprawidłowy, zużyty lub wygasł (400).';
                    $trybWidoku = 'blad_tokenu';
                }
            }
        } else {
            http_response_code(400);
            $blad = 'Nieznana akcja formularza (400).';
        }
    } elseif (isset($_GET['token'])) {
        // Samo otwarcie linku metodą GET nie zużywa tokenu, ponieważ żądanie GET powinno być
        // bezpieczne i idempotentne (skanery poczty, podglądy linków lub odświeżenie strony
        // unieważniłyby link, zanim użytkownik zdążyłby wysłać formularz przez POST).

        $tokenGet = $_GET['token'];
        if (!is_string($tokenGet) || !preg_match('/^[0-9a-f]{64}$/', $tokenGet)) {
            http_response_code(400);
            $blad = 'Link resetujący jest nieprawidłowy, zużyty lub wygasł (400).';
            $trybWidoku = 'blad_tokenu';
        } else {
            $kodHash = hash('sha256', $tokenGet);
            $stmt = $pdoAuth->prepare(
                'SELECT id FROM admin_accounts
                 WHERE reset_token_hash = :kod_hash
                   AND reset_expires_at > UTC_TIMESTAMP()
                 LIMIT 1'
            );
            $stmt->execute([':kod_hash' => $kodHash]);

            if ($stmt->fetch(PDO::FETCH_ASSOC) === false) {
                http_response_code(400);
                $blad = 'Link resetujący jest nieprawidłowy, zużyty lub wygasł (400).';
                $trybWidoku = 'blad_tokenu';
            } else {
                $trybWidoku = 'nowe_haslo';
                $tokenDoFormularza = $tokenGet;
            }
        }
    }
} catch (PDOException $e) {
    error_log('Błąd bazy danych w reset_hasla.php: ' . $e->getMessage());
    http_response_code(500);
    $blad = 'Wystąpił błąd serwera. Spróbuj ponownie później (500).';
    $trybWidoku = 'blad_serwera';
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset hasła - Panel CMS</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<header>
    <h1>Reset hasła administratora</h1>
    <nav>
        <a href="index.php">Wróć do sklepu</a>
        <a href="admin/admin.php">Logowanie do panelu</a>
    </nav>
</header>
<main>
    <?php if ($komunikatInfo !== ''): ?>
        <p class="komunikat-sukces"><?php echo htmlspecialchars($komunikatInfo, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php if ($blad !== ''): ?>
        <p class="komunikat-blad"><?php echo htmlspecialchars($blad, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php if ($trybWidoku === 'prosba'): ?>
        <h2>Nie pamiętam hasła</h2>
        <form action="reset_hasla.php" method="POST" class="formularz-cms">
            <input type="hidden" name="akcja" value="prosba_reset">
            <input type="hidden" name="csrf_reset" value="<?php echo htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8'); ?>">
            <label for="email">Adres e-mail przypisany do konta:</label>
            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($emailWartosc, ENT_QUOTES, 'UTF-8'); ?>" required>
            <button type="submit">Wyślij link do resetu</button>
        </form>
    <?php elseif ($trybWidoku === 'nowe_haslo'): ?>
        <h2>Ustaw nowe hasło</h2>
        <form action="reset_hasla.php" method="POST" class="formularz-cms">
            <input type="hidden" name="akcja" value="ustaw_haslo">
            <input type="hidden" name="csrf_reset" value="<?php echo htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($tokenDoFormularza, ENT_QUOTES, 'UTF-8'); ?>">

            <label for="haslo">Nowe hasło (min. 12 znaków, maks. 72 bajty):</label>
            <input type="password" id="haslo" name="haslo" minlength="12" required>

            <label for="haslo_powtorz">Powtórz nowe hasło:</label>
            <input type="password" id="haslo_powtorz" name="haslo_powtorz" minlength="12" required>

            <button type="submit">Zapisz nowe hasło</button>
        </form>
    <?php else: ?>
        <p class="akcje-cms"><a href="reset_hasla.php">Poproś o nowy link resetujący</a></p>
    <?php endif; ?>
</main>
</body>
</html>
