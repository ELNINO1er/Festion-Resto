<?php
/* Recette de bout en bout par l'API : 46 scénarios, sur une base ISOLÉE et un Jèko SIMULÉ.
   Lancement :  RECETTE_URL=http://localhost:8771 RECETTE_STUDIO_PASS=… php tests/recette-api.php
   Refuse toute autre adresse que localhost : ne peut pas toucher la production ni lancer un vrai paiement.
   Chaque scénario est indépendant du résultat des autres : la recette continue même si l'un échoue. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$BASE = rtrim((string)getenv('RECETTE_URL'), '/');
$PASS = (string)getenv('RECETTE_STUDIO_PASS');
$SECRET = (string)getenv('RECETTE_WEBHOOK_SECRET');   // secret du faux Jèko (test), pour rejouer un webhook
if (!preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?$#', $BASE) || $PASS === '') { fwrite(STDERR, "RECETTE_URL doit être http://localhost:PORT et RECETTE_STUDIO_PASS renseigné.\n"); exit(2); }
$JAR = sys_get_temp_dir() . '/recette-' . getmypid();
@mkdir($JAR);

function api(string $who, string $a, array $in = [], bool $hdr = true): array {
  global $BASE, $JAR;
  $ch = curl_init("$BASE/api/index.php?a=$a");
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($in), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $hdr ? ['X-Roro: 1'] : []),
    CURLOPT_COOKIEJAR => "$JAR/$who", CURLOPT_COOKIEFILE => "$JAR/$who"]);
  $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  return ['code' => $code, 'j' => json_decode($raw, true) ?? [], 'raw' => $raw];
}
function http(string $url, string $method = 'GET', ?string $body = null, array $h = []): array {
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $h]);
  if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
  $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  return ['code' => $code, 'raw' => $raw];
}
$res = []; $n = 0;
function S(string $id, string $label, callable $fn): void {
  global $res;
  try { $d = $fn(); $res[] = ['OK', $id, $label, is_string($d) ? $d : '']; }
  catch (Throwable $e) { $res[] = ['ÉCHEC', $id, $label, $e->getMessage()]; }
}
function ok(bool $c, string $why): void { if (!$c) throw new Exception($why); }
function okApi(array $r, string $why = ''): array { ok(!empty($r['j']['ok']), ($why ? "$why : " : '') . "HTTP {$r['code']} " . ($r['j']['error'] ?? substr($r['raw'], 0, 160))); return $r['j']; }
function refusedApi(array $r, string $part, int $code = 0): string {
  ok(empty($r['j']['ok']), 'accepté alors qu’il devait être refusé');
  $m = (string)($r['j']['error'] ?? '');
  ok($part === '' || str_contains($m, $part), "refusé avec un message inattendu : « $m » (HTTP {$r['code']}, réponse : " . substr($r['raw'], 0, 200) . ')');
  ok(!$code || $r['code'] === $code, "HTTP {$r['code']} au lieu de $code");
  return "refusé (HTTP {$r['code']}) : « $m »";
}
$T = 'resto-test'; $PIN = '7391'; $PIN2 = '5862';
$ctx = ['tok' => ['o' => [], 'r' => []]];
function cdoc(string $who = 'client'): array { global $T, $ctx; return okApi(api($who, 'doc', ['r' => $T, 'tok' => $ctx['tok']]))['doc']; }
function line(string $id, int $unit, array $opt = [], array $ext = [], $pim = null, int $qty = 1): array { return ['id' => $id, 'qty' => $qty, 'unit' => $unit, 'opt' => $opt, 'ext' => $ext, 'pim' => $pim, 'note' => '']; }
function order(array $items, array $x = []): array { return $x + ['items' => $items, 'mode' => 'emporter', 'pay' => 'Espèces', 'client' => 'Awa Test', 'tel' => '0700000001', 'det' => []]; }
function place(array $o, string $who = 'client'): array { global $T, $ctx; return api($who, 'order', ['r' => $T, 'order' => $o, 'tok' => $ctx['tok']]); }
$G1 = fn(int $q = 1) => line('g1', 9000 + 2500 + 500 + 500 + 800, ['taille' => 'xl', 'acc' => 'frites'], ['oeuf', 'avocat'], 2, $q);  // 13 300 F

/* ======================= STUDIO ======================= */
S('E01', 'Studio : mauvais mot de passe refusé', fn() => refusedApi(api('studio', 'login', ['kind' => 'studio', 'password' => 'mauvais-mdp']), 'incorrect', 401));
S('E02', 'Studio : connexion', function () use ($PASS) { $j = okApi(api('studio', 'login', ['kind' => 'studio', 'password' => $PASS])); ok(!empty($j['me']['studio']), 'session studio absente'); });
S('E03', 'Studio : liste des restaurants (démo présente)', function () use (&$ctx) {
  $j = okApi(api('studio', 'studio')); ok(isset($j['restos']['maison-braise']), 'démo absente'); $ctx['demo'] = $j['restos']['maison-braise'];
  return count($j['restos']) . ' restaurant(s)';
});
S('E04', 'Studio : création du restaurant de test (Premium, tarif 100 F)', function () use (&$ctx, $T, $PIN) {
  $d = $ctx['demo'] ?? null; ok(is_array($d), 'modèle indisponible (E03)');
  $d['cfg'] = array_merge($d['cfg'], ['nom' => 'Resto Test', 'pin' => $PIN, 'auto' => false, 'plan' => 'Premium', 'tarif' => 100, 'echeance' => '2026-12-20', 'tz' => 'Africa/Abidjan', 'accepte' => true]);
  unset($d['cfg']['abos']);
  // Une réservation déjà passée (hier), comme il en existe dans tout restaurant : le gérant doit pouvoir la traiter (E35-E36)
  $hier = (new DateTimeImmutable('yesterday', new DateTimeZone('Africa/Abidjan')))->format('Y-m-d');
  $d['orders'] = []; $d['reviews'] = [];
  $d['resas'] = [['id' => 'RVOLD', 'date' => $hier, 'h' => '20:00', 'n' => 4, 'z' => 'Salle', 'nom' => 'Client Passé', 'tel' => '0700000009', 'ms' => '', 'st' => 'attente', 'at' => (int)(microtime(true) * 1000) - 2 * 86400000]];
  $d['prods'] = array_map(fn($p) => $p['id'] === 'g1' ? ['stock' => 3] + $p : $p, $d['prods']);
  okApi(api('studio', 'resto_create', ['slug' => $T, 'doc' => $d]));
});
S('E05', 'Studio : adresse déjà utilisée refusée', fn() => refusedApi(api('studio', 'resto_create', ['slug' => $T, 'doc' => []]), 'déjà utilisée', 409));
S('E06', 'Studio : agence et WhatsApp support visibles des restaurants', function () {
  okApi(api('studio', 'studio_save', ['agence' => 'RORO DEV', 'support' => '2250700000000']));
  $j = okApi(api('anon', 'studio')); ok(($j['studio']['support'] ?? '') === '2250700000000', 'support non visible');
});
S('E07', 'Studio : ID de magasin Jèko invalide refusé', fn() => refusedApi(api('studio', 'studio_save', ['jekoSubStore' => 'pas-un-uuid']), 'invalide'));
S('E08', 'Studio : ID du magasin Jèko enregistré, abonnements actifs', function () {
  okApi(api('studio', 'studio_save', ['jekoSubStore' => 'bef46d28-4b5a-48a4-8fd2-358ed46f499c']));
  ok(okApi(api('anon', 'studio'))['studio']['abo'] === true, 'abo inactif');
});
S('E09', 'Studio : statut Jèko détaillé, sans aucune valeur secrète', function () {
  $r = api('studio', 'studio'); $j = okApi($r)['studio']['jeko'] ?? null;
  ok(is_array($j), 'statut Jèko absent');
  ok($j['cles'] && $j['magasin'] && $j['webhook'], 'configuration incomplète : ' . json_encode($j));
  ok($j['simule'] === true && $j['encaisse'] === 0, 'simulé/encaissé inattendu : ' . json_encode($j));
  foreach (['test-webhook-secret', 'test-key', 'jeko_webhook_secret', 'db_pass'] as $s) ok(!str_contains($r['raw'], $s), "fuite de « $s »");
  ok(!isset(okApi(api('anon', 'studio'))['studio']['jeko']), 'statut Jèko visible sans session studio');
  return json_encode($j);
});

