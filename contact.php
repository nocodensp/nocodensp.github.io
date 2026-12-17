<?php
// Formulaire de contact de nspsenegal.com : envoie le message à la boîte de NSP.
// Réponse JSON : {"ok": true} ou {"ok": false, "error": "champs|email|trop|envoi|refus|jeton|liens"}.
// GET ?jeton : donne un laissez-passer signé, valable une fois, demandé quand un visiteur commence à écrire.
declare(strict_types=1);
ini_set('display_errors', '0');
// Le gardien renforce le formulaire ; s'il tombait en panne, le formulaire marcherait sans lui.
try {
    require_once __DIR__ . '/garde.php';
    $garde = true;
} catch (\Throwable $e) {
    $garde = false;
}

const FROM = 'support@nspsenegal.com';
// Boîte de réception provisoire, en base64 : ce dépôt est public, les robots à spam ne la lisent pas en clair.
// Quand la boîte professionnelle existe : define('TO', FROM);
define('TO', base64_decode('bm9jb2Rlc29sdXRpb25wcm92aWRlcnNAZ21haWwuY29t'));
const ORIGINS = ['https://nspsenegal.com', 'https://www.nspsenegal.com', 'https://nocodensp.github.io'];
const MAX_SENDS = 8;      // envois par visiteur
const WINDOW = 600;       // en 10 minutes
const MAX_HOUR = 60;      // envois par heure, tous visiteurs confondus : la boîte ne peut pas être noyée
const PASS_MIN = 3;       // personne n'écrit un message en moins de 3 secondes
const PASS_MAX = 7200;

function reply(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Vary: Origin');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, ORIGINS, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
}
/** Clé secrète, créée une fois sur le serveur, hors du site et hors du dépôt public. */
function secret(): ?string {
    foreach ([dirname((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), sys_get_temp_dir()] as $dir) {
        if ($dir === '' || $dir === '.' || $dir === '/') continue;
        $file = $dir . '/.nsp-cle';
        $key = @file_get_contents($file);
        if (is_string($key) && strlen($key) === 64) return $key;
        $key = bin2hex(random_bytes(32));
        $h = @fopen($file, 'x');
        if ($h) {
            fwrite($h, $key);
            fclose($h);
            @chmod($file, 0600);
            return $key;
        }
    }
    return null; // dossier non accessible : les autres protections restent
}
/** Le laissez-passer est-il authentique, ni trop récent ni trop vieux, et encore jamais utilisé ? */
function passOk(string $pass): bool {
    $key = secret();
    if ($key === null) return true;
    if (!preg_match('/^(\d{10})\.([0-9a-f]{24})\.([0-9a-f]{64})$/', $pass, $m)) return false;
    if (!hash_equals(hash_hmac('sha256', $m[1] . '.' . $m[2], $key), $m[3])) return false;
    $age = time() - (int) $m[1];
    if ($age < PASS_MIN || $age > PASS_MAX) return false;
    $dir = sys_get_temp_dir() . '/nsp-jetons';
    if (!is_dir($dir)) @mkdir($dir, 0700);
    foreach (random_int(1, 20) === 1 ? (glob($dir . '/*') ?: []) : [] as $old) {
        if (@filemtime($old) < time() - PASS_MAX) @unlink($old);
    }
    $used = $dir . '/' . $m[2];
    if (is_file($used)) return false;
    $h = @fopen($used, 'x');
    if ($h) fclose($h);
    return $h !== false || !is_dir($dir);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['jeton'])) {
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
    if ($origin !== '' ? !in_array($origin, ORIGINS, true) : $site !== 'same-origin') {
        reply(403, ['ok' => false, 'error' => 'refus']);
    }
    $key = secret();
    $head = time() . '.' . bin2hex(random_bytes(12));
    reply(200, ['ok' => true, 'jeton' => $key === null ? '' : $head . '.' . hash_hmac('sha256', $head, $key)]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    reply(405, ['ok' => false, 'error' => 'refus']);
}
if (!in_array($origin, ORIGINS, true)) {
    reply(403, ['ok' => false, 'error' => 'refus']);
}

/** Un champ sur une ligne : les retours à la ligne sont retirés (pas d'en-têtes injectés). */
function field(string $name, int $max, bool $multiline = false): string {
    $v = $_POST[$name] ?? '';
    if (!is_string($v) || !preg_match('//u', $v)) return '';
    $v = $multiline
        ? preg_replace('/[^\P{C}\n\t]/u', '', str_replace(["\r\n", "\r"], "\n", $v))
        : preg_replace('/[\p{C}\s]+/u', ' ', $v);
    $v = trim((string) $v);
    return preg_match('/^.{0,' . $max . '}/us', $v, $m) ? $m[0] : '';
}

// Champ piège, invisible pour les visiteurs : seul un robot le remplit.
if (field('site_web', 200) !== '') {
    if ($garde) gardeNoter(gardeIp(), 'formulaire : champ piège rempli');
    reply(200, ['ok' => true]);
}

// Rien d'autre que les champs du formulaire, et rien de démesuré.
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 60000 || count($_POST) > 12 || $_FILES) {
    reply(413, ['ok' => false, 'error' => 'refus']);
}

