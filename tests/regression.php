<?php
/* Tests de régression (recette du 5 décembre 2026) : suppléments, réservations, livraison.
   À lancer en ligne de commande uniquement :  php tests/regression.php
   N'utilise ni la base ni Jèko : il appelle directement les fonctions de calcul du serveur. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../api/lib.php';

$pass = 0; $failN = 0; $rows = [];
function check(string $id, string $label, callable $fn): void {
  global $pass, $failN, $rows;
  try { $fn(); $pass++; $rows[] = "OK    $id  $label"; }
  catch (Throwable $e) { $failN++; $rows[] = "ÉCHEC $id  $label\n        → " . $e->getMessage(); }
}
function same($a, $b, string $what = ''): void {
  if ($a !== $b) throw new Exception(($what ? "$what : " : '') . 'attendu ' . var_export($b, true) . ', obtenu ' . var_export($a, true));
}
/* L'appel doit être refusé, avec un message contenant $part */
function refused(callable $fn, string $part, int $code = 0): void {
  try { $fn(); } catch (ApiError $e) {
    if (!str_contains($e->getMessage(), $part)) throw new Exception('refusé, mais message inattendu : ' . $e->getMessage());
    if ($code && $e->getCode() !== $code) throw new Exception("code {$e->getCode()} au lieu de $code");
    return;
  }
  throw new Exception('accepté alors qu’il devait être refusé');
}

/* ---------- Restaurant de test (aucune base : tout est en mémoire) ---------- */
function fixtureResto(array $cfg = [], ?array $promos = null): array {
  $cfg += ['actif' => true, 'accepte' => true, 'modes' => ['livraison' => true, 'emporter' => true, 'place' => true],
           'pays' => ['cash' => true], 'fraisLiv' => 1000, 'livOfferte' => 25000, 'fraisServ' => 500, 'modules' => ['promos' => true]];
  $menu = ['prods' => [
    ['id' => 'g1', 'n' => 'Poulet braisé', 'c' => 'grill', 'px' => 5000, 'stock' => 10],
    ['id' => 'b1', 'n' => 'Burger', 'c' => 'burger', 'px' => 4000, 'stock' => null],
    ['id' => 'd1', 'n' => 'Bissap', 'c' => 'boisson', 'px' => 1000],
    ['id' => 'm1', 'n' => 'Plat maison', 'c' => 'maison-perso', 'px' => 3000],
    ['id' => 'x1', 'n' => 'Plat retiré', 'c' => 'grill', 'px' => 5000, 'dispo' => false],
    ['id' => 'big', 'n' => 'Plateau', 'c' => 'maison-perso', 'px' => 26000],
  ], 'promos' => $promos ?? [
    ['c' => 'LIVRAISON0', 'type' => 'livraison', 'val' => 0, 'min' => 0, 'actif' => true],
    ['c' => 'BIENVENUE', 'type' => 'pct', 'val' => 10, 'min' => 0, 'actif' => true],
    ['c' => 'GRILL20', 'type' => 'pct', 'val' => 20, 'min' => 15000, 'actif' => true],
  ]];
  return ['cfg' => json_encode($cfg), 'menu' => json_encode($menu)];
}
function order(array $items, array $extra = []): array {
  return $extra + ['items' => $items, 'mode' => 'emporter', 'pay' => 'Espèces', 'client' => 'Test', 'tel' => '0700000000'];
}
$XL = ['id' => 'g1', 'qty' => 1, 'unit' => 9300, 'opt' => ['taille' => 'xl', 'acc' => 'frites'], 'ext' => ['oeuf', 'avocat'], 'pim' => 2];

