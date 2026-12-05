<?php
declare(strict_types=1);

const DEMO_SLUG = 'maison-braise';
const AUTO_DELAYS = [0, 3500, 9000, 17000, 27000];
const ADMIN_CFG = ['accepte', 'open', 'close', 'modes', 'pays', 'wa', 'fraisLiv', 'livOfferte', 'fraisServ', 'zones'];
const HIDDEN_FROM_CLIENT = ['pin', 'gerant', 'telGerant', 'tarif', 'echeance', 'plan', 'created', 'jekoStore', 'abos'];
const PAY_LABELS = ['wave' => 'Wave', 'om' => 'Orange Money', 'mtn' => 'MTN MoMo', 'moov' => 'Moov Money', 'cash' => 'Espèces'];
const RESA_ST = ['attente', 'confirmée', 'refusée', 'annulée'];

class ApiError extends Exception {}

/* ---------- Réponses ---------- */
function out(array $data, int $code = 200): never {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
  exit;
}
function fail(string $msg, int $code = 400): never { throw new ApiError($msg, $code); }

/* ---------- Configuration, base, session ---------- */
function config(): array {
  static $c = null;
  if ($c !== null) return $c;
  $env = getenv('RORO_CONFIG');
  foreach (array_filter([$env ?: null, dirname(__DIR__, 2) . '/roro-config.php', dirname(__DIR__) . '/roro-config.php', __DIR__ . '/config.php']) as $f) {
    if (is_file($f)) return $c = require $f;
  }
  out(['ok' => false, 'error' => 'Configuration manquante : créez roro-config.php (voir HEBERGEMENT.md).', 'setup' => true], 503);
}
function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $c = config();
  $dsn = 'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4' . (!empty($c['db_port']) ? ';port=' . $c['db_port'] : '') . (!empty($c['db_socket']) ? ';unix_socket=' . $c['db_socket'] : '');
  try {
    $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
  } catch (PDOException $e) {
    error_log('[roro] connexion MySQL : ' . $e->getMessage());
    out(['ok' => false, 'error' => 'Connexion à la base de données impossible. Vérifiez roro-config.php.', 'setup' => true], 503);
  }
  return $pdo;
}
function install(): void {
  $sql = file_get_contents(__DIR__ . '/schema.sql');
  $sql = preg_replace('/--[^\n]*\n/', "\n", $sql);
  foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) db()->exec($q);
}
function startSession(): void {
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  ini_set('session.gc_maxlifetime', (string)(30 * 86400));
  ini_set('session.use_strict_mode', '1');
  session_name('RORO');
  session_set_cookie_params(['lifetime' => 30 * 86400, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
  session_start();
}
function body(): array {
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_X_RORO'] ?? '') !== '1') out(['ok' => false, 'error' => 'Requête refusée'], 405);
  $raw = file_get_contents('php://input', false, null, 0, 12_000_000);
  $in = $raw === '' ? [] : json_decode($raw, true);
  if (!is_array($in)) out(['ok' => false, 'error' => 'Données illisibles'], 400);
  startSession();
  return $in;
}

/* ---------- Petits outils ---------- */
function jd(?string $s): array { $v = json_decode((string)$s, true); return is_array($v) ? $v : []; }
function je($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); }
function str($v, int $max): string { return mb_substr(trim(is_scalar($v) ? (string)$v : ''), 0, $max); }
function nowMs(): int { return (int)floor(microtime(true) * 1000); }
function cleanSlug(string $s): string { return substr(preg_replace('/[^a-z0-9-]/', '', strtolower($s)), 0, 60); }
function ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0'), 0, 45); }
function initials(string $s): string {
  $w = array_slice(array_values(array_filter(preg_split('/\s+/u', trim($s)) ?: [])), 0, 2);
  return mb_strtoupper(implode('', array_map(fn($x) => mb_substr($x, 0, 1), $w))) ?: 'CMD';
}
/* Refuse les photos encore « en ligne » (data:) : elles doivent passer par l'envoi de photos */
function noInlineImages($v): void {
  if (is_string($v) && strncmp($v, 'data:', 5) === 0 && strlen($v) > 64) fail('Une photo n’a pas été envoyée. Réessayez.');
  if (is_array($v)) foreach ($v as $x) noInlineImages($x);
}
function setting(string $k): ?string {
  $q = db()->prepare('SELECT v FROM settings WHERE k=?');
  $q->execute([$k]);
  $v = $q->fetchColumn();
  return $v === false ? null : (string)$v;
}
function setSetting(string $k, string $v): void {
  db()->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k, $v]);
}
function studioInfo(): array {
  $s = ['agence' => setting('agence') ?? 'RORO DEV', 'support' => setting('support') ?? '', 'abo' => jekoSubReady()];
  if (!empty($_SESSION['studio'])) { $s['jekoSubStore'] = setting('jeko_sub_store') ?? ''; $s['jeko'] = jekoStatus(); }
  return $s;
}
/* État Jèko pour le studio : seulement des oui/non et des dates, jamais la valeur d'une clé ou du secret */
function jekoStatus(): array {
  $c = config();
  $api = rtrim((string)($c['jeko_api_url'] ?? ''), '/');
  $out = ['cles' => !empty($c['jeko_api_key']) && !empty($c['jeko_api_key_id']), 'magasin' => (setting('jeko_sub_store') ?? '') !== '',
          'webhook' => !empty($c['jeko_webhook_secret']), 'simule' => $api !== '' && $api !== 'https://api.jeko.africa', 'encaisse' => 0, 'dernier' => null];
  try {
    ensurePayments();
    $q = db()->query("SELECT COUNT(*) n, MAX(created_ms) d FROM payments WHERE reference LIKE 'ABO-%' AND status='success'")->fetch();
    $out['encaisse'] = (int)$q['n']; $out['dernier'] = $q['d'] ? (int)$q['d'] : null;
  } catch (Throwable $e) {}
  return $out;
}
function bump(int $rid): void { db()->prepare('UPDATE restaurants SET rev=rev+1 WHERE id=?')->execute([$rid]); }
function bumpStudio(): void { setSetting('studio_rev', (string)(((int)(setting('studio_rev') ?? 0)) + 1)); }
function studioSig(): string {
  $r = db()->query('SELECT COUNT(*) n, COALESCE(SUM(rev),0) s FROM restaurants')->fetch();
  return $r['n'] . '.' . $r['s'] . '.' . (setting('studio_rev') ?? '0');
}