/* ======================= ESPACE RESTAURANT ======================= */
S('E10', 'Gérant : mauvais code refusé', fn() => refusedApi(api('admin', 'login', ['kind' => 'admin', 'r' => $T, 'pin' => '0000']), 'incorrect', 401));
S('E11', 'Gérant : connexion avec le code', fn() => okApi(api('admin', 'login', ['kind' => 'admin', 'r' => $T, 'pin' => $PIN])) && null);
S('E12', 'Gérant : ne peut pas modifier un autre restaurant', fn() => refusedApi(api('admin', 'sync', ['r' => 'maison-braise', 'ops' => [['k' => 'cfg', 'set' => ['fraisLiv' => 0]]]]), '', 403));
S('E13', 'Gérant : change son code ; l’ancien ne marche plus', function () use ($T, $PIN, $PIN2) {
  okApi(api('admin', 'admin_pin', ['r' => $T, 'current' => $PIN, 'pin' => $PIN2]));
  refusedApi(api('admin2', 'login', ['kind' => 'admin', 'r' => $T, 'pin' => $PIN]), 'incorrect', 401);
  okApi(api('admin2', 'login', ['kind' => 'admin', 'r' => $T, 'pin' => $PIN2]));
});
S('E14', 'Gérant : frais modifiables, nom du restaurant protégé', function () use ($T) {
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'cfg', 'set' => ['fraisLiv' => 1000, 'livOfferte' => 25000, 'nom' => 'Piraté']]]]));
  $c = cdoc()['cfg']; ok($c['fraisLiv'] === 1000 && $c['nom'] === 'Resto Test', 'cfg : ' . json_encode(['fraisLiv' => $c['fraisLiv'], 'nom' => $c['nom']]));
});
S('E15', 'Gérant : ajout d’un plat visible côté client', function () use ($T) {
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'prod', 'id' => 'n1', 'add' => ['n' => 'Plat du jour', 'c' => 'maison', 'px' => 3000, 'dispo' => true, 'stock' => null]]]]));
  ok(in_array('n1', array_column(cdoc()['prods'], 'id'), true), 'plat absent côté client');
});

