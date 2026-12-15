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

$body = "Nouveau message depuis le site NSP\n\n"
    . "Nom : $nom\n"
    . 'Entreprise : ' . ($entreprise ?: '-') . "\n"
    . "Email : $email\n"
    . 'Téléphone : ' . ($telephone ?: '-') . "\n"
    . "Besoin : $besoin\n\n"
    . "$message\n";

$sent = mail(
    TO,
    '=?UTF-8?B?' . base64_encode('Contact site NSP') . '?=',
    chunk_split(base64_encode($body)),
    [
        'From' => 'Site NSP <' . FROM . '>',
        'Reply-To' => $email,
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'base64',
    ],
    '-f' . FROM
);
reply($sent ? 200 : 502, $sent ? ['ok' => true] : ['ok' => false, 'error' => 'envoi']);