/* ---------- Anti-abus ---------- */
function throttle(string $scope, int $max, int $window, string $msg): void {
  if (mt_rand(1, 50) === 1) db()->prepare('DELETE FROM throttle WHERE at<?')->execute([time() - 86400]);
  $q = db()->prepare('SELECT COUNT(*) FROM throttle WHERE ip=? AND scope=? AND at>?');
  $q->execute([ip(), $scope, time() - $window]);
  if ((int)$q->fetchColumn() >= $max) fail($msg, 429);
}
function hit(string $scope): void { db()->prepare('INSERT INTO throttle (ip,scope,at) VALUES (?,?,?)')->execute([ip(), $scope, time()]); }

/* ---------- Rôles ---------- */
function role(): string { return !empty($_SESSION['studio']) ? 'studio' : 'client'; }
/* Session gérant liée au code : si le code change, les anciennes connexions sont coupées */
function pinPrint(string $slug, string $pin): string { return substr(hash('sha256', $slug . '|' . $pin), 0, 24); }
function mgrSlugs(): array {
  $out = [];
  foreach (($_SESSION['mgr'] ?? []) as $slug => $fp) {
    $r = resto((string)$slug);
    $pin = $r ? (string)(jd($r['cfg'])['pin'] ?? '') : '';
    if ($pin !== '' && hash_equals(pinPrint((string)$slug, $pin), (string)$fp)) $out[] = (string)$slug;
  }
  return $out;
}
function roleFor(string $slug): string {
  if (!empty($_SESSION['studio'])) return 'studio';
  return in_array($slug, mgrSlugs(), true) ? 'admin' : 'client';
}
function me(): array { return ['studio' => !empty($_SESSION['studio']), 'restos' => mgrSlugs()]; }
function needStudio(): void { if (role() !== 'studio') fail('Connectez-vous au studio', 401); }

/* ---------- Restaurants ---------- */
function resto($slug, bool $lock = false): ?array {
  $slug = cleanSlug((string)$slug);
  if ($slug === '') return null;
  $q = db()->prepare('SELECT * FROM restaurants WHERE slug=?' . ($lock ? ' FOR UPDATE' : ''));
  $q->execute([$slug]);
  return $q->fetch() ?: null;
}

/* Le document d'un restaurant, tel que les pages l'utilisent, filtré selon le rôle */
function docFor(array $r, string $role, $tok = [], ?int $days = null): array {
  $rid = (int)$r['id'];
  $cfg = jd($r['cfg']);
  $menu = jd($r['menu']);
  $cfg['enLigne'] = jekoReady($cfg);   // paiement Wave / Orange Money / MTN / Moov réel via Jèko
  if ($role === 'client') foreach (HIDDEN_FROM_CLIENT as $k) unset($cfg[$k]);
  if ($role === 'admin') unset($cfg['pin']);
  $promos = $menu['promos'] ?? [];
  if ($role === 'client') $promos = array_values(array_filter($promos, fn($p) => !empty($p['actif'])));
  $tok = is_array($tok) ? $tok : [];

  $orders = []; $resas = [];
  if ($role === 'client') {
    $orders = rowsByTokens('orders', $rid, $tok['o'] ?? []);
    $resas = rowsByTokens('reservations', $rid, $tok['r'] ?? []);
  } else {
    $since = nowMs() - (($days ?? 365) * 86400000);
    $q = db()->prepare('SELECT code,st,data FROM orders WHERE restaurant_id=? AND at_ms>? ORDER BY at_ms DESC LIMIT 5000');
    $q->execute([$rid, $since]);
    $orders = $q->fetchAll();
    $q = db()->prepare('SELECT code,st,data FROM reservations WHERE restaurant_id=? AND at_ms>? ORDER BY at_ms DESC LIMIT 2000');
    $q->execute([$rid, $since]);
    $resas = $q->fetchAll();
  }
  $q = db()->prepare('SELECT data FROM reviews WHERE restaurant_id=? ORDER BY at_ms DESC LIMIT 300');
  $q->execute([$rid]);
  $reviews = array_map(fn($x) => jd($x['data']), $q->fetchAll());

  return [
    'v' => 1, 'cfg' => (object)$cfg,
    'cats' => $menu['cats'] ?? [], 'prods' => $menu['prods'] ?? [], 'promos' => $promos, 'gallery' => $menu['gallery'] ?? [],
    'reviews' => $reviews,
    'orders' => array_map(fn($x) => ['st' => (int)$x['st']] + jd($x['data']), $orders),
    'resas' => array_map(fn($x) => ['st' => $x['st']] + jd($x['data']), $resas),
    'seq' => (int)$r['seq'],
  ];
}
function rowsByTokens(string $table, int $rid, $map): array {
  if (!is_array($map) || !$map) return [];
  $map = array_slice($map, 0, 100, true);
  $out = [];
  $q = db()->prepare("SELECT code,st,data,token FROM $table WHERE restaurant_id=? AND code=?");
  foreach ($map as $code => $token) {
    $q->execute([$rid, (string)$code]);
    $row = $q->fetch();
    if ($row && $row['token'] && hash_equals($row['token'], (string)$token)) $out[] = $row;
  }
  usort($out, fn($a, $b) => (jd($b['data'])['at'] ?? 0) <=> (jd($a['data'])['at'] ?? 0));
  return $out;
}

/* Mode démo : les commandes avancent toutes seules (reçue → acceptée → … → livrée) */
function autoAdvance(array $r): void {
  $cfg = jd($r['cfg']);
  if (empty($cfg['auto'])) return;
  $q = db()->prepare('SELECT id,st,at_ms,data FROM orders WHERE restaurant_id=? AND st BETWEEN 0 AND 3');
  $q->execute([$r['id']]);
  $now = nowMs(); $changed = false;
  $u = db()->prepare('UPDATE orders SET st=?, data=? WHERE id=?');
  foreach ($q->fetchAll() as $o) {
    $k = count(array_filter(AUTO_DELAYS, fn($d) => $d <= $now - (int)$o['at_ms'])) - 1;
    if ($k > (int)$o['st']) {
      $d = jd($o['data']); $d['st'] = $k;
      $u->execute([$k, je($d), $o['id']]);
      $changed = true;
    }
  }
  if ($changed) bump((int)$r['id']);
}

