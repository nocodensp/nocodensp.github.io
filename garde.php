<?php
// Le gardien : compte les tentatives d'intrusion par adresse IP et ferme le site, un temps, à celles qui insistent.
// Utilisé par gardien.php (page « Halte ») et contact.php. Les blocages sont appliqués par .htaccess.
declare(strict_types=1);

const GARDE_ESSAIS = 5;                          // tentatives permises…
const GARDE_FENETRE = 600;                       // …en 10 minutes
const GARDE_DUREES = [900, 7200, 86400, 604800]; // 15 minutes, puis 2 heures, 1 jour, 7 jours
const GARDE_MEMOIRE = 2592000;                   // tout est oublié après 30 jours
const GARDE_LAISSEZ = 2;                         // déblocages « je suis un visiteur » par jour

/** Dossier du gardien : comptes et journal à côté du site ; blocages et laissez-passer dans le site, où .htaccess peut les lire (adresse interdite). */
function gardeDir(string $sub = ''): string {
    $site = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $root = in_array($sub, ['bloques', 'passes'], true) ? $site : dirname($site);
    if ($root === '' || $root === '.' || $root === '/') return '';
    $base = $root . '/.nsp-garde';
    $dir = $base . ($sub !== '' ? '/' . $sub : '');
    // le serveur web doit pouvoir vérifier qu'un blocage existe, sans pouvoir lister le dossier
    $mode = $root === $site ? 0711 : 0700;
    foreach ([$base, $dir] as $d) {
        if (!is_dir($d)) @mkdir($d, $mode);
        if ((@fileperms($d) & 0777) !== $mode) @chmod($d, $mode);
    }
    return is_dir($dir) ? $dir : '';
}
function gardeIp(): string {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}
/** En IPv6, un même visiteur dispose de toute une plage d'adresses : on compte par plage. */
function gardeCle(string $ip): string {
    $bin = @inet_pton($ip);
    return substr(hash('sha256', is_string($bin) && strlen($bin) === 16 ? substr($bin, 0, 8) : $ip), 0, 40);
}
function gardeLire(string $ip): array {
    $dir = gardeDir('compte');
    $d = $dir === '' ? null : json_decode((string) @file_get_contents($dir . '/' . gardeCle($ip)), true);
    return is_array($d) ? $d + ['t' => [], 'n' => 0, 'p' => []] : ['t' => [], 'n' => 0, 'p' => []];
}
function gardeEcrire(string $ip, array $d): void {
    $dir = gardeDir('compte');
    if ($dir !== '') @file_put_contents($dir . '/' . gardeCle($ip), json_encode($d), LOCK_EX);
}
/** Fin du blocage de cette adresse (0 : aucun). Un blocage terminé est effacé ici. */
function gardeBloque(string $ip): int {
    $dir = gardeDir('bloques');
    if ($dir === '' || $ip === '') return 0;
    $file = $dir . '/' . $ip;
    if (!is_file($file)) return 0;
    $end = (int) @file_get_contents($file);
    if ($end > time()) return $end;
    @unlink($file);
    return 0;
}
/** Google, Bing et Apple suivent parfois d'anciens liens : on ne leur ferme jamais le site. */
function gardeMoteur(string $ip): bool {
    $host = (string) @gethostbyaddr($ip);
    if (!preg_match('/\.(googlebot\.com|google\.com|search\.msn\.com|applebot\.apple\.com)$/i', $host)) return false;
    foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $r) {
        if (@inet_pton($r['ip'] ?? $r['ipv6'] ?? '') === @inet_pton($ip)) return true;
    }
    return false;
}
/** Le ménage, de temps en temps : rien n'est gardé plus de 30 jours. */
function gardeMenage(): void {
    foreach (['compte' => GARDE_MEMOIRE, 'bloques' => 604800, 'passes' => 86400] as $sub => $age) {
        $dir = gardeDir($sub);
        foreach ($dir === '' ? [] : (glob($dir . '/*') ?: []) as $f) if ((int) @filemtime($f) < time() - $age) @unlink($f);
    }
    $log = gardeDir() . '/journal.txt';
    if (is_file($log) && (int) @filesize($log) > 200000) {
        @file_put_contents($log, implode('', array_slice(@file($log) ?: [], -1000)), LOCK_EX);
    }
}
/** Une tentative de plus. Renvoie [essais récents, fin du blocage ou 0]. */
function gardeNoter(string $ip, string $what): array {
    if ($ip === '' || gardeDir() === '') return [0, 0];
    $now = time();
    $d = gardeLire($ip);
    if (($d['l'] ?? 0) < $now - GARDE_MEMOIRE) $d['n'] = 0;
    $d['t'] = array_values(array_filter($d['t'], fn ($t): bool => (int) $t > $now - GARDE_FENETRE));
    $d['t'][] = $now;
    $d['l'] = $now;
    $tries = count($d['t']);
    $end = 0;
    if ($tries >= GARDE_ESSAIS
        && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
        && $ip !== ($_SERVER['SERVER_ADDR'] ?? '') && !gardeMoteur($ip)) {
        $end = $now + GARDE_DUREES[min((int) $d['n'], count(GARDE_DUREES) - 1)];
        $d['n'] = (int) $d['n'] + 1;
        $d['t'] = [];
        $dir = gardeDir('bloques');
        if ($dir === '' || @file_put_contents($dir . '/' . $ip, (string) $end, LOCK_EX) === false) $end = 0;
    }
    gardeEcrire($ip, $d);
    $line = gmdate('Y-m-d H:i:s') . "\t$ip\t" . substr((string) preg_replace('/[^\x21-\x7E]+/', ' ', $what), 0, 200) . ($end ? "\tBLOQUÉ jusqu'au " . gmdate('Y-m-d H:i', $end) : '') . "\n";
    @file_put_contents(gardeDir() . '/journal.txt', $line, FILE_APPEND | LOCK_EX);
    if (random_int(1, 40) === 1) gardeMenage();
    return [$tries, $end];
}
/** L'adresse demandée est-elle une tentative d'intrusion (et pas une simple page vue pendant un blocage) ? */
function gardeSuspecte(string $uri): bool {
    return (bool) preg_match('~/\.(?!well-known/)|\.(php|phtml|phar|sql|bak|old|orig|save|swp|zip|tar|t?gz|rar|7z|env|ini|log|conf|cfg|ya?ml|pem|key|sh|aspx?|jsp)(\?|/|$)|^/(wp-|wordpress|xmlrpc|admin|login|phpmyadmin|pma|mysql|cpanel|panel|setup|install|config|backup|database|db|sql|shell|vendor|node_modules|cgi-bin|server-status|composer|package)|union.*select|<script|%3Cscript|\.\./|%2e%2e|etc/passwd|base64_decode|php:~i', $uri);
}
/** Un visiteur bloqué à tort (une même adresse IP sert souvent à beaucoup de téléphones) reçoit un laissez-passer d'un jour. */
function gardeLaisser(string $ip): bool {
    $dir = gardeDir('passes');
    $d = gardeLire($ip);
    $d['p'] = array_values(array_filter($d['p'], fn ($t): bool => (int) $t > time() - 86400));
    if ($dir === '' || count($d['p']) >= GARDE_LAISSEZ) return false;
    $d['p'][] = time();
    gardeEcrire($ip, $d);
    $id = bin2hex(random_bytes(16));
    if (@file_put_contents($dir . '/' . $id, '1') === false) return false;
    setcookie('nsp-visiteur', $id, ['expires' => time() + 86400, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    return true;
}
/** Celui qui recommence après avoir été débloqué perd son laissez-passer. */
function gardeRetirer(): void {
    $id = (string) ($_COOKIE['nsp-visiteur'] ?? '');
    $dir = gardeDir('passes');
    if ($dir !== '' && preg_match('/^[0-9a-f]{32}$/', $id)) @unlink($dir . '/' . $id);
}

/** Ce qui, dans un message, ressemble à une arnaque ou à du démarchage. Le message est transmis quand même, mais signalé. */
function gardeArnaque(string $name, string $email, string $message): array {
    $text = $name . "\n" . $message;
    $signs = [
        'parle de cryptomonnaie, de paris ou d’argent facile' => '~\b(bitcoins?|crypto|usdt|forex|binary options?|casino|1xbet|paris sportifs|revenus? passifs?|passive income|trading (bot|robot))~iu',
        'propose un prêt ou un financement' => '~offres? de pr[êe]ts?|pr[êe]ts? (d.argent|entre particuliers|personnel|rapide)|loan offer|(business|quick) loans?|financement (rapide|sans garantie)~iu',
        'promet un héritage, un gain ou un transfert d’argent' => '~h[ée]ritage|inheritance|next of kin|lott?ery|loterie|transfert de fonds|fund transfer|millions? (de |d.|of )?(dollars?|euros?|usd|eur|\$|€)~iu',
        'demande un paiement difficile à tracer' => '~western union|moneygram|gift cards?|cartes? cadeaux?|transcash|neosurf|\bpcs\b|mandat cash~iu',
        'ressemble à un faux avertissement de compte, de domaine ou de facture' => '~(compte|account|domaine?|domain|mailbox|h[ée]bergement|hosting).{0,50}(suspend|expir|bloqu|v[ée]rifi|verif|deactivat)|factures? impay|overdue invoice|invoice attached~iu',
        'démarchage pour du référencement ou des liens' => '~(first|1st|top) page (of|on|in) google|guest posts?|back ?links?|domain authority|(more|increase).{0,20}(website )?traffic|we (noticed|found|reviewed).{0,40}website~iu',
        'contenu pour adultes ou médicaments' => '~viagra|cialis|porn|escorts?\b|sexcam~iu',
        'contient un lien raccourci ou un fichier à télécharger' => '~\b(bit\.ly|tinyurl\.com|t\.me|cutt\.ly|goo\.gl|is\.gd|shorturl\.|rb\.gy|wa\.link)/?|https?://\S+\.(exe|apk|scr|msi|zip|rar|iso)\b~iu',
        'écrit dans une langue inattendue' => '~[\p{Cyrillic}\p{Han}\p{Hangul}]{4,}~u',
    ];
    $found = [];
    foreach ($signs as $why => $re) if (preg_match($re, $text)) $found[] = $why;
    $domain = strtolower(substr((string) strrchr($email, '@'), 1));
    if (gardeJetable($domain)) $found[] = 'adresse e-mail jetable';
    return $found;
}
function gardeJetable(string $domain): bool {
    return (bool) preg_match('~(^|\.)(mailinator|yopmail|guerrillamail|guerrillamailblock|sharklasers|grr|10minutemail|temp-?mail|tempmailo|tempr|throwawaymail|trashmail|getnada|dispostable|maildrop|mailnesia|mohmal|fakeinbox|mintemail|emailondeck|moakt|spam4|discard|jetable|mytemp|burnermail|inboxkitten|minuteinbox|tempinbox|mailcatch)\.[a-z.]+$~', $domain);
}
/** Le domaine de l'adresse reçoit-il du courrier ? (faute de frappe ou adresse inventée) */
function gardeDomaine(string $email): bool {
    $domain = substr((string) strrchr($email, '@'), 1) . '.';
    return checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A') || checkdnsrr($domain, 'AAAA');
}