/* ================= Suppléments : prix recalculé par le serveur ================= */
check('SUP-01', 'Plat sans option : prix du plat', function () {
  $b = buildOrder(fixtureResto(), order([['id' => 'm1', 'qty' => 2, 'unit' => 3000, 'opt' => [], 'ext' => []]]));
  same($b['order']['items'][0]['unit'], 3000); same($b['order']['T']['sub'], 6000);
});
check('SUP-02', 'Taille + accompagnement + suppléments + piment : prix et libellé du serveur', function () use ($XL) {
  $b = buildOrder(fixtureResto(), order([$XL]));
  $it = $b['order']['items'][0];
  same($it['unit'], 9300, 'prix');   // 5000 + XL 2500 + Frites 500 + Œuf 500 + Avocat 800
  same($it['ol'], 'XL · Frites · Piment épicé · + Œuf · + Avocat', 'libellé');
});
check('SUP-03', 'Prix envoyé trop bas (supplément « gratuit ») : refusé', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([['unit' => 5000] + $XL])), 'a changé', 409);
});
check('SUP-04', 'Prix envoyé trop haut : refusé (l’ancienne marge de 100 000 F n’existe plus)', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([['unit' => 99999] + $XL])), 'a changé', 409);
});
check('SUP-05', 'Libellé envoyé par le navigateur ignoré', function () use ($XL) {
  $b = buildOrder(fixtureResto(), order([['ol' => 'Offert par le chef'] + $XL]));
  same($b['order']['items'][0]['ol'], 'XL · Frites · Piment épicé · + Œuf · + Avocat');
});
check('SUP-06', 'Supplément inconnu : refusé', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([['ext' => ['caviar'], 'unit' => 7500] + $XL])), 'n’est plus proposé', 409);
});
check('SUP-07', 'Supplément en double : refusé', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([['ext' => ['oeuf', 'oeuf'], 'unit' => 9000] + $XL])), 'en double', 409);
});
check('SUP-08', 'Choix obligatoire manquant (taille) : refusé', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([['opt' => ['acc' => 'frites'], 'unit' => 6800] + $XL])), 'manquant', 409);
});
check('SUP-09', 'Choix d’un autre groupe (acc = xl) : refusé', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([['opt' => ['taille' => 'xl', 'acc' => 'xl']] + $XL])), 'manquant', 409);
});
check('SUP-10', 'Groupe d’options inconnu : refusé', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([['opt' => ['taille' => 'xl', 'acc' => 'frites', 'sauce' => 'truffe']] + $XL])), 'Option inconnue', 409);
});
check('SUP-11', 'Supplément sur un plat qui n’en propose pas : refusé', function () {
  refused(fn() => buildOrder(fixtureResto(), order([['id' => 'd1', 'qty' => 1, 'unit' => 1500, 'opt' => ['taille' => '33cl', 'glace' => 'avec'], 'ext' => ['oeuf']]])), 'ne propose pas', 409);
});
check('SUP-12', 'Catégorie créée par le gérant (sans options) : commande normale', function () {
  $b = buildOrder(fixtureResto(), order([['id' => 'm1', 'qty' => 1, 'unit' => 3000, 'opt' => [], 'ext' => []]]));
  same($b['order']['items'][0]['ol'], '');
});
check('SUP-13', 'Ancien panier (sans identifiants d’options) : invité à actualiser', function () {
  refused(fn() => buildOrder(fixtureResto(), order([['id' => 'g1', 'qty' => 1, 'unit' => 5000, 'ol' => 'Normale · Attiéké']])), 'Actualisez la page', 409);
});
check('SUP-14', 'Piment hors limites : refusé', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([['pim' => 7] + $XL])), 'piment', 409);
});
check('SUP-15', 'Boisson : format et service, prix exact', function () {
  $b = buildOrder(fixtureResto(), order([['id' => 'd1', 'qty' => 3, 'unit' => 2500, 'opt' => ['taille' => '1l', 'glace' => 'sans'], 'ext' => []]]));
  same($b['order']['items'][0]['unit'], 2500); same($b['order']['items'][0]['ol'], '1 L · Sans glaçons'); same($b['order']['T']['sub'], 7500);
});
check('SUP-16', 'Règles conservées : quantité ramenée entre 1 et 50', function () {
  $b = buildOrder(fixtureResto(), order([['id' => 'b1', 'qty' => 0, 'unit' => 4000, 'opt' => ['style' => 'classique'], 'ext' => []]]));
  same($b['order']['items'][0]['qty'], 1);
  $b = buildOrder(fixtureResto(), order([['id' => 'b1', 'qty' => 500, 'unit' => 4000, 'opt' => ['style' => 'classique'], 'ext' => []]]));
  same($b['order']['items'][0]['qty'], 50);
});
check('SUP-17', 'Règles conservées : stock insuffisant (lignes cumulées)', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([['qty' => 6] + $XL, ['id' => 'g1', 'qty' => 5, 'unit' => 5000, 'opt' => ['taille' => 'normale', 'acc' => 'attieke'], 'ext' => [], 'pim' => null]])), 'stock insuffisant', 409);
});
check('SUP-18', 'Règles conservées : plat indisponible', function () {
  refused(fn() => buildOrder(fixtureResto(), order([['id' => 'x1', 'qty' => 1, 'unit' => 5000, 'opt' => ['taille' => 'normale', 'acc' => 'attieke'], 'ext' => []]])), 'indisponible', 409);
});
check('SUP-19', 'Promo % appliquée sur le sous-total recalculé', function () use ($XL) {
  $b = buildOrder(fixtureResto(), order([['qty' => 2] + $XL], ['promo' => 'GRILL20']));   // 18 600 ≥ 15 000
  same($b['order']['T']['sub'], 18600); same($b['order']['T']['disc'], 3720); same($b['order']['T']['tot'], 18600 - 3720 + 500);
});
check('SUP-20', 'Total envoyé différent du total serveur : refusé', function () use ($XL) {
  refused(fn() => buildOrder(fixtureResto(), order([$XL], ['T' => ['tot' => 100]])), 'Le total a changé', 409);
});

