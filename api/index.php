<?php
/* API RORO DEV Resto : une seule base MySQL pour tous les restaurants (multi-tenant).
   Toutes les requêtes : POST api/?a=<action>, corps JSON, en-tête X-Roro: 1.
   Rôles : client (anonyme), gérant (code du restaurant), studio (mot de passe RORO DEV). */
declare(strict_types=1);
require __DIR__ . '/lib.php';

$a = $_GET['a'] ?? '';
$in = body();

try {
  switch ($a) {

  /* ---------- Lecture ---------- */
  case 'doc': {                        // document d'un restaurant, filtré selon le rôle
    $r = resto($in['r'] ?? '');
    if (!$r) out(['ok' => true, 'exists' => false, 'me' => me(), 'studio' => studioInfo()]);
    autoAdvance($r);
    $r = resto($r['slug']);
    out(['ok' => true, 'exists' => true, 'me' => me(), 'studio' => studioInfo(),
         'rev' => (int)$r['rev'], 'doc' => docFor($r, roleFor($r['slug']), $in['tok'] ?? [])]);
  }
  case 'rev': {                        // signal léger pour le temps réel (appelé toutes les 4 s)
    if (!empty($in['all'])) { needStudio(); out(['ok' => true, 'rev' => studioSig()]); }
    $r = resto($in['r'] ?? '');
    if (!$r) out(['ok' => true, 'rev' => 0]);
    autoAdvance($r);
    $rv = (int)db()->query('SELECT rev FROM restaurants WHERE id=' . (int)$r['id'])->fetchColumn();
    out(['ok' => true, 'rev' => $rv]);
  }
  case 'studio': {                     // tous les restaurants, pour le studio
    if (role() !== 'studio') out(['ok' => true, 'me' => me(), 'studio' => studioInfo(), 'restos' => null]);
    $all = [];
    foreach (db()->query('SELECT * FROM restaurants ORDER BY id')->fetchAll() as $r) autoAdvance($r);
    foreach (db()->query('SELECT * FROM restaurants ORDER BY id') as $r) $all[$r['slug']] = docFor($r, 'studio', [], 60);
    out(['ok' => true, 'me' => me(), 'studio' => studioInfo(), 'restos' => $all, 'rev' => studioSig()]);
  }

  /* ---------- Connexion ---------- */
  case 'login': {
    $kind = $in['kind'] ?? '';
    if ($kind === 'studio') {
      throttle('login-studio', 8, 900, 'Trop d’essais. Réessayez dans 15 minutes.');
      $hash = setting('studio_pass');
      if (!$hash || !password_verify((string)($in['password'] ?? ''), $hash)) { hit('login-studio'); fail('Mot de passe incorrect', 401); }
      session_regenerate_id(true);
      $_SESSION['studio'] = true;
      out(['ok' => true, 'me' => me()]);
    }
    if ($kind === 'admin') {
      $r = resto($in['r'] ?? '');
      if (!$r) fail('Restaurant introuvable', 404);
      $scope = 'login-' . $r['slug'];
      throttle($scope, 8, 900, 'Trop d’essais. Réessayez dans 15 minutes.');
      $cfg = jd($r['cfg']);
      $pin = (string)($cfg['pin'] ?? '');
      if ($pin === '' || !hash_equals($pin, (string)($in['pin'] ?? ''))) { hit($scope); fail('Code incorrect', 401); }
      if (($cfg['actif'] ?? true) === false) fail('Compte suspendu', 403);
      session_regenerate_id(true);
      $_SESSION['restos'] = array_values(array_unique(array_merge($_SESSION['restos'] ?? [], [$r['slug']])));
      out(['ok' => true, 'me' => me()]);
    }
    fail('Connexion inconnue');
  }
  case 'logout': {
    $kind = $in['kind'] ?? '';
    if ($kind === 'studio') unset($_SESSION['studio']);
    elseif ($kind === 'admin') $_SESSION['restos'] = array_values(array_diff($_SESSION['restos'] ?? [], [$in['r'] ?? '']));
    out(['ok' => true, 'me' => me()]);
  }

  /* ---------- Commande d'un client : vérifiée et recalculée par le serveur ---------- */
  case 'order': {
    throttle('order', 30, 3600, 'Trop de commandes depuis ce téléphone. Réessayez plus tard.');
    out(placeOrder($in));
  }

  /* ---------- Modifications (gérant, studio, et quelques actions client) ---------- */
  case 'sync': {
    $r = resto($in['r'] ?? '');
    if (!$r) fail('Restaurant introuvable', 404);
    $res = applyOps($r, roleFor($r['slug']), is_array($in['ops'] ?? null) ? $in['ops'] : []);
    $r = resto($r['slug']);
    out(['ok' => true, 'rev' => (int)$r['rev'], 'tokens' => $res, 'doc' => docFor($r, roleFor($r['slug']), $in['tok'] ?? [])]);
  }
  case 'upload': {
    if (role() === 'client' && empty($_SESSION['restos'])) fail('Connectez-vous pour envoyer des photos', 401);
    throttle('upload', 300, 3600, 'Trop de photos envoyées. Réessayez plus tard.');
    hit('upload');
    out(['ok' => true, 'url' => saveImage((string)($in['data'] ?? ''))]);
  }

  /* ---------- Studio RORO DEV ---------- */
  case 'studio_save': {
    needStudio();
    if (isset($in['agence'])) setSetting('agence', mb_substr(trim((string)$in['agence']), 0, 60) ?: 'RORO DEV');
    if (isset($in['support'])) setSetting('support', mb_substr(trim((string)$in['support']), 0, 30));
    if (!empty($in['password'])) {
      if (mb_strlen((string)$in['password']) < 8) fail('Le mot de passe doit faire au moins 8 caractères');
      setSetting('studio_pass', password_hash((string)$in['password'], PASSWORD_DEFAULT));
    }
    bumpStudio();
    out(['ok' => true, 'studio' => studioInfo()]);
  }
  case 'resto_create': {
    needStudio();
    $slug = cleanSlug((string)($in['slug'] ?? ''));
    if (!$slug) fail('Adresse du restaurant invalide');
    if (resto($slug)) fail('Cette adresse est déjà utilisée', 409);
    createResto($slug, is_array($in['doc'] ?? null) ? $in['doc'] : []);
    bumpStudio();
    out(['ok' => true, 'slug' => $slug]);
  }
  case 'resto_reset': {               // remet un restaurant à zéro avec le document fourni (démo)
    needStudio();
    $slug = cleanSlug((string)($in['slug'] ?? ''));
    if ($r = resto($slug)) db()->prepare('DELETE FROM restaurants WHERE id=?')->execute([$r['id']]);
    createResto($slug, is_array($in['doc'] ?? null) ? $in['doc'] : []);
    bumpStudio();
    out(['ok' => true]);
  }
  case 'resto_delete': {
    needStudio();
    $r = resto($in['r'] ?? '');
    if ($r) db()->prepare('DELETE FROM restaurants WHERE id=?')->execute([$r['id']]);
    bumpStudio();
    out(['ok' => true]);
  }

  /* ---------- Installation (une seule fois) ---------- */
  case 'install': {
    install();
    if (setting('studio_pass')) fail('Déjà installé. Connectez-vous au studio.', 409);
    throttle('install', 10, 900, 'Trop d’essais. Réessayez dans 15 minutes.');
    $key = (string)(config()['install_key'] ?? '');
    if (strlen($key) < 6) fail('Ajoutez une clé d’installation (install_key, 6 caractères minimum) dans roro-config.php.');
    if (!hash_equals($key, (string)($in['key'] ?? ''))) { hit('install'); fail('Clé d’installation incorrecte', 401); }
    $pw = (string)($in['password'] ?? '');
    if (mb_strlen($pw) < 8) fail('Le mot de passe doit faire au moins 8 caractères');
    setSetting('studio_pass', password_hash($pw, PASSWORD_DEFAULT));
    setSetting('agence', mb_substr(trim((string)($in['agence'] ?? '')), 0, 60) ?: 'RORO DEV');
    if (is_array($in['demo'] ?? null) && !resto(DEMO_SLUG)) createResto(DEMO_SLUG, $in['demo']);
    out(['ok' => true]);
  }
  case 'status': {
    install();
    out(['ok' => true, 'installed' => (bool)setting('studio_pass')]);
  }

  default: fail('Action inconnue', 404);
  }
} catch (ApiError $e) {
  out(['ok' => false, 'error' => $e->getMessage()], $e->getCode() ?: 400);
} catch (Throwable $e) {
  error_log('[roro] ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
  out(['ok' => false, 'error' => 'Erreur du serveur. Réessayez dans un instant.'], 500);
}
