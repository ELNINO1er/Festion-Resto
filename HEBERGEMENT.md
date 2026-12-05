# Mise en ligne sur Hostinger (avec la base de données)

Le code reste sur GitHub. Chaque envoi sur la branche `main` met le site à jour sur Hostinger (déploiement Git de hPanel). Les données sont dans une base MySQL chez Hostinger.

```
GitHub (code)  ──déploiement──▶  Hostinger : public_html/   (pages + api/ en PHP)
                                  Hostinger : base MySQL     (restaurants, commandes…)
                                  Hostinger : roro-config.php (accès à la base, hors GitHub)
```

## À faire une seule fois

### 1. Version de PHP
hPanel → **Sites web** → votre site → **Avancé** → **Configuration PHP** → choisir **PHP 8.2** (8.1 minimum).

### 2. Créer la base de données
hPanel → **Bases de données** → **Gestion des bases de données MySQL**.
- Nom de la base, par exemple `roro` (Hostinger ajoute un préfixe : `u123456789_roro`).
- Utilisateur, par exemple `roro`, et un **mot de passe solide**.
- Notez les trois valeurs complètes affichées : nom de la base, utilisateur, mot de passe.

### 3. Créer le fichier d'accès `roro-config.php`
hPanel → **Gestionnaire de fichiers**. Remontez **d'un dossier au-dessus de `public_html`** (le dossier qui porte le nom de votre domaine), puis créez un fichier `roro-config.php` :

```php
<?php
return [
  'db_host' => 'localhost',
  'db_name' => 'u123456789_roro',      // nom complet de la base
  'db_user' => 'u123456789_roro',      // utilisateur complet
  'db_pass' => 'le-mot-de-passe-de-la-base',
  'install_key' => 'une-cle-que-vous-inventez',
];
```

Placé au-dessus de `public_html`, ce fichier n'est jamais visible sur internet. Il n'est jamais envoyé sur GitHub non plus, car il est exclu par `.gitignore`.

### 4. Lancer l'installation
Ouvrez `https://votre-domaine/install.html` et remplissez :
- la **clé d'installation** (`install_key` du fichier ci-dessus) ;
- le **mot de passe du studio RORO DEV** (8 caractères minimum).

L'installation crée les tables et, si vous laissez la case cochée, la démo **Maison Braise** (code gérant 1234). La page se verrouille ensuite toute seule.

### 5. Sécurité
- hPanel → **Sécurité** → **SSL** : activez le certificat gratuit et **forcez le HTTPS**. Les connexions (mot de passe du studio, codes des gérants) doivent passer en HTTPS.
- Vous pouvez ensuite désactiver GitHub Pages (Settings → Pages du dépôt) : il ne sait pas exécuter PHP, donc cette ancienne version ne fonctionne plus.

### 6. Déploiement automatique
Si ce n'est pas déjà fait : hPanel → **Avancé** → **GIT** → dépôt `https://github.com/ELNINO1er/Festion-Resto.git`, branche `main`, dossier vide (= `public_html`).
Cliquez sur **Déploiement automatique** : Hostinger donne une adresse de webhook. Collez-la dans GitHub → dépôt → **Settings** → **Webhooks** → **Add webhook**.

## Abonnements payés en ligne avec Jèko (Wave, Orange Money, MTN, Moov)

Chaque restaurant paie son abonnement mensuel à RORO DEV depuis son espace. Le paiement arrive sur le magasin Jèko **Resto Roro** de RORO DEV.

1. **Clé API** : Dashboard Jèko → **Paramètres** → **API & Webhooks** → **Créer une clé API**. Notez la clé et son **ID**.
2. **Webhook** : même page → **Webhook business (global)** → URL `https://mhtechconsultingroro.net/api/jeko-webhook.php` → **Créer le webhook**. Le **secret webhook** ne s'affiche qu'une fois : notez-le aussitôt.
3. **roro-config.php** (hors de `public_html`, jamais sur GitHub) : ajoutez ces trois lignes avant `];` :
   ```php
     'jeko_api_key' => 'la-cle-api',
     'jeko_api_key_id' => 'l-id-de-la-cle',
     'jeko_webhook_secret' => 'le-secret-webhook',
   ```
