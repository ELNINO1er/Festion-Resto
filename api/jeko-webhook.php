<?php
/* Webhook Jèko : à déclarer dans le Dashboard Jèko > Paramètres > API & Webhooks
   (URL : https://votre-domaine/api/jeko-webhook.php). Jèko signe le corps brut en HMAC-SHA256
   avec le « secret webhook ». On ne fait jamais confiance au contenu : on redemande le statut à Jèko. */
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Content-Type: application/json');
try {
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('{}'); }
  $raw = (string)file_get_contents('php://input', false, null, 0, 200000);
  $secret = (string)(config()['jeko_webhook_secret'] ?? '');
  $sig = (string)($_SERVER['HTTP_JEKO_SIGNATURE'] ?? '');
  if ($secret === '' || $sig === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), strtolower($sig))) { http_response_code(401); exit('{"ok":false}'); }
  $ev = (string)($_SERVER['HTTP_JEKO_EVENT'] ?? '');
  $j = json_decode($raw, true);
  if ($ev !== 'TRANSACTION_COMPLETED' || !is_array($j) || ($j['transactionType'] ?? 'payment') !== 'payment') { http_response_code(200); exit('{"ok":true,"ignored":true}'); }
  $det = is_array($j['transactionDetails'] ?? null) ? $j['transactionDetails'] : [];
  ensurePayments();
  $q = db()->prepare('SELECT * FROM payments WHERE reference=? OR (jeko_id IS NOT NULL AND jeko_id=?) LIMIT 1');
  $q->execute([str($det['reference'] ?? '', 100), str($det['id'] ?? '', 64)]);
  $p = $q->fetch();
  if ($p) payCheck($p, true);
  http_response_code(200);
  echo '{"ok":true}';
} catch (Throwable $e) {
  error_log('[roro] webhook Jèko : ' . $e->getMessage());
  http_response_code(500);   // Jèko réessaie
  echo '{"ok":false}';
}