/* ======================= APP CLIENT ======================= */
S('E16', 'Client : code, tarif, échéance et historique cachés', function () {
  $c = cdoc()['cfg']; foreach (['pin', 'tarif', 'echeance', 'abos', 'plan'] as $k) ok(!array_key_exists($k, $c), "« $k » visible");
});
S('E17', 'Client : catalogue d’options reçu avec des identifiants stables', function () use ($T) {
  $o = okApi(api('client', 'doc', ['r' => $T]))['opt'] ?? null;
  ok(isset($o['grill'][0]['ch'][1][2]) && $o['grill'][0]['ch'][1][2] === 'xl', 'catalogue absent ou sans id');
});
S('E18', 'Client : commande simple en espèces', function () use (&$ctx) {
  $j = okApi(place(order([line('n1', 3000, [], [], null, 2)], ['T' => ['tot' => 6500]])));
  $ctx['tok']['o'][$j['order']['id']] = $j['token']; $ctx['o1'] = $j['order']['id'];
  return '#' . $j['order']['id'] . ' · ' . $j['order']['T']['tot'] . ' F';
});
S('E19', 'Client : suppléments facturés au prix du serveur', function () use (&$ctx, $G1) {
  $j = okApi(place(order([$G1()])));
  $it = $j['order']['items'][0]; $ctx['tok']['o'][$j['order']['id']] = $j['token'];
  ok($it['unit'] === 13300 && $it['ol'] === 'XL · Frites · Piment épicé · + Œuf · + Avocat', 'ligne : ' . json_encode($it, JSON_UNESCAPED_UNICODE));
  return '13 300 F : ' . $it['ol'];
});
S('E20', 'Client : prix de supplément falsifié refusé', fn() => refusedApi(place(order([['unit' => 9000] + $G1()])), 'Revérifiez votre panier', 409));
S('E21', 'Client : ancien panier (sans identifiants) invité à actualiser', fn() => refusedApi(place(order([['id' => 'g1', 'qty' => 1, 'unit' => 9000, 'ol' => 'Normale · Attiéké']])), 'Actualisez la page', 409));
S('E22', 'Client : stock épuisé refusé', function () use ($G1) {   // g1 : stock 3, 1 déjà vendu en E19
  refusedApi(place(order([$G1(3)])), 'stock insuffisant', 409);
  okApi(place(order([$G1(2)])));
  return refusedApi(place(order([$G1(1)])), 'stock insuffisant', 409);
});
S('E23', 'Client : code promo BIENVENUE (−10 %)', function () {
  $T = okApi(place(order([line('n1', 3000, [], [], null, 2)], ['promo' => 'BIENVENUE'])))['order']['T'];
  ok($T['disc'] === 600, 'remise ' . $T['disc']);
});
S('E24', 'Client : livraison avec LIVRAISON0 offerte', function () {
  $T = okApi(place(order([line('n1', 3000, [], [], null, 2)], ['mode' => 'livraison', 'addr' => 'Plateau', 'promo' => 'LIVRAISON0'])))['order']['T'];
  ok($T['ship'] === 0 && $T['disc'] === 0, json_encode($T)); return json_encode($T);
});
S('E25', 'Client : livraison sans code, frais normaux', function () {
  $T = okApi(place(order([line('n1', 3000, [], [], null, 2)], ['mode' => 'livraison', 'addr' => 'Plateau'])))['order']['T'];
  ok($T['ship'] === 1000, json_encode($T)); return json_encode($T);
});
S('E26', 'Client : un autre téléphone ne voit pas mes commandes', function () use ($T, &$ctx) {
  ok(count(cdoc()['orders']) >= 2, 'mes commandes absentes');
  $o = okApi(api('autre', 'doc', ['r' => $T]))['doc']['orders']; ok(count($o) === 0, count($o) . ' commande(s) visibles');
});
S('E27', 'Client : commandes en pause refusées', function () use ($T) {
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'cfg', 'set' => ['accepte' => false]]]]));
  $m = refusedApi(place(order([line('n1', 3000)])), 'ne prend pas de commandes', 409);
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'cfg', 'set' => ['accepte' => true]]]]));
  return $m;
});
S('E28', 'Client : mode de commande désactivé refusé', function () use ($T) {
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'cfg', 'set' => ['modes' => ['livraison' => true, 'emporter' => true, 'place' => false]]]]]));
  $m = refusedApi(place(order([line('n1', 3000)], ['mode' => 'place'])), 'indisponible');
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'cfg', 'set' => ['modes' => ['livraison' => true, 'emporter' => true, 'place' => true]]]]]));
  return $m;
});

