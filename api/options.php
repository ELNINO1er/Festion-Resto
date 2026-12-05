<?php
/* Catalogue des options proposées selon la catégorie du plat (clé = id de catégorie).
   C'est la SEULE référence des suppléments : l'app client le reçoit du serveur,
   et le serveur recalcule chaque prix à partir de ces identifiants.
   Les « id » des choix sont stables : on peut changer un libellé ou un prix,
   mais ne renommez pas un id (les paniers en cours le citent). */
return [
  'grill' => [
    ['id' => 'taille', 'n' => 'Portion', 't' => 'seg', 'ch' => [
      ['id' => 'normale', 'l' => 'Normale', 'px' => 0], ['id' => 'xl', 'l' => 'XL', 'px' => 2500]]],
    ['id' => 'acc', 'n' => 'Accompagnement', 't' => 'grid', 'ch' => [
      ['id' => 'attieke', 'l' => 'Attiéké', 'px' => 0], ['id' => 'alloco', 'l' => 'Alloco', 'px' => 500],
      ['id' => 'frites', 'l' => 'Frites', 'px' => 500], ['id' => 'riz', 'l' => 'Riz', 'px' => 0]]],
    ['id' => 'pim', 'n' => 'Piment', 't' => 'spice'],
    ['id' => 'ext', 'n' => 'Suppléments', 't' => 'many', 'ch' => [
      ['id' => 'oignons', 'e' => '🧅', 'l' => 'Oignons grillés', 'px' => 300], ['id' => 'oeuf', 'e' => '🥚', 'l' => 'Œuf', 'px' => 500],
      ['id' => 'avocat', 'e' => '🥑', 'l' => 'Avocat', 'px' => 800], ['id' => 'sauce-piment', 'e' => '🌶️', 'l' => 'Sauce piment', 'px' => 0]]],
  ],
  'ivoir' => [
    ['id' => 'pim', 'n' => 'Piment', 't' => 'spice'],
    ['id' => 'ext', 'n' => 'Suppléments', 't' => 'many', 'ch' => [
      ['id' => 'thon', 'e' => '🐟', 'l' => 'Thon en plus', 'px' => 1000], ['id' => 'alloco', 'e' => '🍌', 'l' => 'Alloco', 'px' => 1000],
      ['id' => 'oeuf', 'e' => '🥚', 'l' => 'Œuf', 'px' => 500], ['id' => 'avocat', 'e' => '🥑', 'l' => 'Avocat', 'px' => 800]]],
  ],
  'burger' => [
    ['id' => 'style', 'n' => 'Style', 't' => 'seg', 'ch' => [
      ['id' => 'classique', 'l' => 'Classique', 'px' => 0], ['id' => 'double', 'l' => 'Double', 'px' => 2000], ['id' => 'bacon-boeuf', 'l' => 'Bacon bœuf', 'px' => 1500]]],
    ['id' => 'pim', 'n' => 'Piment', 't' => 'spice'],
    ['id' => 'ext', 'n' => 'Suppléments', 't' => 'many', 'ch' => [
      ['id' => 'cheddar', 'e' => '🧀', 'l' => 'Cheddar', 'px' => 500], ['id' => 'oignons-caramelises', 'e' => '🧅', 'l' => 'Oignons caramélisés', 'px' => 500],
      ['id' => 'frites', 'e' => '🍟', 'l' => 'Frites', 'px' => 1000], ['id' => 'oeuf', 'e' => '🥚', 'l' => 'Œuf', 'px' => 500]]],
  ],
  'pizza' => [
    ['id' => 'taille', 'n' => 'Taille', 't' => 'seg', 'ch' => [
      ['id' => 'moyenne', 'l' => 'Moyenne', 'px' => 0], ['id' => 'grande', 'l' => 'Grande', 'px' => 2500], ['id' => 'familiale', 'l' => 'Familiale', 'px' => 5000]]],
    ['id' => 'ext', 'n' => 'Suppléments', 't' => 'many', 'ch' => [
      ['id' => 'mozzarella', 'e' => '🧀', 'l' => 'Mozzarella', 'px' => 1000], ['id' => 'champignons', 'e' => '🍄', 'l' => 'Champignons', 'px' => 700],
      ['id' => 'olives', 'e' => '🫒', 'l' => 'Olives', 'px' => 500], ['id' => 'piment', 'e' => '🌶️', 'l' => 'Piment', 'px' => 0]]],
  ],
  'dessert' => [
    ['id' => 'ext', 'n' => 'Suppléments', 't' => 'many', 'ch' => [
      ['id' => 'vanille', 'e' => '🍨', 'l' => 'Boule vanille', 'px' => 1000], ['id' => 'chantilly', 'e' => '🍦', 'l' => 'Chantilly', 'px' => 500],
      ['id' => 'coulis', 'e' => '🍓', 'l' => 'Coulis de fruits', 'px' => 500]]],
  ],
  'boisson' => [
    ['id' => 'taille', 'n' => 'Format', 't' => 'seg', 'ch' => [
      ['id' => '33cl', 'l' => '33 cl', 'px' => 0], ['id' => '50cl', 'l' => '50 cl', 'px' => 500], ['id' => '1l', 'l' => '1 L', 'px' => 1500]]],
    ['id' => 'glace', 'n' => 'Service', 't' => 'seg', 'ch' => [
      ['id' => 'avec', 'l' => 'Avec glaçons', 'px' => 0], ['id' => 'sans', 'l' => 'Sans glaçons', 'px' => 0]]],
  ],
];
