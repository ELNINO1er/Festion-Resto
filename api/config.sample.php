<?php
/* Copiez ce fichier en « roro-config.php » DANS LE DOSSIER PARENT de public_html
   (il ne doit jamais être envoyé sur GitHub), puis remplissez vos accès MySQL
   créés dans hPanel > Bases de données > Gestion. */
return [
  'db_host' => 'localhost',
  'db_name' => 'u000000000_roro',
  'db_user' => 'u000000000_roro',
  'db_pass' => 'VOTRE_MOT_DE_PASSE',
  // Paiement en ligne Jèko (Dashboard Jèko > Paramètres > API & Webhooks). Laisser vide pour désactiver.
  'jeko_api_key' => '',
  'jeko_api_key_id' => '',
  'jeko_webhook_secret' => '',   // affiché une seule fois à la création du webhook
  // Clé demandée une seule fois par install.html (inventez-la, 6 caractères minimum)
  'install_key' => 'CHANGEZ-MOI',
];