/* ---------- Écriture des lignes ---------- */
function putOrder(int $rid, array $o, ?string $token = null): void {
  $T = $o['T'] ?? [];
  db()->prepare('INSERT INTO orders (restaurant_id,code,token,st,mode,total,client,tel,pay,at_ms,data) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([$rid, str($o['id'] ?? '', 40), $token, (int)($o['st'] ?? 0), str($o['mode'] ?? '', 20), (int)($T['tot'] ?? 0),
      str($o['client'] ?? '', 80), str($o['tel'] ?? '', 40), str($o['pay'] ?? '', 40), (int)($o['at'] ?? nowMs()), je($o)]);
}
/* Réservation : date et heure valides et à venir, selon le fuseau du restaurant (Africa/Abidjan par défaut) */
function resaTz(array $cfg): DateTimeZone {
  $tz = (string)($cfg['tz'] ?? '');
  return new DateTimeZone(in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Africa/Abidjan');
}
function checkResaWhen(array $cfg, $date, $h, ?DateTimeImmutable $now = null): void {
  $date = (string)$date; $h = (string)$h;
  if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) fail('Date de réservation invalide. Choisissez une date dans le calendrier.');
  if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h)) fail('Heure de réservation invalide. Choisissez un créneau.');
  $tz = resaTz($cfg);
  $now = ($now ?? new DateTimeImmutable('now'))->setTimezone($tz);
  if ($date < $now->format('Y-m-d')) fail('Cette date est déjà passée. Choisissez un jour à venir.');
  if ($date === $now->format('Y-m-d') && $h <= $now->format('H:i')) fail('Ce créneau est déjà passé (il est ' . $now->format('H:i') . '). Choisissez une heure plus tard ou un autre jour.');
}
function putResa(int $rid, array $x, ?string $token = null): void {
  db()->prepare('INSERT INTO reservations (restaurant_id,code,token,st,day,at_ms,data) VALUES (?,?,?,?,?,?,?)')
    ->execute([$rid, str($x['id'] ?? '', 40), $token, str($x['st'] ?? 'attente', 20), str($x['date'] ?? '', 10), (int)($x['at'] ?? nowMs()), je($x)]);
}
function putReview(int $rid, array $x): void {
  db()->prepare('INSERT INTO reviews (restaurant_id,code,stars,at_ms,data) VALUES (?,?,?,?,?)')
    ->execute([$rid, str($x['id'] ?? '', 40), max(1, min(5, (int)($x['s'] ?? 5))), (int)($x['at'] ?? nowMs()), je($x)]);
}

function createResto(string $slug, array $doc): void {
  noInlineImages($doc);
  $cfg = is_array($doc['cfg'] ?? null) ? $doc['cfg'] : [];
  if (!preg_match('/^\d{4}$/', (string)($cfg['pin'] ?? ''))) $cfg['pin'] = (string)random_int(1000, 9999);
  $menu = ['cats' => $doc['cats'] ?? [], 'prods' => $doc['prods'] ?? [], 'promos' => $doc['promos'] ?? [], 'gallery' => $doc['gallery'] ?? []];
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $pdo->prepare('INSERT INTO restaurants (slug,cfg,menu,seq) VALUES (?,?,?,?)')->execute([$slug, je((object)$cfg), je($menu), max(1000, (int)($doc['seq'] ?? 1000))]);
    $rid = (int)$pdo->lastInsertId();
    $seen = [];
    foreach (($doc['orders'] ?? []) as $o) if (is_array($o) && !isset($seen['o' . ($o['id'] ?? '')])) { $seen['o' . ($o['id'] ?? '')] = 1; putOrder($rid, $o); }
    foreach (($doc['resas'] ?? []) as $x) if (is_array($x) && !isset($seen['r' . ($x['id'] ?? '')])) { $seen['r' . ($x['id'] ?? '')] = 1; putResa($rid, $x); }
    foreach (($doc['reviews'] ?? []) as $x) if (is_array($x) && !isset($seen['v' . ($x['id'] ?? '')])) { $seen['v' . ($x['id'] ?? '')] = 1; putReview($rid, $x); }
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}

/* ---------- Commande client ---------- */
const JEKO_METHODS = ['wave' => 'wave', 'om' => 'orange', 'mtn' => 'mtn', 'moov' => 'moov'];

/* Paiement en ligne possible pour ce restaurant ? (clés Jèko dans roro-config.php + magasin Jèko choisi par le studio) */
function jekoReady(array $cfg): bool {
  /* En pause : le compte Jèko de roro-config.php est celui de RORO DEV (abonnements).
     Les paiements des clients iront plus tard sur le compte Jèko de chaque restaurant. */
  return false;
}
/* Abonnements : les restaurants paient RORO DEV sur son magasin Jèko */
function jekoSubReady(): bool {
  $c = config();
  return !empty($c['jeko_api_key']) && !empty($c['jeko_api_key_id']) && (setting('jeko_sub_store') ?? '') !== '';
}

/* Vérifie la commande et recalcule tout côté serveur. Ne modifie rien. */
/* ---------- Options des plats (suppléments, tailles…) ---------- */
const SPICE_LABELS = ['Doux', 'Moyen', 'Épicé'];
const OLD_CART_MSG = 'L’application a été mise à jour. Actualisez la page, puis revérifiez votre panier avant de commander.';
function optCatalog(): array {
  static $c = null;
  return $c ??= require __DIR__ . '/options.php';
}
/* Format attendu par l'app client : choix [libellé, prix, id] ; suppléments [emoji, libellé, prix, id] */
function optCatalogClient(): array {
  $out = [];
  foreach (optCatalog() as $cat => $groups) {
    $out[$cat] = array_map(function ($g) {
      $x = ['id' => $g['id'], 'n' => $g['n'], 't' => $g['t']];
      if ($g['t'] === 'seg' || $g['t'] === 'grid') { $x['req'] = 1; $x['ch'] = array_map(fn($c) => [$c['l'], (int)$c['px'], $c['id']], $g['ch']); }
      if ($g['t'] === 'many') $x['ch'] = array_map(fn($c) => [$c['e'] ?? '', $c['l'], (int)$c['px'], $c['id']], $g['ch']);
      return $x;
    }, $groups);
  }
  return $out;
}
/* Prix unitaire et libellé d'une ligne de panier, recalculés UNIQUEMENT à partir du prix du plat
   et des identifiants d'options du catalogue. Les prix et libellés envoyés par le navigateur sont ignorés. */