/* ======================= COMMANDES CÔTÉ GÉRANT ======================= */
S('E29', 'Gérant : fait avancer une commande, le client la voit', function () use ($T, &$ctx) {
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'order', 'id' => $ctx['o1'], 'set' => ['st' => 2]]]]));
  $o = array_values(array_filter(cdoc()['orders'], fn($x) => $x['id'] === $ctx['o1']))[0] ?? null; ok($o && $o['st'] === 2, 'statut client : ' . json_encode($o['st'] ?? null));
});
S('E30', 'Gérant : annule une commande', function () use ($T, &$ctx) {
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'order', 'id' => $ctx['o1'], 'set' => ['st' => -1]]]]));
  $o = array_values(array_filter(cdoc()['orders'], fn($x) => $x['id'] === $ctx['o1']))[0] ?? null; ok($o && $o['st'] === -1, 'non annulée');
});

/* ======================= RÉSERVATIONS ======================= */
$tz = new DateTimeZone('Africa/Abidjan');
$tomorrow = (new DateTimeImmutable('tomorrow', $tz))->format('Y-m-d');
$today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
$yesterday = (new DateTimeImmutable('yesterday', $tz))->format('Y-m-d');
$resa = fn(string $id, string $date, string $h) => ['k' => 'resa', 'id' => $id, 'add' => ['date' => $date, 'h' => $h, 'n' => 2, 'z' => 'Terrasse', 'nom' => 'Awa Test', 'tel' => '0700000001']];
S('E31', 'Client : réservation à venir acceptée', function () use ($T, $resa, $tomorrow, &$ctx) {
  $j = okApi(api('client', 'sync', ['r' => $T, 'ops' => [$resa('RV1', $tomorrow, '20:00')], 'tok' => $ctx['tok']]));
  $ctx['tok']['r'] = $j['tokens']['r'] ?? []; ok(isset($ctx['tok']['r']['RV1']), 'jeton absent'); return "$tomorrow 20:00";
});
S('E32', 'Client : réservation hier refusée', fn() => refusedApi(api('client', 'sync', ['r' => $T, 'ops' => [$resa('RV2', $yesterday, '20:00')]]), 'date est déjà passée'));
S('E33', 'Client : heure déjà passée aujourd’hui refusée', fn() => refusedApi(api('client', 'sync', ['r' => $T, 'ops' => [$resa('RV3', $today, '00:00')]]), 'créneau est déjà passé'));
S('E34', 'Client : date invalide refusée', fn() => refusedApi(api('client', 'sync', ['r' => $T, 'ops' => [$resa('RV4', '2027-02-30', '20:00')]]), 'Date de réservation invalide'));
S('E35', 'Gérant : traite une réservation déjà passée (statut)', function () use ($T) {
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'resa', 'id' => 'RVOLD', 'set' => ['st' => 'confirmée']]]]));
});
S('E36', 'Gérant : la réservation passée reste consultable', function () use ($T) {
  $r = okApi(api('admin', 'doc', ['r' => $T]))['doc']['resas'];
  $x = array_values(array_filter($r, fn($x) => $x['id'] === 'RVOLD'))[0] ?? null; ok($x && $x['st'] === 'confirmée', 'absente ou statut ' . json_encode($x['st'] ?? null));
});
S('E37', 'Gérant : déplacer une réservation dans le passé refusé', fn() => refusedApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'resa', 'id' => 'RV1', 'set' => ['date' => $yesterday]]]]), 'déjà passée'));
S('E38', 'Client : annule sa réservation ; un autre téléphone ne peut pas', function () use ($T, &$ctx) {
  refusedApi(api('autre', 'sync', ['r' => $T, 'ops' => [['k' => 'resa', 'id' => 'RV1', 'set' => ['st' => 'annulée'], 'tok' => 'faux']]]), '', 403);
  okApi(api('client', 'sync', ['r' => $T, 'ops' => [['k' => 'resa', 'id' => 'RV1', 'set' => ['st' => 'annulée'], 'tok' => $ctx['tok']['r']['RV1'] ?? '']], 'tok' => $ctx['tok']]));
});