$nom = field('nom', 120);
$entreprise = field('entreprise', 120);
$email = field('email', 200);
$telephone = field('telephone', 40);
$besoin = field('besoin', 120);
$message = field('message', 5000, true);

if ($nom === '' || $besoin === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    reply(422, ['ok' => false, 'error' => 'champs']);
}

// Publicité : trop de liens, du code de mise en forme, ou une adresse web à la place du nom.
$links = preg_match_all('~(https?://|\bwww\.)\S+~i', $message);
if ($links > 2 || preg_match('~\[(url|link)|<a\s|<script|</~i', $message) || preg_match('~https?://|www\.~i', $nom . $entreprise)) {
    reply(422, ['ok' => false, 'error' => 'liens']);
}
if (!passOk(field('jeton', 120))) {
    reply(403, ['ok' => false, 'error' => 'jeton']);
}

// Si l'adresse de réception ne peut pas recevoir d'e-mails, on le dit au lieu de perdre le message.
if (!checkdnsrr(substr(strrchr(TO, '@'), 1) . '.', 'MX')) {
    reply(503, ['ok' => false, 'error' => 'envoi']);
}

// Adresse e-mail dont le domaine n'existe pas : faute de frappe, ou adresse inventée.
if ($garde && !gardeDomaine($email)) {
    reply(422, ['ok' => false, 'error' => 'email']);
}
// Arnaques et démarchage : le message arrive quand même, mais signalé. On ne perd pas un vrai client.
$signs = $garde ? gardeArnaque($nom . ' ' . $entreprise, $email, $message) : [];

// Limite d'envois par visiteur.
$file = sys_get_temp_dir() . '/nsp-contact-' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
$now = time();
$past = array_filter(
    array_map('intval', explode(',', (string) @file_get_contents($file))),
    fn (int $t): bool => $t > $now - WINDOW
);
// deux messages suspects suffisent, huit envois pour les autres
if (count($past) >= ($signs ? 2 : MAX_SENDS)) {
    if ($garde) gardeNoter(gardeIp(), 'formulaire : trop d\'envois');
    reply(429, ['ok' => false, 'error' => 'trop']);
}
$past[] = $now;
@file_put_contents($file, implode(',', $past), LOCK_EX);

// Limite générale, puis message identique déjà reçu dans l'heure (double clic) : inutile de l'envoyer deux fois.
$all = sys_get_temp_dir() . '/nsp-contact-heure';
$hour = [];
foreach (explode("\n", (string) @file_get_contents($all)) as $line) {
    $x = explode(' ', $line);
    if (count($x) === 2 && (int) $x[0] > $now - 3600) $hour[$x[1]] = (int) $x[0];
}
$same = hash('sha256', $email . "\n" . $message);
if (isset($hour[$same])) {
    reply(200, ['ok' => true]);
}
if (count($hour) >= MAX_HOUR) {
    reply(429, ['ok' => false, 'error' => 'trop']);
}
$hour[$same] = $now;
@file_put_contents($all, implode("\n", array_map(fn (string $k, int $t): string => "$t $k", array_keys($hour), $hour)), LOCK_EX);