/* ================= Livraison et code LIVRAISON0 ================= */
$small = [['id' => 'm1', 'qty' => 2, 'unit' => 3000, 'opt' => [], 'ext' => []]];   // 6 000 F
$large = [['id' => 'big', 'qty' => 1, 'unit' => 26000, 'opt' => [], 'ext' => []]];  // 26 000 F
check('LIV-01', 'Livraison sans code, sous le seuil : frais normaux', function () use ($small) {
  $T = buildOrder(fixtureResto(), order($small, ['mode' => 'livraison']))['order']['T'];
  same($T['ship'], 1000); same($T['tot'], 6000 + 1000 + 500);
});
check('LIV-02', 'Livraison avec LIVRAISON0 : frais offerts, sans remise', function () use ($small) {
  $T = buildOrder(fixtureResto(), order($small, ['mode' => 'livraison', 'promo' => 'LIVRAISON0']))['order']['T'];
  same($T['ship'], 0); same($T['disc'], 0); same($T['tot'], 6500);
});
check('LIV-03', 'Sans code, au-dessus du seuil normal (25 000 F) : livraison offerte', function () use ($large) {
  same(buildOrder(fixtureResto(), order($large, ['mode' => 'livraison']))['order']['T']['ship'], 0);
});
check('LIV-04', 'Seuil normal inchangé : juste en dessous on paie, au seuil c’est offert', function () {
  $c = [['id' => 'm1', 'qty' => 1, 'unit' => 3000, 'opt' => [], 'ext' => []]];
  same(buildOrder(fixtureResto(['livOfferte' => 3001]), order($c, ['mode' => 'livraison']))['order']['T']['ship'], 1000);
  same(buildOrder(fixtureResto(['livOfferte' => 3000]), order($c, ['mode' => 'livraison']))['order']['T']['ship'], 0);
});
check('LIV-05', 'LIVRAISON0 désactivé par le gérant : frais normaux', function () use ($small) {
  $r = fixtureResto([], [['c' => 'LIVRAISON0', 'type' => 'livraison', 'val' => 0, 'min' => 0, 'actif' => false]]);
  same(buildOrder($r, order($small, ['mode' => 'livraison', 'promo' => 'LIVRAISON0']))['order']['T']['ship'], 1000);
});
check('LIV-06', 'À emporter, avec ou sans code : jamais de frais de livraison', function () use ($small) {
  same(buildOrder(fixtureResto(), order($small))['order']['T']['ship'], 0);
  same(buildOrder(fixtureResto(), order($small, ['promo' => 'LIVRAISON0']))['order']['T']['ship'], 0);
});
check('LIV-07', 'Code inconnu : ignoré, frais normaux', function () use ($small) {
  same(buildOrder(fixtureResto(), order($small, ['mode' => 'livraison', 'promo' => 'GRATUIT']))['order']['T']['ship'], 1000);
});
check('LIV-08', 'Libellé de l’app : « Livraison offerte avec le code LIVRAISON0 »', function () {
  $s = file_get_contents(__DIR__ . '/../index.html');
  if (!str_contains($s, "function promoTitle(p){return p.type==='livraison'?'Livraison offerte avec le code '+p.c:p.n}")) throw new Exception('promoTitle absent ou modifié');
  same(substr_count($s, 'promoTitle('), 4, 'emplacements (définition + accueil + menu + offres)');
  if (!str_contains($s, 'Livraison offerte avec le code ${esc(T.pr.c)}')) throw new Exception('panier : mention du code absente');
});