/* ======================= AVIS ======================= */
S('E39', 'Client : avis publié ; avis trop court refusé', function () use ($T) {
  refusedApi(api('client', 'sync', ['r' => $T, 'ops' => [['k' => 'review', 'id' => 'AV0', 'add' => ['n' => 'Awa', 's' => 5, 't' => 'ok']]]]), 'trop court');
  okApi(api('client', 'sync', ['r' => $T, 'ops' => [['k' => 'review', 'id' => 'AV1', 'add' => ['n' => 'Awa', 's' => 5, 't' => 'Très bon poulet braisé']]]]));
});
S('E40', 'Gérant : répond à un avis, réponse visible du client', function () use ($T) {
  okApi(api('admin', 'sync', ['r' => $T, 'ops' => [['k' => 'review', 'id' => 'AV1', 'set' => ['rep' => 'Merci Awa !']]]]));
  $v = array_values(array_filter(cdoc()['reviews'], fn($x) => $x['id'] === 'AV1'))[0] ?? null; ok(($v['rep'] ?? '') === 'Merci Awa !', 'réponse absente');
});

/* ======================= SÉCURITÉ ======================= */
S('E41', 'Installation verrouillée', fn() => refusedApi(api('anon', 'install', ['key' => 'x', 'password' => 'xxxxxxxx']), 'Déjà installé', 409));
S('E42', 'Requête sans en-tête de l’app refusée', fn() => refusedApi(api('anon', 'doc', ['r' => $T], false), 'Requête refusée', 405));
S('E43', 'Webhook Jèko non signé ou mal signé refusé', function () use ($BASE) {
  ok(http("$BASE/api/jeko-webhook.php", 'POST', '{}', ['Content-Type: application/json'])['code'] === 401, 'non signé accepté');
  ok(http("$BASE/api/jeko-webhook.php", 'POST', '{}', ['Content-Type: application/json', 'Jeko-Signature: ' . str_repeat('0', 64)])['code'] === 401, 'mal signé accepté');
});