function priceLine(array $p, array $c): array {
  if (!array_key_exists('opt', $c) || !is_array($c['opt'])) fail(OLD_CART_MSG, 409);
  $groups = optCatalog()[(string)($p['c'] ?? '')] ?? [];
  $name = (string)($p['n'] ?? 'Un plat');
  $sel = $c['opt'];
  $ext = $c['ext'] ?? [];
  if (!is_array($ext) || count($ext) > 20) fail('Suppléments invalides pour « ' . $name . ' ». Revérifiez votre panier.', 409);
  $ext = array_map('strval', array_values($ext));
  if (count($ext) !== count(array_unique($ext))) fail('Un supplément est en double pour « ' . $name . ' ». Revérifiez votre panier.', 409);
  $single = []; $many = null; $spice = false;
  foreach ($groups as $g) {
    if ($g['t'] === 'seg' || $g['t'] === 'grid') $single[$g['id']] = $g;
    elseif ($g['t'] === 'many') $many = $g;
    elseif ($g['t'] === 'spice') $spice = true;
  }
  foreach ($sel as $gid => $_) if (!isset($single[(string)$gid])) fail('Option inconnue pour « ' . $name . ' ». ' . OLD_CART_MSG, 409);
  $unit = (int)($p['px'] ?? 0); $lab = [];
  foreach ($groups as $g) {
    if (isset($single[$g['id']])) {
      $cid = (string)($sel[$g['id']] ?? '');
      $ch = null;
      foreach ($g['ch'] as $x) if ($x['id'] === $cid) { $ch = $x; break; }
      if (!$ch) fail('Choix « ' . $g['n'] . ' » manquant ou retiré pour « ' . $name . ' ». ' . OLD_CART_MSG, 409);
      $unit += (int)$ch['px']; $lab[] = $ch['l'];
    } elseif ($g['t'] === 'spice') {
      $pim = $c['pim'] ?? null;
      if ($pim !== null) {
        if (!is_int($pim) || $pim < 0 || $pim >= count(SPICE_LABELS)) fail('Niveau de piment invalide. Revérifiez votre panier.', 409);
        $lab[] = 'Piment ' . mb_strtolower(SPICE_LABELS[$pim]);
      }
    } elseif ($g['t'] === 'many') {
      foreach ($ext as $eid) {
        $ch = null;
        foreach ($g['ch'] as $x) if ($x['id'] === $eid) { $ch = $x; break; }
        if (!$ch) fail('Un supplément de « ' . $name . ' » n’est plus proposé. ' . OLD_CART_MSG, 409);
        $unit += (int)$ch['px']; $lab[] = '+ ' . $ch['l'];
      }
    }
  }
  if ($ext && !$many) fail('« ' . $name . ' » ne propose pas de suppléments. Revérifiez votre panier.', 409);
  return ['unit' => $unit, 'ol' => implode(' · ', $lab), 'opt' => (object)array_map('strval', $sel), 'ext' => $ext, 'pim' => $spice && isset($c['pim']) ? (int)$c['pim'] : null];
}

function buildOrder(array $r, array $o): array {
  $cfg = jd($r['cfg']); $menu = jd($r['menu']);
  if (($cfg['actif'] ?? true) === false) fail('Service momentanément indisponible', 403);
  if (($cfg['accepte'] ?? true) === false) fail('Le restaurant ne prend pas de commandes pour le moment', 409);
  $mode = (string)($o['mode'] ?? '');
  if (!in_array($mode, ['livraison', 'emporter', 'place'], true) || (($cfg['modes'][$mode] ?? true) === false)) fail('Mode de commande indisponible');
  $payKey = array_search((string)($o['pay'] ?? ''), PAY_LABELS, true);
  if ($payKey === false || (($cfg['pays'][$payKey] ?? true) === false)) fail('Moyen de paiement indisponible');
  $client = str($o['client'] ?? '', 60); $tel = str($o['tel'] ?? '', 30);
  if ($client === '' || $tel === '') fail('Nom et téléphone requis');

  $prods = $menu['prods'] ?? [];
  $idx = [];
  foreach ($prods as $i => $p) $idx[(string)($p['id'] ?? '')] = $i;
  $items = []; $need = [];
  $list = is_array($o['items'] ?? null) ? array_slice($o['items'], 0, 60) : [];
  if (!$list) fail('Votre panier est vide');
  foreach ($list as $c) {
    $pid = (string)($c['id'] ?? '');
    if (!isset($idx[$pid])) fail('Un plat n’est plus au menu. Vérifiez votre panier.', 409);
    $p = $prods[$idx[$pid]];
    $qty = max(1, min(50, (int)($c['qty'] ?? 1)));
    if (($p['dispo'] ?? true) === false) fail(($p['n'] ?? 'Un plat') . ' : indisponible', 409);
    $line = priceLine($p, is_array($c) ? $c : []);
    $unit = $line['unit'];   // prix du serveur : plat + options du catalogue
    if ((int)($c['unit'] ?? -1) !== $unit) fail('Le prix de « ' . ($p['n'] ?? 'un plat') . ' » a changé : ' . number_format($unit, 0, ',', ' ') . ' F l’unité. Revérifiez votre panier avant de commander.', 409);
    $need[$pid] = ($need[$pid] ?? 0) + $qty;
    $im = (string)($p['img'] ?? '');
    $items[] = ['id' => $pid, 'n' => (string)$p['n'], 'img' => strncmp($im, 'data:', 5) === 0 ? '' : $im, 'qty' => $qty, 'unit' => $unit, 'ol' => $line['ol'],
      'opt' => $line['opt'], 'ext' => $line['ext'], 'pim' => $line['pim'], 'note' => str($c['note'] ?? '', 200)];
  }
  foreach ($need as $pid => $q) {
    $p = $prods[$idx[$pid]];
    if (isset($p['stock']) && $p['stock'] !== null && (int)$p['stock'] < $q) fail(($p['n'] ?? 'Un plat') . ' : stock insuffisant', 409);
  }

  /* Totaux recalculés ici : le client ne peut pas choisir son prix */
  $sub = array_sum(array_map(fn($c) => $c['unit'] * $c['qty'], $items));
  $disc = 0; $ship = $mode === 'livraison' ? (int)($cfg['fraisLiv'] ?? 0) : 0;
  $code = str($o['promo'] ?? '', 30);
  if ($code !== '' && (($cfg['modules']['promos'] ?? true) !== false)) {
    foreach (($menu['promos'] ?? []) as $pr) {
      if (($pr['c'] ?? '') !== $code || empty($pr['actif'])) continue;
      if (!empty($pr['min']) && $sub < (int)$pr['min']) break;
      $type = $pr['type'] ?? '';
      if ($type === 'pct') $disc = (int)round($sub * (int)$pr['val'] / 100);
      elseif ($type === 'fixe') $disc = min($sub, (int)$pr['val']);
      if ($type === 'livraison') $ship = 0;
      break;
    }
  }
  if ($sub >= (int)($cfg['livOfferte'] ?? PHP_INT_MAX)) $ship = 0;
  $serv = $sub ? (int)($cfg['fraisServ'] ?? 0) : 0;
  $T = ['sub' => $sub, 'disc' => $disc, 'ship' => $ship, 'serv' => $serv, 'tot' => max(0, $sub - $disc + $ship + $serv)];
  if (isset($o['T']['tot']) && (int)$o['T']['tot'] !== $T['tot']) fail('Le total a changé (prix ou promotion mis à jour). Vérifiez votre panier.', 409);

  $det = [];
  foreach ((is_array($o['det'] ?? null) ? array_slice($o['det'], 0, 10, true) : []) as $k => $v) $det[str($k, 20)] = str($v, 200);

  return ['order' => ['items' => $items, 'T' => $T, 'mode' => $mode, 'addr' => $mode === 'livraison' ? str($o['addr'] ?? '', 160) : '',
    'det' => (object)$det, 'pay' => PAY_LABELS[$payKey], 'client' => $client, 'tel' => $tel], 'need' => $need, 'payKey' => $payKey];
}