/* ================= Réservations : jamais dans le passé ================= */
$now = new DateTimeImmutable('2026-12-05 14:30:00', new DateTimeZone('Africa/Abidjan'));
$abj = ['tz' => 'Africa/Abidjan'];
check('RES-01', 'Jour à venir : accepté', fn() => checkResaWhen($abj, '2026-12-06', '12:00', $now));
check('RES-02', 'Aujourd’hui, heure à venir : accepté', fn() => checkResaWhen($abj, '2026-12-05', '20:00', $now));
check('RES-03', 'Aujourd’hui, heure passée : refusé', fn() => refused(fn() => checkResaWhen($abj, '2026-12-05', '13:00', $now), 'déjà passé'));
check('RES-04', 'Aujourd’hui, heure exacte (14:30) : refusé', fn() => refused(fn() => checkResaWhen($abj, '2026-12-05', '14:30', $now), 'déjà passé'));
check('RES-05', 'Hier : refusé', fn() => refused(fn() => checkResaWhen($abj, '2026-12-04', '20:00', $now), 'date est déjà passée'));
check('RES-06', 'Date impossible (30 février) : refusée', fn() => refused(fn() => checkResaWhen($abj, '2027-02-30', '20:00', $now), 'Date de réservation invalide'));
check('RES-07', 'Date mal formée : refusée', fn() => refused(fn() => checkResaWhen($abj, 'demain', '20:00', $now), 'Date de réservation invalide'));
check('RES-08', 'Heure impossible (25:00) : refusée', fn() => refused(fn() => checkResaWhen($abj, '2026-12-06', '25:00', $now), 'Heure de réservation invalide'));
check('RES-09', 'Heure vide : refusée', fn() => refused(fn() => checkResaWhen($abj, '2026-12-06', '', $now), 'Heure de réservation invalide'));
check('RES-10', 'Fuseau par défaut Africa/Abidjan (aucun réglage)', fn() => refused(fn() => checkResaWhen([], '2026-12-05', '14:00', $now), 'déjà passé'));
check('RES-11', 'Fuseau du restaurant respecté (Europe/Paris : 15:30 sur place)', function () use ($now) {
  refused(fn() => checkResaWhen(['tz' => 'Europe/Paris'], '2026-12-05', '15:00', $now), 'déjà passé');
  checkResaWhen(['tz' => 'Africa/Abidjan'], '2026-12-05', '15:00', $now);
});
check('RES-12', 'Fuseau invalide : repli sur Africa/Abidjan', fn() => checkResaWhen(['tz' => 'Lune/Base'], '2026-12-05', '15:00', $now));
check('RES-13', 'Juste après minuit : le lendemain reste réservable', function () {
  $late = new DateTimeImmutable('2026-12-05 23:59:00', new DateTimeZone('Africa/Abidjan'));
  checkResaWhen(['tz' => 'Africa/Abidjan'], '2026-12-06', '00:30', $late);
});

echo implode("\n", $rows), "\n\n", "$pass réussis, $failN échoués sur ", $pass + $failN, " tests\n";
exit($failN ? 1 : 0);
