
-- ------
-- BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
-- High Frontier 4 implementation : © aimaaan
--
-- This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
-- See http://en.boardgamearena.com/#!doc/Studio for more information.
-- -----

-- Database schema for High Frontier 4 (core game + Modules 1-3).
-- The standard tables ("global", "stats", "gamelog" and "player") already exist.

-- Patents (all decks live in this single table, distinguished by `card_type`).
--   card_type      : deck name (thruster, robonaut, refinery, generator, reactor,
--                    radiator, gwthruster, freighter)
--   card_type_arg  : patent id (key into Material::patents())
--   card_location  : deck | auction | hand | stack | discard
--   card_location_arg : owning player_id when in hand/stack, else the auction/deck slot
CREATE TABLE IF NOT EXISTS `card` (
  `card_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `card_type` VARCHAR(16) NOT NULL,
  `card_type_arg` INT NOT NULL,
  `card_location` VARCHAR(32) NOT NULL,
  `card_location_arg` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`card_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci AUTO_INCREMENT=1;

-- Solar-system sites. Rows are created at game setup from Material::sites().
--   owner   : player_id that has claimed the site (0 = unclaimed)
--   factory : 1 once a factory has been built (prospect success)
--   bernal  : 1 once colonized (Module 2)
CREATE TABLE IF NOT EXISTS `site` (
  `site_id` INT UNSIGNED NOT NULL,
  `site_name` VARCHAR(32) NOT NULL,
  `spectral` CHAR(1) NOT NULL,
  `site_value` TINYINT UNSIGNED NOT NULL,
  `site_vp` TINYINT UNSIGNED NOT NULL,
  `owner` INT UNSIGNED NOT NULL DEFAULT 0,
  `factory` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `bernal` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`site_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Futures (Module 1 / Module 2). Rows created at setup when applicable.
--   owner : player_id that has claimed the Future (0 = available)
CREATE TABLE IF NOT EXISTS `future` (
  `future_id` INT UNSIGNED NOT NULL,
  `future_name` VARCHAR(32) NOT NULL,
  `future_vp` TINYINT UNSIGNED NOT NULL,
  `cond` VARCHAR(32) NOT NULL,
  `owner` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`future_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-player game state stored directly on the player table.
--   player_aqua      : water (fuel + currency)
--   player_site      : current rocket location ('earth' or a site_id)
--   player_colonists : Module 2 colonist tokens
ALTER TABLE `player` ADD `player_aqua` INT NOT NULL DEFAULT 8;
ALTER TABLE `player` ADD `player_site` VARCHAR(32) NOT NULL DEFAULT 'earth';
ALTER TABLE `player` ADD `player_colonists` INT NOT NULL DEFAULT 0;