4. **Studio RORO DEV** → **Réglages du studio** → **ID du magasin Jèko pour les abonnements** : collez l'ID de « Resto Roro » (Mes magasins → « Copier l'ID du magasin »), puis **Enregistrer**. La mention « Paiement des abonnements actif » s'affiche.

**Comment ça marche**
- Le montant est le **tarif mensuel** du restaurant, fixé dans le studio. Le gérant ne peut pas le changer.
- Le gérant clique sur **Payer mon abonnement**, soit dans **Réglages**, soit dans le bandeau du tableau de bord qui s'affiche 7 jours avant l'échéance ou après. Il choisit Wave, Orange Money, MTN ou Moov et paie sur la page sécurisée de Jèko.
- Une fois le paiement **confirmé par Jèko**, l'échéance avance d'un mois, en gardant le même jour. Le serveur redemande toujours le statut à Jèko. Un paiement n'est jamais compté deux fois.
- Le studio liste les paiements reçus et échoués dans **Réglages du studio** → **Abonnements payés en ligne**.

**Points de vigilance**
- **Pas d'environnement de test chez Jèko** : faites un premier essai réel avec un restaurant dont le tarif est petit (100 F minimum).
- **Accès API** : le compte Jèko doit avoir l'accès API activé. Sinon, le paiement ne démarre pas.
- **Frais** : 1,5 % par paiement réussi (tarif Jèko).
- **Paiements des clients des restaurants** : pas encore en ligne. Les clients paient en espèces ou directement au restaurant. Ils passeront plus tard par le compte Jèko de chaque restaurant.

## Ensuite, au quotidien

| Action | Où |
|---|---|
| Créer un restaurant, son code, ses couleurs | `https://votre-domaine/studio.html` |
| Espace du gérant | `https://votre-domaine/admin.html?r=nom-du-resto` |
| App des clients | `https://votre-domaine/index.html?r=nom-du-resto` |
| QR code d'une table | `…/index.html?r=nom-du-resto&table=12` |

- **Photos** : enregistrées dans `public_html/uploads/`, jamais sur GitHub. Un déploiement ne les efface pas.
- **Sauvegardes** :
  - hPanel → **Fichiers** → **Sauvegardes** (base et fichiers) ;
  - ou export de la base depuis **phpMyAdmin**.

## Ce que fait le serveur

- **Une seule base pour tous les restaurants** : chaque commande, réservation ou avis porte l'identifiant de son restaurant.
- **Isolation** : un gérant ne peut ni voir ni modifier un autre restaurant.
- **Branding réservé à RORO DEV** : un gérant ne change que ses horaires, frais, zones, paiements, modes de commande, son menu et ses commandes. Nom, logo, couleurs, formule et modules restent au studio.
- **Commandes contrôlées** : le serveur vérifie le stock, recalcule le total (prix, promo, frais) et attribue le numéro. Un client ne peut pas choisir son prix.
- **Confidentialité des clients** : un client ne voit que ses propres commandes et réservations, grâce à un jeton gardé sur son téléphone. Les numéros des autres clients ne sortent jamais.
- **Anti-abus** :
  - 8 essais de code au maximum par 15 minutes ;
  - nombre de commandes, d'avis et de réservations limité par appareil.
- **Photos contrôlées** : elles sont vérifiées, réduites et réenregistrées en JPEG. Aucun script ne peut être exécuté dans `uploads/`.
- **Temps réel** : l'espace restaurant vérifie toutes les 4 secondes s'il y a du nouveau et sonne à chaque nouvelle commande.

## Pour plus tard

- **Adresse propre par restaurant** (ex. `maisonbraise.votre-domaine.com`) : sous-domaine dans hPanel qui pointe vers le même site.
- **Notifications SMS ou WhatsApp automatiques** au client.
