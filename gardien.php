<?php
// Page « Halte » : montrée pour toute adresse interdite (.htaccess, ErrorDocument 403) et à une adresse IP bloquée.
declare(strict_types=1);
ini_set('display_errors', '0');
http_response_code(403);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0'); // elle montre l'adresse IP : jamais gardée en mémoire
header('X-Robots-Tag: noindex');

$page = (string) @file_get_contents(__DIR__ . '/gardien.html');
try {
    require_once __DIR__ . '/garde.php';
    date_default_timezone_set('Africa/Dakar');
    $ip = gardeIp();
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $direct = str_starts_with($uri, '/gardien.php');
    $refus = false;

    // « Je suis un visiteur » : seulement depuis cette page, et seulement pour une adresse bloquée
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $direct && isset($_POST['visiteur'])) {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin === 'https://nspsenegal.com' && gardeBloque($ip) && gardeLaisser($ip)) {
            header('Location: /', true, 303);
            exit;
        }
        $refus = true;
    }

    $held = $ip !== '' && is_file(gardeDir('bloques') . '/' . $ip);
    $was = gardeBloque($ip);
    $end = $was;
    $tries = 0;
    // une image piégée placée sur un autre site ne doit pas faire bloquer ses visiteurs
    $sent = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site' && ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') !== 'navigate';
    if (!$direct && !$sent && gardeSuspecte($uri)) {
        gardeRetirer();
        [$tries, $new] = gardeNoter($ip, ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . $uri);
        $end = max($end, $new);
    } elseif ($held && $was === 0 && !$direct && !$sent && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && !gardeSuspecte($uri)) {
        // le blocage vient de se terminer : retour à l'accueil
        header('Location: /', true, 302);
        exit;
    }

    $box = '<dl class="id"><div><dt>Votre adresse IP</dt><dd>' . htmlspecialchars($ip !== '' ? $ip : 'inconnue', ENT_QUOTES, 'UTF-8') . '</dd></div>'
        . '<div><dt>Heure</dt><dd>' . date('d/m/Y, H:i:s') . '</dd></div>';
    if ($end) {
        $box .= '<div class="no"><dt>Accès au site</dt><dd>Bloqué jusqu’au ' . date('d/m/Y à H:i', $end) . '</dd></div></dl>'
            . '<p>Trop de tentatives sont venues de cette adresse. <b>À chaque récidive, le blocage s’allonge</b> : 15 minutes, 2 heures, 1 jour, puis 7 jours.</p>'
            . ($refus ? '<p>Cette adresse a déjà été débloquée deux fois aujourd’hui. Attendez la fin du blocage, ou appelez-nous au <a href="tel:+221762009857">+221 76 200 98 57</a>.</p>'
                : '<form method="post" action="/gardien.php"><p>Vous n’y êtes pour rien ? Une même adresse IP sert parfois à plusieurs personnes.<br><span lang="en">Not you? Press the button to enter the site.</span></p><button class="go" name="visiteur" value="1">Je suis un visiteur</button></form>');
        $page = (string) preg_replace('~<p>Cette adresse n’existe.*?</p>~s', '', $page);
        $page = (string) preg_replace('~<a class="go".*?</a>~s', '', $page);
        $page = str_replace('Halte ! On ne passe pas.', 'Halte ! Accès bloqué.', $page);
    } else {
        $box .= ($tries ? '<div><dt>Tentative</dt><dd>' . $tries . ' sur ' . GARDE_ESSAIS . ' avant blocage</dd></div>' : '') . '</dl>';
    }
    $page = str_replace('<!--garde-->', $box, $page);
} catch (\Throwable $e) {
    // en cas de panne, la page simple suffit
}
echo $page;