/* Enregistre la commande (dans une transaction déjà ouverte, restaurant verrouillé) : numéro, stock, temps réel */
function commitOrder(array $r, array $order, array $need, string $token, bool $forceStock = false): array {
  $pdo = db();
  $menu = jd($r['menu']); $cfg = jd($r['cfg']);
  $prods = $menu['prods'] ?? [];
  foreach ($prods as &$p) {
    $pid = (string)($p['id'] ?? '');
    if (!isset($need[$pid]) || !isset($p['stock']) || $p['stock'] === null) continue;
    if (!$forceStock && (int)$p['stock'] < $need[$pid]) fail(($p['n'] ?? 'Un plat') . ' : stock insuffisant', 409);
    $p['stock'] = max(0, (int)$p['stock'] - $need[$pid]);   // une commande déjà payée est toujours honorée
  }
  unset($p);
  $seq = (int)$r['seq']; $prefix = initials((string)($cfg['nom'] ?? ''));
  $chk = $pdo->prepare('SELECT 1 FROM orders WHERE restaurant_id=? AND code=?');
  do { $seq++; $codeO = $prefix . '-' . $seq; $chk->execute([$r['id'], $codeO]); } while ($chk->fetchColumn());
  $order = ['id' => $codeO, 'at' => nowMs()] + $order + ['st' => 0];
  putOrder((int)$r['id'], $order, $token);
  $menu['prods'] = $prods;
  $pdo->prepare('UPDATE restaurants SET menu=?, seq=?, rev=rev+1 WHERE id=?')->execute([je($menu), $seq, $r['id']]);
  return $order;
}

/* Commande sans paiement en ligne : espèces, ou démonstration (paiement simulé) */
function placeOrder(array $in): array {
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $r = resto($in['r'] ?? '', true);
    if (!$r) fail('Restaurant introuvable', 404);
    $b = buildOrder($r, is_array($in['order'] ?? null) ? $in['order'] : []);
    $cfg = jd($r['cfg']);
    if ($b['payKey'] !== 'cash' && (jekoReady($cfg) || empty($cfg['auto']))) fail('Ce moyen de paiement se règle en ligne. Réessayez.', 409);
    $token = bin2hex(random_bytes(16));
    $order = commitOrder($r, $b['order'], $b['need'], $token);
    $pdo->commit();
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  hit('order');
  $r = resto($r['slug']);
  return ['ok' => true, 'order' => $order, 'token' => $token, 'rev' => (int)$r['rev'], 'doc' => docFor($r, roleFor($r['slug']), $in['tok'] ?? [])];
}

/* ---------- Paiement en ligne Jèko (Wave, Orange Money, MTN, Moov) ----------
   1. pay_start : on vérifie la commande, on crée une demande de paiement Jèko, le client part sur la page Jèko.
   2. Le client revient sur l'app (?paid=REF) qui demande pay_status ; Jèko prévient aussi le serveur (webhook).
   3. Dans les deux cas, on redemande le statut à Jèko : la commande n'est créée que si Jèko dit « success ».
   Le restaurant ne voit donc que les commandes payées. */