date_default_timezone_set('Africa/Dakar');
$date = date('d/m/Y à H:i');
// « Solutions digitales (app, plateforme…) » devient « Solutions digitales » dans l'objet.
$service = trim((string) preg_replace('/\s*\(.*$/u', '', $besoin));
$subject = ($signs ? '[À vérifier] ' : '') . "Nouvelle demande de $nom : $service";

/** Objet avec accents, en morceaux courts comme l'exige la norme des e-mails. */
function encoded(string $text): string {
    preg_match_all('/.{1,14}/us', $text, $parts);
    return implode("\r\n ", array_map(fn (string $p): string => '=?UTF-8?B?' . base64_encode($p) . '?=', $parts[0]));
}
function h(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// Version texte, pour les messageries qui n'affichent pas la mise en forme.
$text = "Nouvelle demande reçue depuis nspsenegal.com\n\n"
    . "Nom : $nom\n"
    . ($entreprise !== '' ? "Entreprise : $entreprise\n" : '')
    . "E-mail : $email\n"
    . ($telephone !== '' ? "Téléphone : $telephone\n" : '')
    . "Besoin : $besoin\n\n"
    . ($signs ? 'ATTENTION, message à vérifier : ' . implode(' ; ', $signs) . ".\nNe payez rien, n'ouvrez aucun lien et ne donnez aucun code.\n\n" : '')
    . "Message :\n$message\n\n"
    . "Reçue le $date. Pour répondre, utilisez « Répondre » : votre e-mail partira chez $nom.\n";

// Version mise en forme : des tableaux et des styles en ligne, seuls lus partout (Gmail, Outlook, téléphone).
// Ordre de lecture : qui écrit, son message, puis comment le joindre.
$tel = preg_replace('/[^0-9+]/', '', $telephone);
$answer = 'mailto:' . h($email) . '?subject=' . rawurlencode('Votre demande à NSP');
$words = preg_split('/\s+/u', $nom);
$initials = h(implode('', array_map(fn (string $w): string => preg_match('/\p{L}/u', $w, $m) ? $m[0] : '', array_slice($words, 0, 2))));
$button = 'display:inline-block;font-size:16px;font-weight:700;line-height:20px;text-decoration:none;padding:14px 26px;border-radius:26px;margin:0 8px 10px 0;';
$buttons = '<a href="' . $answer . '" style="' . $button . 'background:#3FC0EE;border:2px solid #3FC0EE;color:#0D1240">Répondre par e-mail</a>';
$contacts = ['E-mail' => '<a href="' . $answer . '" style="color:#1767A6;text-decoration:none">' . h($email) . '</a>'];
if ($tel !== '') {
    $contacts['Téléphone'] = '<a href="tel:' . $tel . '" style="color:#1767A6;text-decoration:none">' . h($telephone) . '</a>';
    $buttons .= '<a href="tel:' . $tel . '" style="' . $button . 'background:#FFFFFF;border:2px solid #C9DDEF;color:#0D1240">Appeler</a>';
}
$cells = '';
foreach ($contacts as $label => $value) {
    $cells .= '<td class="col" width="50%" style="padding:0 12px 14px 0;vertical-align:top;font-size:16px;font-weight:700;line-height:1.5;word-break:break-word">'
        . '<span style="color:#5A6685;font-size:14px;font-weight:400">' . $label . '</span><br>' . $value . '</td>';
}
$company = $entreprise !== '' ? '<br><span style="color:#5A6685;font-size:16px;font-weight:400">' . h($entreprise) . '</span>' : '';
$name = h($nom);
$service = h($service);
$body = nl2br(h($message), false);
$preview = h((string) preg_replace('/\s+/u', ' ', $message));

$alert = '';
if ($signs) {
    $alert = '<tr><td class="pad" bgcolor="#FFF1D6" style="background:#FFF1D6;padding:18px 34px;font-size:16px;line-height:1.55;color:#5C3B00"><b style="font-size:17px">Message à vérifier</b><br>Ce message '
        . h(implode(' ; ', $signs)) . '.<br>Ne payez rien, n’ouvrez aucun lien ni fichier et ne donnez aucun code avant d’avoir parlé à cette personne.<br>Adresse IP de l’expéditeur : '
        . h(gardeIp()) . '</td></tr>';
}

$html = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Nouvelle demande</title>
<style>
@media (max-width: 520px) {
  .pad { padding-left: 22px !important; padding-right: 22px !important; }
  .title { font-size: 25px !important; }
  .bot { width: 104px !important; height: auto !important; }
  .col { display: block !important; width: auto !important; }
}
</style>
</head>
<body style="margin:0;padding:0;background:#DDEDFA">
<div style="display:none;max-height:0;overflow:hidden">$preview</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#DDEDFA"><tr><td align="center" style="padding:28px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:20px;overflow:hidden;font-family:'Trebuchet MS',Verdana,Arial,sans-serif;color:#0D1240">

<tr><td class="pad" bgcolor="#0D1240" style="background:#0D1240;padding:26px 20px 0 34px;border-radius:20px 20px 0 0">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
<td style="vertical-align:middle;padding:0 0 24px">
<img src="https://nspsenegal.com/icon-192.png" width="46" height="46" alt="NSP" style="display:block;border:0;margin-bottom:18px">
<div class="title" style="color:#FFFFFF;font-size:30px;font-weight:700;line-height:1.2">Vous avez une nouvelle demande</div>
</td>
<td align="right" style="vertical-align:bottom;width:170px"><img class="bot" src="https://nspsenegal.com/brand/mascotte.png" width="170" alt="" style="display:block;border:0"></td>
</tr></table>
</td></tr>

<tr><td class="pad" bgcolor="#3FC0EE" style="background:#3FC0EE;padding:13px 34px;font-size:17px;font-weight:700;line-height:1.4">$service</td></tr>
$alert

<tr><td class="pad" style="padding:30px 34px 20px">
<table role="presentation" cellpadding="0" cellspacing="0"><tr>
<td width="58" height="58" align="center" bgcolor="#0D1240" style="width:58px;height:58px;background:#0D1240;border-radius:29px;color:#FFFFFF;font-size:21px;font-weight:700">$initials</td>
<td style="padding-left:16px;font-size:22px;font-weight:700;line-height:1.3">$name$company</td>
</tr></table>
</td></tr>

<tr><td class="pad" style="padding:0 34px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
<td bgcolor="#EEF6FD" style="background:#EEF6FD;border-radius:4px 18px 18px 18px;padding:22px 24px;font-size:17px;line-height:1.65;word-break:break-word">$body</td>
</tr></table></td></tr>

<tr><td class="pad" style="padding:26px 34px 6px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>$cells</tr></table></td></tr>

<tr><td class="pad" style="padding:6px 34px 24px">$buttons</td></tr>

<tr><td class="pad" style="padding:16px 34px 20px;border-top:1px solid #DCE9F5;color:#5A6685;font-size:13px;line-height:1.5">Reçue le $date, heure de Dakar, depuis le formulaire de nspsenegal.com</td></tr>
</table>
</td></tr></table>
</body>
</html>
HTML;

$boundary = 'nsp-' . bin2hex(random_bytes(12));
$part = fn (string $type, string $content): string => "--$boundary\r\n"
    . "Content-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
    . chunk_split(base64_encode($content)) . "\r\n";

$sent = mail(
    TO,
    encoded($subject),
    $part('text/plain', $text) . $part('text/html', $html) . "--$boundary--\r\n",
    [
        'From' => 'Site NSP <' . FROM . '>',
        'Reply-To' => $email,
        'MIME-Version' => '1.0',
        'Content-Type' => 'multipart/alternative; boundary="' . $boundary . '"',
    ],
    '-f' . FROM
);
reply($sent ? 200 : 502, $sent ? ['ok' => true] : ['ok' => false, 'error' => 'envoi']);