/* ======================= ABONNEMENTS (Jèko simulé) ======================= */
S('E44', 'Abonnement : paiement impossible sans être connecté', fn() => refusedApi(api('anon', 'sub_start', ['r' => $T, 'method' => 'wave']), 'Reconnectez-vous', 401));
S('E45', 'Abonnement : paiement réussi, échéance +1 mois, une seule fois', function () use ($T, $SECRET) {
  $j = okApi(api('admin', 'sub_start', ['r' => $T, 'method' => 'wave']));
  ok($j['amount'] === 100, 'montant ' . $j['amount']);
  ok(http($j['redirectUrl'] . '?do=ok&json=1')['code'] === 200, 'faux Jèko injoignable');
  $s = okApi(api('admin', 'pay_status', ['ref' => $j['reference'], 'token' => $j['token']]));
  ok($s['status'] === 'success' && $s['echeance'] === '2027-01-20', 'statut ' . json_encode($s));
  // rejeux : nouvelle vérification + webhook signé identique → aucun second renouvellement
  okApi(api('admin', 'pay_status', ['ref' => $j['reference'], 'token' => $j['token']]));
  if ($SECRET !== '') {
    $id = basename(parse_url($j['redirectUrl'], PHP_URL_PATH));
    $body = json_encode(['id' => 'txn_x', 'status' => 'success', 'transactionType' => 'payment', 'paymentMethod' => 'wave', 'transactionDetails' => ['id' => $id, 'reference' => $j['reference']]]);
    global $BASE;
    ok(http("$BASE/api/jeko-webhook.php", 'POST', $body, ['Content-Type: application/json', 'Jeko-Event: TRANSACTION_COMPLETED', 'Jeko-Signature: ' . hash_hmac('sha256', $body, $SECRET)])['code'] === 200, 'webhook signé refusé');
  }
  $c = okApi(api('admin', 'doc', ['r' => $T]))['doc']['cfg'];
  ok($c['echeance'] === '2027-01-20' && count($c['abos'] ?? []) === 1, 'échéance ' . $c['echeance'] . ', historique ' . count($c['abos'] ?? []));
  return '20 déc. 2026 → 20 janv. 2027, 1 seul renouvellement malgré 2 vérifications et 1 webhook rejoué';
});
S('E46', 'Abonnement : paiement échoué sans effet ; Studio honnête sur l’encaissement', function () use ($T) {
  $j = okApi(api('admin', 'sub_start', ['r' => $T, 'method' => 'om']));
  http($j['redirectUrl'] . '?do=ko&json=1');
  $s = okApi(api('admin', 'pay_status', ['ref' => $j['reference'], 'token' => $j['token']])); ok($s['status'] === 'error', 'statut ' . $s['status']);
  ok(okApi(api('admin', 'doc', ['r' => $T]))['doc']['cfg']['echeance'] === '2027-01-20', 'échéance modifiée par un échec');
  $st = okApi(api('studio', 'studio'));
  $subs = array_column($st['subs'], 'status'); ok($subs === ['error', 'success'], 'liste studio ' . json_encode($subs));
  ok($st['studio']['jeko']['encaisse'] === 1 && $st['studio']['jeko']['simule'] === true, 'statut ' . json_encode($st['studio']['jeko']));
  return 'liste : échoué + réussi ; Studio : 1 paiement confirmé, mais « Jèko simulé » donc encaissement réel NON validé';
});

/* ---------- Rapport ---------- */
$ok = count(array_filter($res, fn($r) => $r[0] === 'OK'));
foreach ($res as [$s, $id, $l, $d]) echo str_pad($s, 6), "$id  $l", $d !== '' ? "\n        → $d" : '', "\n";
echo "\n$ok réussis, " . (count($res) - $ok) . ' échoués sur ' . count($res) . " scénarios\n";
array_map('unlink', glob("$JAR/*") ?: []); @rmdir($JAR);
exit($ok === count($res) ? 0 : 1);
