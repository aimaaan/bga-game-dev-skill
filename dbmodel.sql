
-- ------
-- BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
-- DramaPukul7 implementation : © aimaaan
--
-- This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
-- See http://en.boardgamearena.com/#!doc/Studio for more information.
-- -----

-- Database schema for "Drama Pukul 7".
-- The database itself and the standard tables ("global", "stats", "gamelog" and "player")
-- are already created and must not be created here.

-- A single table holds every card (both the "blue" drama cards and the "green" asset cards).
--   card_kind     : 'blue' (drama action cards) or 'green' (asset cards bought with money)
--   card_type     : the subtype key, e.g. 'kutuk', 'tampar', 'kereta', 'bodyguard'
--   card_location : 'deck' | 'discard' | 'hand' | 'greendeck' | 'market' | 'asset'
--   card_location_arg : draw order, market slot, or owner player_id depending on location
CREATE TABLE IF NOT EXISTS `card` (
  `card_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `card_kind` VARCHAR(8) NOT NULL,
  `card_type` VARCHAR(16) NOT NULL,
  `card_location` VARCHAR(32) NOT NULL,
  `card_location_arg` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`card_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci AUTO_INCREMENT=1;

-- Custom columns on the standard "player" table.
--   player_air_muka  : "Air Muka" / dignity, the player's life. Starts at 7, eliminated at 0.
--   player_wang      : money ("juta"), used to buy green asset cards.
--   player_shield    : number of "Pengsan" shields held (each blocks one incoming attack).
--   player_guard_used: 1 if the player's Bodyguard already blocked an attack this round.
--   player_bought    : number of assets bought during the current turn (limit 1 / turn).
--   player_eliminated: 1 once the player has been knocked out of the show.
ALTER TABLE `player` ADD `player_air_muka` TINYINT UNSIGNED NOT NULL DEFAULT '7';
ALTER TABLE `player` ADD `player_wang` SMALLINT UNSIGNED NOT NULL DEFAULT '2';
ALTER TABLE `player` ADD `player_shield` TINYINT UNSIGNED NOT NULL DEFAULT '0';
ALTER TABLE `player` ADD `player_guard_used` TINYINT UNSIGNED NOT NULL DEFAULT '0';
ALTER TABLE `player` ADD `player_bought` TINYINT UNSIGNED NOT NULL DEFAULT '0';
ALTER TABLE `player` ADD `player_eliminated` TINYINT UNSIGNED NOT NULL DEFAULT '0';
