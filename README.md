# Prototype app restaurant (RORO DEV)

Démo à présenter aux restaurants. Restaurant fictif de démonstration : **Maison Braise**.

## Trois espaces séparés

| Lien | Pour qui | Accès |
|---|---|---|
| `studio.html` | **RORO DEV** : création des restaurants, image de marque, formules | code studio **0000** |
| `admin.html?r=<slug>` | Le gérant du restaurant : commandes, menu, stock, photos, prix | code à 4 chiffres du restaurant (démo : **1234**) |
| `index.html?r=<slug>` | Les clients du restaurant | aucun réglage visible |

Sans `?r=`, les pages ouvrent la démo `maison-braise`.

Variantes du lien client :
- `&mockup=1` : l'app affichée dans un téléphone, pour présenter sur un ordinateur.
- `&table=12` : QR code posé sur la table 12, le mode « Sur place » est présélectionné.

## Ajouter un nouveau restaurant (2 minutes)

1. Ouvrir `studio.html` et cliquer sur **Nouveau restaurant**.
2. Remplir les champs :
   - nom, slogan, gérant et numéros WhatsApp ;
   - couleur, logo et couverture, avec l'aperçu téléphone en direct ;
   - menu vide ou menu de démo ;
   - formule, avec les modules activés ;
   - code d'accès.
3. Sur la page « Restaurant créé », copier les liens ou envoyer directement le message de bienvenue au gérant par WhatsApp.
4. Le gérant ajoute ses plats, ses photos, ses prix et son stock depuis son espace.

## Ce que gère RORO DEV (le studio)

- **Identité** : nom, logo, couleur, couverture, slogan. Le restaurant ne peut pas les modifier ; il peut seulement demander un changement.
- **Formules** :
  - Essentiel 15 000 F, Pro 25 000 F, Premium 40 000 F par mois ;
  - date d'échéance et tableau des abonnements.
- **Modules** : promotions, avis, galerie et réservations, activés restaurant par restaurant.
- **Actions sur un restaurant** :
  - suspendre ou réactiver (l'app client affiche alors « Service momentanément indisponible ») ;
  - dupliquer, exporter ou importer en JSON, supprimer ;
  - activer le mode démo.
- **Réglages du studio** : nom de l'agence, WhatsApp du support (affiché dans l'espace de chaque restaurant), code du studio.

## Ce que gère le restaurant (`admin.html`)

- **Tableau de bord** :
  - chiffres du jour comparés à la veille ;
  - catégories et plats les plus vendus, récents ou à surveiller ;
  - ventes sur 7 jours et heures de pointe ;
  - panneau des commandes en direct, avec le résumé et les moyens de paiement.
- **Commandes** :
  - tableau « En direct » en colonnes, avec les retards signalés ;
  - historique filtrable, exportable en CSV ;
  - fiche commande : WhatsApp, appel, ticket, annulation.
- **Menu & stock** :
  - photos (une principale et jusqu'à 4 en plus) ;
  - prix, avec un prix barré possible ;
  - stock en + / − ou illimité ;
  - actions groupées sur plusieurs plats ;
  - catégories.
- **Clients** : liste tirée des commandes, avec les clients fidèles.
- **Promotions, Réservations, Avis, Galerie** : selon les modules activés.
- **Réglages** :
  - horaires, modes de commande et paiements ;
  - frais de livraison et quartiers livrés ;
  - liens à partager.

## Fichiers

- `data.js` : données et fonctions partagées par les trois pages.
- `ui.css` : le thème commun au studio et à l'espace restaurant.
- `studio.html`, `admin.html`, `index.html` : les trois espaces.
- `img/` : les photos (voir `CREDITS-PHOTOS.txt`).

## Limite du prototype

Toutes les données restent dans le navigateur (localStorage). Le studio, l'espace restaurant et l'app client se synchronisent donc **seulement dans le même navigateur**. C'est suffisant pour une démonstration.

Pour de vrais restaurants, il faut une base de données en ligne (Supabase ou Firebase, par exemple) pour :
- héberger les comptes et les photos ;
- faire arriver les commandes en direct d'un appareil à l'autre ;
- brancher un vrai prestataire de paiement : Wave, Orange Money, MTN et Moov sont simulés pour l'instant.

## Lancer en local

```bash
python3 -m http.server 8767 --directory /Users/romaricbombade/Documents/Codex/prototype-app-resto
```

Puis ouvrir http://localhost:8767/studio.html