function ensurePayments(): void {
  db()->exec("CREATE TABLE IF NOT EXISTS payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT UNSIGNED NOT NULL,
    reference VARCHAR(100) NOT NULL UNIQUE,
    token CHAR(32) NOT NULL,
    jeko_id VARCHAR(64) NULL,
    method VARCHAR(20) NOT NULL,
    amount INT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    error VARCHAR(40) NULL,
    order_code VARCHAR(40) NULL,
    draft LONGTEXT NOT NULL,
    created_ms BIGINT NOT NULL,
    checked_at INT UNSIGNED NOT NULL DEFAULT 0,
    KEY ix_pay_jeko (jeko_id),
    CONSTRAINT fk_pay_r FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function jeko(string $method, string $path, ?array $body = null): array {
  $c = config();
  $ch = curl_init(rtrim($c['jeko_api_url'] ?? 'https://api.jeko.africa', '/') . $path);
  $h = ['X-API-KEY: ' . $c['jeko_api_key'], 'X-API-KEY-ID: ' . $c['jeko_api_key_id'], 'Accept: application/json'];
  if ($body !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, je($body)); }
  curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8]);
  $raw = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);
  if ($raw === false) { error_log('[roro] Jèko injoignable : ' . $err); fail('Le service de paiement ne répond pas. Réessayez dans un instant.', 502); }
  $j = json_decode((string)$raw, true);
  if ($code >= 400 || !is_array($j)) {
    error_log('[roro] Jèko ' . $method . ' ' . $path . ' → ' . $code . ' ' . substr((string)$raw, 0, 300));
    $id = is_array($j) ? (string)($j['id'] ?? $j['code'] ?? '') : '';
    $msg = [
      'business_not_enabled_for_api_access' => 'Le compte Jèko n’est pas encore activé pour l’API.',
      'store_not_found' => 'Le magasin Jèko de ce restaurant est introuvable. Prévenez le restaurant.',
      'unsupported_payment_method' => 'Ce moyen de paiement n’est pas activé sur le compte Jèko.',
      'monthly_collection_limit_exceeded' => 'Le plafond de paiements du restaurant est atteint. Payez en espèces.',
      'operating_balance_limit_exceeded' => 'Le plafond de paiements du restaurant est atteint. Payez en espèces.',
    ][$id] ?? 'Le paiement n’a pas pu démarrer. Réessayez ou payez en espèces.';
    fail($msg, 502);
  }
  return $j;
}
function siteUrl(): string {
  $c = config();
  if (!empty($c['site_url'])) return rtrim($c['site_url'], '/');
  $dir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php'))), '/');
  return 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

function payStart(array $in): array {
  ensurePayments();
  $r = resto($in['r'] ?? '');
  if (!$r) fail('Restaurant introuvable', 404);
  $cfg = jd($r['cfg']);
  if (!jekoReady($cfg)) fail('Le paiement en ligne n’est pas encore activé pour ce restaurant.', 409);
  $b = buildOrder($r, is_array($in['order'] ?? null) ? $in['order'] : []);
  if (!isset(JEKO_METHODS[$b['payKey']])) fail('Choisissez Wave, Orange Money, MTN ou Moov pour payer en ligne.');
  $amount = (int)$b['order']['T']['tot'];
  if ($amount < 100) fail('Montant trop faible pour un paiement en ligne');
  $ref = 'RR' . strtoupper(substr(preg_replace('/[^a-z0-9]/', '', $r['slug']), 0, 10)) . '-' . strtoupper(bin2hex(random_bytes(6)));
  $token = bin2hex(random_bytes(16));
  db()->prepare('INSERT INTO payments (restaurant_id,reference,token,method,amount,draft,created_ms) VALUES (?,?,?,?,?,?,?)')
    ->execute([$r['id'], $ref, $token, $b['payKey'], $amount, je(['order' => $b['order'], 'need' => $b['need']]), nowMs()]);
  hit('order');
  $back = siteUrl() . '/index.html?r=' . rawurlencode($r['slug']);
  $res = jeko('POST', '/partner_api/payment_requests', [
    'storeId' => (string)$cfg['jekoStore'], 'amountCents' => $amount * 100, 'currency' => 'XOF', 'reference' => $ref,
    'paymentDetails' => ['type' => 'redirect', 'data' => ['paymentMethod' => JEKO_METHODS[$b['payKey']], 'successUrl' => $back . '&paid=' . $ref, 'errorUrl' => $back . '&payerr=' . $ref]],
  ]);
  if (empty($res['id']) || empty($res['redirectUrl'])) fail('Le paiement n’a pas pu démarrer. Réessayez.', 502);
  db()->prepare('UPDATE payments SET jeko_id=? WHERE reference=?')->execute([(string)$res['id'], $ref]);
  return ['ok' => true, 'reference' => $ref, 'token' => $token, 'redirectUrl' => (string)$res['redirectUrl'], 'amount' => $amount];
}

/* Demande le statut à Jèko et, si payé, crée la commande (une seule fois, même si on est appelé plusieurs fois) */
function payCheck(array $p, bool $force = false): array {
  if ($p['status'] === 'success' || !$p['jeko_id'] || ($p['status'] === 'error' && !$force)) return $p;
  if (!$force && time() - (int)$p['checked_at'] < 3) return $p;
  db()->prepare('UPDATE payments SET checked_at=? WHERE id=?')->execute([time(), $p['id']]);
  $j = jeko('GET', '/partner_api/payment_requests/' . rawurlencode($p['jeko_id']));
  $st = (string)($j['status'] ?? 'pending');
  if (($j['reference'] ?? $p['reference']) !== $p['reference'] || ($j['id'] ?? '') !== $p['jeko_id']) return $p;
  if ($st === 'error') {
    db()->prepare("UPDATE payments SET status='error', error=? WHERE id=? AND status<>'success'")->execute([str($j['errorReason'] ?? 'FAILED', 40), $p['id']]);
  } elseif ($st === 'success') {
    $pdo = db();
    $pdo->beginTransaction();
    try {
      $q = $pdo->prepare('SELECT * FROM payments WHERE id=? FOR UPDATE');
      $q->execute([$p['id']]);
      $p2 = $q->fetch();
      if ($p2 && $p2['status'] !== 'success') {   // un paiement confirmé en retard est quand même honoré
        $q = $pdo->prepare('SELECT * FROM restaurants WHERE id=? FOR UPDATE');
        $q->execute([$p['restaurant_id']]);
        $r = $q->fetch();
        $d = jd($p2['draft']);
        if (($d['kind'] ?? '') === 'sub') {   // abonnement payé : l'échéance avance d'un mois
          $cfg = jd($r['cfg']);
          $base = max(date('Y-m-d'), preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($cfg['echeance'] ?? '')) ? $cfg['echeance'] : date('Y-m-d'));
          $dt = new DateTime($base);
          $day = (int)$dt->format('d');
          $dt->modify('first day of next month');
          $dt->setDate((int)$dt->format('Y'), (int)$dt->format('m'), min($day, (int)$dt->format('t')));
          $cfg['echeance'] = $dt->format('Y-m-d');
          $hist = is_array($cfg['abos'] ?? null) ? $cfg['abos'] : [];
          array_unshift($hist, ['at' => nowMs(), 'montant' => (int)$p2['amount'], 'via' => PAY_LABELS[$p2['method']] ?? $p2['method'], 'ref' => $p2['reference'], 'jusqua' => $cfg['echeance']]);
          $cfg['abos'] = array_slice($hist, 0, 24);
          $pdo->prepare('UPDATE restaurants SET cfg=?, rev=rev+1 WHERE id=?')->execute([je((object)$cfg), $r['id']]);
          $pdo->prepare("UPDATE payments SET status='success', order_code=? WHERE id=?")->execute([$cfg['echeance'], $p2['id']]);
          $pdo->commit();
          bumpStudio();
          $q = db()->prepare('SELECT * FROM payments WHERE id=?');
          $q->execute([$p['id']]);
          return $q->fetch();
        }
        $order = $d['order']; $order['paid'] = ['ref' => $p2['reference'], 'via' => 'Jèko', 'tx' => str($j['transaction']['id'] ?? '', 60)];
        $o = commitOrder($r, $order, $d['need'] ?? [], $p2['token'], true);
        $pdo->prepare("UPDATE payments SET status='success', order_code=? WHERE id=?")->execute([$o['id'], $p2['id']]);
      }
      $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  }
  $q = db()->prepare('SELECT * FROM payments WHERE id=?');
  $q->execute([$p['id']]);
  return $q->fetch();
}

function subStart(array $in): array {
  ensurePayments();
  $r = resto($in['r'] ?? '');
  if (!$r) fail('Restaurant introuvable', 404);
  if (roleFor($r['slug']) === 'client') fail('Reconnectez-vous à votre espace', 401);
  if (!jekoSubReady()) fail('Le paiement de l’abonnement n’est pas encore activé. Contactez RORO DEV.', 409);
  $cfg = jd($r['cfg']);
  $amount = (int)($cfg['tarif'] ?? 0);
  if ($amount < 100) fail('Aucun montant d’abonnement n’est défini. Contactez RORO DEV.', 409);
  $payKey = (string)($in['method'] ?? '');
  if (!isset(JEKO_METHODS[$payKey])) fail('Choisissez Wave, Orange Money, MTN ou Moov');
  $ref = 'ABO-' . strtoupper(substr(preg_replace('/[^a-z0-9]/', '', $r['slug']), 0, 10)) . '-' . strtoupper(bin2hex(random_bytes(5)));
  $token = bin2hex(random_bytes(16));
  db()->prepare('INSERT INTO payments (restaurant_id,reference,token,method,amount,draft,created_ms) VALUES (?,?,?,?,?,?,?)')
    ->execute([$r['id'], $ref, $token, $payKey, $amount, je(['kind' => 'sub', 'plan' => (string)($cfg['plan'] ?? ''), 'months' => 1]), nowMs()]);
  $back = siteUrl() . '/admin.html?r=' . rawurlencode($r['slug']);
  $res = jeko('POST', '/partner_api/payment_requests', [
    'storeId' => (string)setting('jeko_sub_store'), 'amountCents' => $amount * 100, 'currency' => 'XOF', 'reference' => $ref,
    'paymentDetails' => ['type' => 'redirect', 'data' => ['paymentMethod' => JEKO_METHODS[$payKey], 'successUrl' => $back . '&subpaid=' . $ref, 'errorUrl' => $back . '&suberr=' . $ref]],
  ]);
  if (empty($res['id']) || empty($res['redirectUrl'])) fail('Le paiement n’a pas pu démarrer. Réessayez.', 502);
  db()->prepare('UPDATE payments SET jeko_id=? WHERE reference=?')->execute([(string)$res['id'], $ref]);
  return ['ok' => true, 'reference' => $ref, 'token' => $token, 'redirectUrl' => (string)$res['redirectUrl'], 'amount' => $amount];
}
/* Derniers paiements d'abonnement, pour le studio */
function subList(): array {
  ensurePayments();
  $q = db()->query("SELECT p.reference,p.method,p.amount,p.status,p.error,p.order_code,p.created_ms,r.slug,r.cfg FROM payments p JOIN restaurants r ON r.id=p.restaurant_id WHERE p.reference LIKE 'ABO-%' AND p.status<>'pending' ORDER BY p.id DESC LIMIT 40");
  return array_map(fn($x) => ['ref' => $x['reference'], 'slug' => $x['slug'], 'nom' => (string)(jd($x['cfg'])['nom'] ?? $x['slug']), 'via' => PAY_LABELS[$x['method']] ?? $x['method'],
    'montant' => (int)$x['amount'], 'status' => $x['status'], 'error' => $x['error'], 'jusqua' => $x['status'] === 'success' ? $x['order_code'] : null, 'at' => (int)$x['created_ms']], $q->fetchAll());
}

function payStatus(array $in): array {
  ensurePayments();
  $q = db()->prepare('SELECT * FROM payments WHERE reference=?');
  $q->execute([str($in['ref'] ?? '', 100)]);
  $p = $q->fetch();
  if (!$p || !hash_equals($p['token'], (string)($in['token'] ?? ''))) fail('Paiement introuvable', 404);
  $p = payCheck($p);
  $out = ['ok' => true, 'status' => $p['status'], 'error' => $p['error'], 'amount' => (int)$p['amount']];
  if ($p['status'] === 'success') { $out['order'] = $p['order_code']; $out['echeance'] = $p['order_code']; }
  if ($p['status'] === 'pending' && nowMs() - (int)$p['created_ms'] > 31 * 60000) $out['status'] = 'error';   // Jèko expire au bout de 30 min
  return $out;
}

/* ---------- Modifications envoyées par les pages ----------
   Chaque opération : {k:'cfg', set:{…}} | {k:'cats'|'promos'|'gallery', v:[…]}
   | {k:'prod'|'order'|'resa'|'review', id, add:{…} | set:{…} | del:1} | {k:'prodOrder', ids:[…]} */
function applyOps(array $r0, string $role, array $ops): array {
  $isStaff = $role === 'admin' || $role === 'studio';
  if (count($ops) > 500) fail('Trop de modifications d’un coup');
  if ($isStaff) noInlineImages($ops);
  $tokens = ['r' => []];
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $r = resto($r0['slug'], true);
    $rid = (int)$r['id'];
    $cfg = jd($r['cfg']); $menu = jd($r['menu']);
    $menuChanged = false; $cfgChanged = false; $other = false;
    $deny = fn() => fail('Action non autorisée. Reconnectez-vous.', 403);

    foreach ($ops as $op) {
      if (!is_array($op)) continue;
      $k = $op['k'] ?? ''; $id = str($op['id'] ?? '', 40);
      switch ($k) {
      case 'cfg':
        if (!$isStaff) $deny();
        foreach ((array)($op['set'] ?? []) as $f => $v) {
          if ($role === 'admin' && !in_array($f, ADMIN_CFG, true)) continue;
          if ($f === 'pin' && !preg_match('/^\d{4}$/', (string)$v)) fail('Le code du restaurant doit faire 4 chiffres');
          if ($v === null) unset($cfg[$f]); else $cfg[$f] = $v;
          $cfgChanged = true;
        }
        break;
      case 'cats': case 'promos': case 'gallery':
        if (!$isStaff) $deny();
        $menu[$k] = array_values(is_array($op['v'] ?? null) ? $op['v'] : []);
        $menuChanged = true;
        break;
      case 'prodOrder':
        if (!$isStaff) $deny();
        $pos = array_flip(array_map('strval', (array)($op['ids'] ?? [])));
        $prods = $menu['prods'] ?? [];
        usort($prods, fn($a, $b) => ($pos[$a['id']] ?? 1e9) <=> ($pos[$b['id']] ?? 1e9));
        $menu['prods'] = $prods; $menuChanged = true;
        break;
      case 'prod':
        if (!$isStaff) $deny();
        $prods = $menu['prods'] ?? []; $i = null;
        foreach ($prods as $j => $p) if ((string)($p['id'] ?? '') === $id) { $i = $j; break; }
        if (!empty($op['del'])) { if ($i !== null) array_splice($prods, $i, 1); }
        elseif (is_array($op['add'] ?? null)) { $p = $op['add']; $p['id'] = $id; if ($i !== null) $prods[$i] = $p; else array_unshift($prods, $p); }
        elseif (is_array($op['set'] ?? null) && $i !== null) {
          foreach ($op['set'] as $f => $v) {
            if ($f === '_dstock') continue;
            if ($f === 'stock' && isset($op['set']['_dstock']) && isset($prods[$i]['stock']) && $prods[$i]['stock'] !== null && $v !== null) {
              $prods[$i]['stock'] = max(0, (int)$prods[$i]['stock'] + (int)$op['set']['_dstock']);   // ajout relatif : ne perd pas les ventes en cours
            } elseif ($v === null && $f !== 'stock') unset($prods[$i][$f]);
            else $prods[$i][$f] = $v;
          }
        }
        $menu['prods'] = array_values($prods); $menuChanged = true;
        break;
      case 'order':
        if (!$isStaff) $deny();
        if (!empty($op['del'])) { if ($role !== 'studio') $deny(); $pdo->prepare('DELETE FROM orders WHERE restaurant_id=? AND code=?')->execute([$rid, $id]); }
        elseif (is_array($op['add'] ?? null)) { if ($role !== 'studio') $deny(); $o = $op['add']; $o['id'] = $id; putOrder($rid, $o); }
        elseif (array_key_exists('st', (array)($op['set'] ?? []))) {
          $st = max(-1, min(4, (int)$op['set']['st']));
          $q = $pdo->prepare('SELECT id,data FROM orders WHERE restaurant_id=? AND code=? FOR UPDATE');
          $q->execute([$rid, $id]);
          if ($row = $q->fetch()) { $d = jd($row['data']); $d['st'] = $st; $pdo->prepare('UPDATE orders SET st=?, data=? WHERE id=?')->execute([$st, je($d), $row['id']]); }
        }
        $other = true;
        break;
      case 'resa':
        if (is_array($op['add'] ?? null)) {
          $x = $op['add'];
          $clean = ['id' => $id ?: 'R' . bin2hex(random_bytes(4)), 'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($x['date'] ?? '')) ? $x['date'] : '', 'h' => str($x['h'] ?? '', 5),
                    'n' => max(1, min(60, (int)($x['n'] ?? 2))), 'z' => str($x['z'] ?? '', 30), 'nom' => str($x['nom'] ?? '', 60), 'tel' => str($x['tel'] ?? '', 30), 'ms' => str($x['ms'] ?? '', 200),
                    'st' => $isStaff && in_array($x['st'] ?? '', RESA_ST, true) ? $x['st'] : 'attente', 'at' => nowMs()];
          if ($clean['nom'] === '' || $clean['tel'] === '') fail('Réservation incomplète : nom et téléphone requis');
          checkResaWhen($cfg, $x['date'] ?? '', $x['h'] ?? '');
          if (!$isStaff) { throttle('resa', 10, 3600, 'Trop de réservations. Réessayez plus tard.'); hit('resa'); }
          $token = $isStaff ? null : bin2hex(random_bytes(16));
          putResa($rid, $clean, $token);
          if ($token) $tokens['r'][$clean['id']] = $token;
        } else {
          $q = $pdo->prepare('SELECT id,token,data FROM reservations WHERE restaurant_id=? AND code=? FOR UPDATE');
          $q->execute([$rid, $id]);
          $row = $q->fetch();
          if (!$row) break;
          if (!$isStaff) {   // le client peut seulement annuler SA réservation
            $tk = (string)(($op['tok'] ?? '') ?: '');
            if (!$row['token'] || !hash_equals($row['token'], $tk) || ($op['set']['st'] ?? '') !== 'annulée' || count((array)$op['set']) !== 1) $deny();
          }
          if (!empty($op['del'])) { $pdo->prepare('DELETE FROM reservations WHERE id=?')->execute([$row['id']]); }
          elseif (is_array($op['set'] ?? null)) {
            $d = jd($row['data']);
            // Déplacer une réservation : le nouveau créneau doit être à venir. Changer seulement le statut reste
            // possible pour une réservation passée (le gérant peut toujours la traiter).
            $nd = array_key_exists('date', $op['set']) ? $op['set']['date'] : ($d['date'] ?? '');
            $nh = array_key_exists('h', $op['set']) ? $op['set']['h'] : ($d['h'] ?? '');
            if ((string)$nd !== (string)($d['date'] ?? '') || (string)$nh !== (string)($d['h'] ?? '')) checkResaWhen($cfg, $nd, $nh);
            foreach ($op['set'] as $f => $v) if ($f !== 'id' && $f !== 'at') $d[$f] = $v;
            if (!in_array($d['st'] ?? '', RESA_ST, true)) $d['st'] = 'attente';
            $pdo->prepare('UPDATE reservations SET st=?, day=?, data=? WHERE id=?')->execute([$d['st'], str($d['date'] ?? '', 10), je($d), $row['id']]);
          }
        }
        $other = true;
        break;
      case 'review':
        if (is_array($op['add'] ?? null)) {
          $x = $op['add'];
          if (!$isStaff) { throttle('review', 5, 3600, 'Vous avez déjà publié plusieurs avis. Réessayez plus tard.'); hit('review'); }
          $t = str($x['t'] ?? '', 800);
          if (mb_strlen($t) < 3) fail('Avis trop court');
          putReview($rid, ['id' => $id ?: bin2hex(random_bytes(5)), 'n' => str($x['n'] ?? 'Client', 40) ?: 'Client', 's' => max(1, min(5, (int)($x['s'] ?? 5))), 'at' => nowMs(), 't' => $t]);
        } else {
          if (!$isStaff) $deny();
          if (!empty($op['del'])) $pdo->prepare('DELETE FROM reviews WHERE restaurant_id=? AND code=?')->execute([$rid, $id]);
          elseif (is_array($op['set'] ?? null)) {
            $q = $pdo->prepare('SELECT id,data FROM reviews WHERE restaurant_id=? AND code=? FOR UPDATE');
            $q->execute([$rid, $id]);
            if ($row = $q->fetch()) {
              $d = jd($row['data']);
              foreach ($op['set'] as $f => $v) if (!in_array($f, ['id', 'n', 's', 't', 'at'], true) || $role === 'studio') { if ($v === null) unset($d[$f]); else $d[$f] = is_string($v) ? str($v, 800) : $v; }
              $pdo->prepare('UPDATE reviews SET data=? WHERE id=?')->execute([je($d), $row['id']]);
            }
          }
        }
        $other = true;
        break;
      default:
        break;   // champs non synchronisés (ex. seq) : ignorés
      }
    }
    if ($menuChanged || $cfgChanged) {
      $pdo->prepare('UPDATE restaurants SET cfg=?, menu=? WHERE id=?')->execute([je((object)$cfg), je($menu), $rid]);
    }
    if ($menuChanged || $cfgChanged || $other) bump($rid);
    $pdo->commit();
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  if ($cfgChanged) bumpStudio();
  return $tokens;
}

/* ---------- Photos : vérifiées, réduites et réenregistrées en JPEG ---------- */
function saveImage(string $data): string {
  if (!preg_match('#^data:image/(jpeg|jpg|png|webp|gif);base64,#', $data, $m)) fail('Ce fichier n’est pas une image');
  $bin = base64_decode(substr($data, strlen($m[0])), true);
  if ($bin === false || strlen($bin) > 8_000_000) fail('Image trop lourde (8 Mo maximum)');
  $info = @getimagesizefromstring($bin);
  if (!$info || $info[0] < 1 || $info[0] * $info[1] > 40_000_000) fail('Image illisible');
  $src = @imagecreatefromstring($bin);
  if (!$src) fail('Image illisible');
  [$w, $h] = [imagesx($src), imagesy($src)];
  $s = min(1, 1600 / max($w, $h));
  $nw = max(1, (int)round($w * $s)); $nh = max(1, (int)round($h * $s));
  $dst = imagecreatetruecolor($nw, $nh);
  imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
  imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
  $rel = 'uploads/' . date('Y/m') . '/' . bin2hex(random_bytes(12)) . '.jpg';
  $abs = dirname(__DIR__) . '/' . $rel;
  if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0755, true)) fail('Dossier des photos inaccessible', 500);
  if (!imagejpeg($dst, $abs, 82)) fail('Enregistrement de la photo impossible', 500);
  return $rel;
}
