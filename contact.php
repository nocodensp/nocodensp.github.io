<?php
// Formulaire de contact de nspsenegal.com : envoie le message à la boîte de NSP.
// Réponse JSON : {"ok": true} ou {"ok": false, "error": "champs|trop|envoi|refus"}.
declare(strict_types=1);
ini_set('display_errors', '0');

const FROM = 'support@nspsenegal.com';
// Boîte de réception provisoire, en base64 : ce dépôt est public, les robots à spam ne la lisent pas en clair.
// Quand la boîte professionnelle existe : define('TO', FROM);
define('TO', base64_decode('bm9jb2Rlc29sdXRpb25wcm92aWRlcnNAZ21haWwuY29t'));
const ORIGINS = ['https://nspsenegal.com', 'https://www.nspsenegal.com', 'https://nocodensp.github.io'];
const MAX_SENDS = 8;      // envois par visiteur
const WINDOW = 600;       // en 10 minutes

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
    reply(200, ['ok' => true]);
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

// Si l'adresse de réception ne peut pas recevoir d'e-mails, on le dit au lieu de perdre le message.
if (!checkdnsrr(substr(strrchr(TO, '@'), 1) . '.', 'MX')) {
    reply(503, ['ok' => false, 'error' => 'envoi']);
}

// Limite d'envois par visiteur.
$file = sys_get_temp_dir() . '/nsp-contact-' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
$now = time();
$past = array_filter(
    array_map('intval', explode(',', (string) @file_get_contents($file))),
    fn (int $t): bool => $t > $now - WINDOW
);
if (count($past) >= MAX_SENDS) {
    reply(429, ['ok' => false, 'error' => 'trop']);
}
$past[] = $now;
@file_put_contents($file, implode(',', $past), LOCK_EX);

date_default_timezone_set('Africa/Dakar');
$date = date('d/m/Y à H:i');
// « Solutions digitales (app, plateforme…) » devient « Solutions digitales » dans l'objet.
$service = trim((string) preg_replace('/\s*\(.*$/u', '', $besoin));
$subject = "Nouvelle demande de $nom : $service";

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
    . "Message :\n$message\n\n"
    . "Reçue le $date. Pour répondre, utilisez « Répondre » : votre e-mail partira chez $nom.\n";

// Version mise en forme : des tableaux et des styles en ligne, seuls lus partout (Gmail, Outlook, téléphone).
$tel = preg_replace('/[^0-9+]/', '', $telephone);
$rows = '';
foreach ([
    'Nom' => h($nom),
    'Entreprise' => h($entreprise),
    'E-mail' => '<a href="mailto:' . h($email) . '" style="color:#1767A6">' . h($email) . '</a>',
    'Téléphone' => $tel !== '' ? '<a href="tel:' . $tel . '" style="color:#1767A6">' . h($telephone) . '</a>' : h($telephone),
    'Besoin' => h($besoin),
] as $label => $value) {
    if ($value === '') continue;
    $rows .= '<tr><td style="padding:11px 12px 11px 0;border-bottom:1px solid #E3ECF5;color:#5A6685;font-size:14px;width:96px;vertical-align:top">' . $label . '</td>'
        . '<td style="padding:11px 0;border-bottom:1px solid #E3ECF5;color:#0D1240;font-size:15px;font-weight:600;word-break:break-word">' . $value . '</td></tr>';
}
$intro = h($nom) . ($entreprise !== '' ? ' (' . h($entreprise) . ')' : '');
$service = h($service);
$body = nl2br(h($message), false);
$answer = 'mailto:' . h($email) . '?subject=' . rawurlencode('Votre demande à NSP');

$html = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Nouvelle demande</title></head>
<body style="margin:0;padding:0;background:#EAF3FF">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EAF3FF"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;font-family:Arial,Helvetica,sans-serif">
<tr><td style="background:#0D1240;padding:20px 28px">
<table role="presentation" cellpadding="0" cellspacing="0"><tr>
<td style="padding-right:14px"><img src="https://nspsenegal.com/icon-192.png" width="48" height="48" alt="NSP" style="display:block;border:0"></td>
<td style="color:#FFFFFF;font-size:20px;font-weight:700;line-height:1.3">Nouvelle demande<br><span style="color:#9FD9F5;font-size:14px;font-weight:400">Formulaire de nspsenegal.com</span></td>
</tr></table>
</td></tr>
<tr><td style="padding:26px 28px 8px;color:#0D1240;font-size:17px;line-height:1.5"><strong>$intro</strong> vous a écrit au sujet de : <strong>$service</strong>.</td></tr>
<tr><td style="padding:8px 28px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">$rows</table></td></tr>
<tr><td style="padding:18px 28px 6px;color:#5A6685;font-size:14px">Message</td></tr>
<tr><td style="padding:0 28px"><div style="background:#F3F8FE;border-left:4px solid #3FC0EE;padding:16px 18px;color:#0D1240;font-size:16px;line-height:1.6;word-break:break-word">$body</div></td></tr>
<tr><td style="padding:24px 28px 28px"><a href="$answer" style="display:inline-block;background:#3FC0EE;color:#0D1240;font-size:16px;font-weight:700;text-decoration:none;padding:14px 26px;border-radius:24px">Répondre par e-mail</a></td></tr>
<tr><td style="padding:16px 28px;border-top:1px solid #E3ECF5;color:#5A6685;font-size:13px;line-height:1.5">Demande reçue le $date (heure de Dakar).</td></tr>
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
