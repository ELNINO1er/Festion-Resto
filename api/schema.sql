-- Base de données RORO DEV Resto (MySQL 5.7+ / MariaDB 10.3+)
-- Un seul schéma pour tous les restaurants : chaque ligne porte restaurant_id.
-- install.php crée ces tables automatiquement ; ce fichier sert de référence.

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(40) NOT NULL PRIMARY KEY,
  v TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restaurants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(60) NOT NULL UNIQUE,
  cfg LONGTEXT NOT NULL,          -- identité, formule, horaires, frais, paiements (JSON)
  menu LONGTEXT NOT NULL,         -- catégories, plats + stock, promos, galerie (JSON)
  seq INT UNSIGNED NOT NULL DEFAULT 1000,  -- compteur des numéros de commande
  rev INT UNSIGNED NOT NULL DEFAULT 1,     -- change à chaque modification (temps réel)
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL,       -- numéro affiché, ex. MB-1043
  token CHAR(32) NULL,             -- permet au client de suivre SA commande
  st TINYINT NOT NULL DEFAULT 0,   -- -1 annulée, 0 reçue … 4 terminée
  mode VARCHAR(20) NOT NULL DEFAULT '',
  total INT NOT NULL DEFAULT 0,
  client VARCHAR(80) NOT NULL DEFAULT '',
  tel VARCHAR(40) NOT NULL DEFAULT '',
  pay VARCHAR(40) NOT NULL DEFAULT '',
  at_ms BIGINT NOT NULL,
  data LONGTEXT NOT NULL,          -- détail complet (articles, totaux, adresse…)
  UNIQUE KEY uq_order (restaurant_id, code),
  KEY ix_order_at (restaurant_id, at_ms),
  CONSTRAINT fk_order_r FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reservations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL,
  token CHAR(32) NULL,
  st VARCHAR(20) NOT NULL DEFAULT 'attente',
  day VARCHAR(10) NOT NULL DEFAULT '',
  at_ms BIGINT NOT NULL,
  data LONGTEXT NOT NULL,
  UNIQUE KEY uq_resa (restaurant_id, code),
  KEY ix_resa_at (restaurant_id, at_ms),
  CONSTRAINT fk_resa_r FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL,
  stars TINYINT NOT NULL DEFAULT 5,
  at_ms BIGINT NOT NULL,
  data LONGTEXT NOT NULL,
  UNIQUE KEY uq_rev (restaurant_id, code),
  KEY ix_rev_at (restaurant_id, at_ms),
  CONSTRAINT fk_rev_r FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Paiements en ligne Jèko : la commande n'est créée qu'une fois le paiement confirmé
CREATE TABLE IF NOT EXISTS payments (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limite les essais de code et les envois répétés (anti-abus)
CREATE TABLE IF NOT EXISTS throttle (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  scope VARCHAR(60) NOT NULL,
  at INT UNSIGNED NOT NULL,
  KEY ix_thr (ip, scope, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
