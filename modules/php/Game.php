<?php
/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * DramaPukul7 implementation : © aimaaan
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * Game.php
 *
 * Main game logic for "Drama Pukul 7" — a Malay 7 o'clock soap-opera card game.
 *
 * Each player is the star of a melodrama. You earn money, draw "drama" cards and
 * condemn (kutuk) your rivals to destroy their Air Muka (dignity). When a star's
 * Air Muka hits 0 they are written out of the show. The last star standing wins.
 */
declare(strict_types=1);

namespace Bga\Games\DramaPukul7;

class Game extends \Bga\GameFramework\Table
{
    public const MAX_AIR_MUKA = 7;
    public const START_WANG = 2;
    public const START_HAND = 4;
    public const HAND_LIMIT = 7;
    public const MARKET_SIZE = 4;

    /**
     * The full catalogue of cards.
     *
     * Blue cards ("kad drama") are drawn into hand and played for effects.
     * Green cards ("kad aset") sit in the market and are bought with money; they
     * grant a passive ability for the rest of the game.
     */
    public static array $CARD_DEFS;

    public function __construct()
    {
        parent::__construct();

        self::$CARD_DEFS = [
            // --- Blue drama (action) cards ---
            "kutuk" => [
                "kind" => "blue", "count" => 18, "target" => "opponent", "damage" => 1,
                "name" => clienttranslate("Kutuk"),
                "text" => clienttranslate("Condemn a rival: remove 1 Air Muka."),
            ],
            "tampar" => [
                "kind" => "blue", "count" => 8, "target" => "opponent", "damage" => 2,
                "name" => clienttranslate("Tampar"),
                "text" => clienttranslate("Slap a rival: remove 2 Air Muka."),
            ],
            "fitnah" => [
                "kind" => "blue", "count" => 6, "target" => "all", "damage" => 1,
                "name" => clienttranslate("Fitnah"),
                "text" => clienttranslate("Slander everyone else: remove 1 Air Muka from every rival."),
            ],
            "menangis" => [
                "kind" => "blue", "count" => 8, "target" => "self", "heal" => 2,
                "name" => clienttranslate("Menangis"),
                "text" => clienttranslate("Cry on screen: restore 2 of your own Air Muka."),
            ],
            "pengsan" => [
                "kind" => "blue", "count" => 6, "target" => "self",
                "name" => clienttranslate("Pengsan"),
                "text" => clienttranslate("Faint dramatically: gain a shield that blocks the next attack on you."),
            ],
            "gosip" => [
                "kind" => "blue", "count" => 6, "target" => "self", "draw" => 2,
                "name" => clienttranslate("Gosip"),
                "text" => clienttranslate("Spread gossip: draw 2 drama cards."),
            ],

            // --- Green asset cards ---
            "kereta" => [
                "kind" => "green", "count" => 4, "cost" => 3, "income" => 1,
                "name" => clienttranslate("Kereta Mewah"),
                "text" => clienttranslate("Luxury car: +1 money at the start of each of your turns."),
            ],
            "banglo" => [
                "kind" => "green", "count" => 2, "cost" => 6, "income" => 2,
                "name" => clienttranslate("Rumah Banglo"),
                "text" => clienttranslate("Mansion: +2 money at the start of each of your turns."),
            ],
            "bodyguard" => [
                "kind" => "green", "count" => 4, "cost" => 4,
                "name" => clienttranslate("Bodyguard"),
                "text" => clienttranslate("Bodyguard: blocks one attack against you per round."),
            ],
            "peguam" => [
                "kind" => "green", "count" => 3, "cost" => 4,
                "name" => clienttranslate("Peguam"),
                "text" => clienttranslate("Lawyer: you are immune to Fitnah (slander)."),
            ],
            "viral" => [
                "kind" => "green", "count" => 3, "cost" => 5,
                "name" => clienttranslate("Posting Viral"),
                "text" => clienttranslate("Viral post: your Kutuk and Tampar deal 1 extra Air Muka damage."),
            ],
        ];
    }

    /* -------------------------------------------------------------------------
     *  Setup
     * ---------------------------------------------------------------------- */

    protected function setupNewGame($players, $options = [])
    {
        $this->upgradeTableDb(0);

        $gameinfos = $this->getGameinfos();
        $default_colors = $gameinfos["player_colors"];

        $startAirMuka = (isset($options[100]) && (int) $options[100] === 2) ? 5 : self::MAX_AIR_MUKA;

        $query_values = [];
        foreach ($players as $player_id => $player) {
            $query_values[] = vsprintf("(%d, '%s', '%s', %d, %d)", [
                $player_id,
                array_shift($default_colors),
                addslashes($player["player_name"]),
                $startAirMuka,
                self::START_WANG,
            ]);
        }

        static::DbQuery(
            sprintf(
                "INSERT INTO `player` (`player_id`, `player_color`, `player_name`, `player_air_muka`, `player_wang`) VALUES %s",
                implode(",", $query_values)
            )
        );

        $this->reattributeColorsBasedOnPreferences($players, $gameinfos["player_colors"]);
        $this->reloadPlayersBasicInfos();

        // Build the blue drama deck and the green asset deck.
        $blueCards = [];
        $greenCards = [];
        foreach (self::$CARD_DEFS as $type => $def) {
            for ($i = 0; $i < $def["count"]; $i++) {
                if ($def["kind"] === "blue") {
                    $blueCards[] = $type;
                } else {
                    $greenCards[] = $type;
                }
            }
        }
        $this->bgaShuffle($blueCards);
        $this->bgaShuffle($greenCards);

        $rows = [];
        $order = 0;
        foreach ($blueCards as $type) {
            $rows[] = sprintf("('blue', '%s', 'deck', %d)", $type, $order++);
        }
        $order = 0;
        foreach ($greenCards as $type) {
            $rows[] = sprintf("('green', '%s', 'greendeck', %d)", $type, $order++);
        }
        static::DbQuery(
            sprintf(
                "INSERT INTO `card` (`card_kind`, `card_type`, `card_location`, `card_location_arg`) VALUES %s",
                implode(",", $rows)
            )
        );

        // Deal the opening hands (everyone starts with START_HAND blue cards).
        foreach (array_keys($players) as $player_id) {
            $this->drawBlue((int) $player_id, self::START_HAND);
        }

        // Fill the asset market.
        for ($slot = 0; $slot < self::MARKET_SIZE; $slot++) {
            $this->refillMarketSlot($slot);
        }

        $this->setStat(0, "turns_number");
        foreach (array_keys($players) as $player_id) {
            $this->initStat("player", "damage_dealt", 0, (int) $player_id);
            $this->initStat("player", "attacks_blocked", 0, (int) $player_id);
            $this->initStat("player", "assets_bought", 0, (int) $player_id);
        }

        $this->activeNextPlayer();

        return States\StartTurn::class;
    }

    protected function getAllDatas(int $currentPlayerId): array
    {
        $result = [];

        $result["players"] = $this->getCollectionFromDB(
            "SELECT `player_id` AS `id`, `player_score` AS `score`, `player_color` AS `color`, `player_name` AS `name`,
                    `player_air_muka` AS `air_muka`, `player_wang` AS `wang`, `player_shield` AS `shield`,
                    `player_eliminated` AS `eliminated`
             FROM `player`"
        );

        // Public asset ownership (green cards owned by each player).
        $assets = $this->getCollectionFromDB(
            "SELECT `card_id` AS `id`, `card_type` AS `type`, `card_location_arg` AS `owner`
             FROM `card` WHERE `card_location` = 'asset'"
        );
        foreach ($result["players"] as &$p) {
            $p["assets"] = [];
            $p["hand_count"] = 0;
        }
        unset($p);
        foreach ($assets as $asset) {
            $owner = (string) $asset["owner"];
            if (isset($result["players"][$owner])) {
                $result["players"][$owner]["assets"][] = ["id" => $asset["id"], "type" => $asset["type"]];
            }
        }

        // Public hand sizes for every player.
        $counts = $this->getCollectionFromDB(
            "SELECT `card_location_arg` AS `owner`, COUNT(*) AS `n`
             FROM `card` WHERE `card_location` = 'hand' GROUP BY `card_location_arg`"
        );
        foreach ($counts as $owner => $row) {
            if (isset($result["players"][(string) $owner])) {
                $result["players"][(string) $owner]["hand_count"] = (int) $row["n"];
            }
        }

        // The asset market (face-up green cards).
        $result["market"] = $this->getCollectionFromDB(
            "SELECT `card_id` AS `id`, `card_type` AS `type`, `card_location_arg` AS `slot`
             FROM `card` WHERE `card_location` = 'market'"
        );

        // The current player's private hand.
        $result["hand"] = $this->getCollectionFromDB(
            "SELECT `card_id` AS `id`, `card_type` AS `type`
             FROM `card` WHERE `card_location` = 'hand' AND `card_location_arg` = $currentPlayerId"
        );

        $result["deck_count"] = (int) static::getUniqueValueFromDB("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'deck'");
        $result["discard_count"] = (int) static::getUniqueValueFromDB("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'discard'");
        $result["card_defs"] = self::$CARD_DEFS;
        $result["max_air_muka"] = self::MAX_AIR_MUKA;

        return $result;
    }

    public function getGameProgression()
    {
        // Progress as the number of eliminated stars grows toward "only one left".
        $total = (int) static::getUniqueValueFromDB("SELECT COUNT(*) FROM `player`");
        $eliminated = (int) static::getUniqueValueFromDB("SELECT COUNT(*) FROM `player` WHERE `player_eliminated` = 1");
        if ($total <= 1) return 100;
        return (int) min(100, ($eliminated / ($total - 1)) * 100);
    }

    /* -------------------------------------------------------------------------
     *  Card / deck helpers
     * ---------------------------------------------------------------------- */

    /** Fisher-Yates shuffle using the BGA-secure RNG (never use rand()). */
    public function bgaShuffle(array &$array): void
    {
        for ($i = count($array) - 1; $i > 0; $i--) {
            $j = bga_rand(0, $i);
            [$array[$i], $array[$j]] = [$array[$j], $array[$i]];
        }
    }

    /** Move the blue discard pile back into the draw deck, in a new random order. */
    private function reshuffleBlueDeck(): void
    {
        $discard = array_keys($this->getCollectionFromDB("SELECT `card_id` FROM `card` WHERE `card_location` = 'discard'"));
        if (empty($discard)) {
            return;
        }
        $this->bgaShuffle($discard);
        $order = 0;
        foreach ($discard as $cardId) {
            static::DbQuery("UPDATE `card` SET `card_location` = 'deck', `card_location_arg` = $order WHERE `card_id` = $cardId");
            $order++;
        }
    }

    /**
     * Draw $n blue cards into a player's hand. Reshuffles the discard pile when
     * the deck runs dry. Returns the drawn cards as [id => type].
     */
    public function drawBlue(int $playerId, int $n): array
    {
        $drawn = [];
        for ($i = 0; $i < $n; $i++) {
            $card = $this->getObjectFromDB(
                "SELECT `card_id` AS `id`, `card_type` AS `type` FROM `card`
                 WHERE `card_location` = 'deck' ORDER BY `card_location_arg` ASC LIMIT 1"
            );
            if ($card === null) {
                $this->reshuffleBlueDeck();
                $card = $this->getObjectFromDB(
                    "SELECT `card_id` AS `id`, `card_type` AS `type` FROM `card`
                     WHERE `card_location` = 'deck' ORDER BY `card_location_arg` ASC LIMIT 1"
                );
                if ($card === null) {
                    break; // No cards left anywhere.
                }
            }
            static::DbQuery("UPDATE `card` SET `card_location` = 'hand', `card_location_arg` = $playerId WHERE `card_id` = {$card['id']}");
            $drawn[(int) $card["id"]] = $card["type"];
        }

        if (!empty($drawn)) {
            $cards = [];
            foreach ($drawn as $id => $type) {
                $cards[] = ["id" => $id, "type" => $type];
            }
            // Private: tell the drawing player exactly which cards they got.
            $this->bga->notify->player($playerId, "drawPrivate", "", ["cards" => $cards]);
            // Public: everyone else just sees how many cards were drawn.
            $this->bga->notify->all("drawPublic", "", [
                "player_id" => $playerId,
                "count" => count($drawn),
                "deck_count" => (int) static::getUniqueValueFromDB("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'deck'"),
            ]);
        }

        return $drawn;
    }

    /** Refill a single market slot from the green deck (if any green cards remain). */
    public function refillMarketSlot(int $slot): void
    {
        $card = $this->getObjectFromDB(
            "SELECT `card_id` AS `id`, `card_type` AS `type` FROM `card`
             WHERE `card_location` = 'greendeck' ORDER BY `card_location_arg` ASC LIMIT 1"
        );
        if ($card === null) {
            return;
        }
        static::DbQuery("UPDATE `card` SET `card_location` = 'market', `card_location_arg` = $slot WHERE `card_id` = {$card['id']}");
        $this->bga->notify->all("marketRefill", "", [
            "slot" => $slot,
            "card" => ["id" => (int) $card["id"], "type" => $card["type"]],
        ]);
    }

    /* -------------------------------------------------------------------------
     *  Player state helpers
     * ---------------------------------------------------------------------- */

    public function getAirMuka(int $playerId): int
    {
        return (int) static::getUniqueValueFromDB("SELECT `player_air_muka` FROM `player` WHERE `player_id` = $playerId");
    }

    public function getWang(int $playerId): int
    {
        return (int) static::getUniqueValueFromDB("SELECT `player_wang` FROM `player` WHERE `player_id` = $playerId");
    }

    public function ownsAsset(int $playerId, string $type): bool
    {
        $n = (int) static::getUniqueValueFromDB(
            "SELECT COUNT(*) FROM `card` WHERE `card_location` = 'asset' AND `card_location_arg` = $playerId AND `card_type` = '" . addslashes($type) . "'"
        );
        return $n > 0;
    }

    /** Ids of players still in the show (not eliminated). */
    public function getAlivePlayerIds(): array
    {
        return array_map("intval", array_keys(
            $this->getCollectionFromDB("SELECT `player_id` FROM `player` WHERE `player_eliminated` = 0")
        ));
    }

    /**
     * Apply an attack of $amount damage to $targetId, honouring shields, the
     * Bodyguard asset and (for slander) the Peguam asset. Handles elimination.
     */
    public function dealDamage(int $sourceId, int $targetId, int $amount, bool $isSlander = false): void
    {
        if ($amount <= 0) return;
        if ((int) static::getUniqueValueFromDB("SELECT `player_eliminated` FROM `player` WHERE `player_id` = $targetId") === 1) {
            return;
        }

        $targetName = $this->getPlayerNameById($targetId);

        // Peguam (lawyer) grants immunity to slander.
        if ($isSlander && $this->ownsAsset($targetId, "peguam")) {
            $this->bga->notify->all("blocked", clienttranslate('${player_name} is shielded from slander by their Peguam'), [
                "player_id" => $targetId,
                "player_name" => $targetName,
                "reason" => "peguam",
            ]);
            return;
        }

        // Pengsan shields absorb a whole attack.
        $shield = (int) static::getUniqueValueFromDB("SELECT `player_shield` FROM `player` WHERE `player_id` = $targetId");
        if ($shield > 0) {
            static::DbQuery("UPDATE `player` SET `player_shield` = `player_shield` - 1 WHERE `player_id` = $targetId");
            $this->incStat(1, "attacks_blocked", $targetId);
            $this->bga->notify->all("blocked", clienttranslate('${player_name} faints (Pengsan) and avoids the attack'), [
                "player_id" => $targetId,
                "player_name" => $targetName,
                "reason" => "pengsan",
                "shield" => $shield - 1,
            ]);
            return;
        }

        // Bodyguard blocks one attack per round.
        if ($this->ownsAsset($targetId, "bodyguard")) {
            $guardUsed = (int) static::getUniqueValueFromDB("SELECT `player_guard_used` FROM `player` WHERE `player_id` = $targetId");
            if ($guardUsed === 0) {
                static::DbQuery("UPDATE `player` SET `player_guard_used` = 1 WHERE `player_id` = $targetId");
                $this->incStat(1, "attacks_blocked", $targetId);
                $this->bga->notify->all("blocked", clienttranslate("\${player_name}'s Bodyguard blocks the attack"), [
                    "player_id" => $targetId,
                    "player_name" => $targetName,
                    "reason" => "bodyguard",
                ]);
                return;
            }
        }

        $current = $this->getAirMuka($targetId);
        $newValue = max(0, $current - $amount);
        $dealt = $current - $newValue;
        static::DbQuery("UPDATE `player` SET `player_air_muka` = $newValue WHERE `player_id` = $targetId");
        if ($sourceId > 0) {
            $this->incStat($dealt, "damage_dealt", $sourceId);
        }

        $this->bga->notify->all("damage", clienttranslate('${player_name} loses ${amount} Air Muka (now ${air_muka})'), [
            "player_id" => $targetId,
            "player_name" => $targetName,
            "amount" => $dealt,
            "air_muka" => $newValue,
            "source_id" => $sourceId,
        ]);

        if ($newValue <= 0) {
            $this->knockOut($targetId);
        }
    }

    public function healSelf(int $playerId, int $amount): void
    {
        $current = $this->getAirMuka($playerId);
        $newValue = min(self::MAX_AIR_MUKA, $current + $amount);
        if ($newValue === $current) {
            return;
        }
        static::DbQuery("UPDATE `player` SET `player_air_muka` = $newValue WHERE `player_id` = $playerId");
        $this->bga->notify->all("heal", clienttranslate('${player_name} cries and restores Air Muka (now ${air_muka})'), [
            "player_id" => $playerId,
            "player_name" => $this->getPlayerNameById($playerId),
            "air_muka" => $newValue,
        ]);
    }

    /** Eliminate a star whose Air Muka reached 0 and record their final ranking. */
    private function knockOut(int $playerId): void
    {
        // Ranking: the n-th star to be written off scores (n-1); survivors score higher.
        $alreadyOut = (int) static::getUniqueValueFromDB("SELECT COUNT(*) FROM `player` WHERE `player_eliminated` = 1");
        static::DbQuery("UPDATE `player` SET `player_eliminated` = 1 WHERE `player_id` = $playerId");
        $this->bga->playerScore->set($playerId, $alreadyOut);

        $this->bga->notify->all("eliminated", clienttranslate('${player_name} is written out of the show!'), [
            "player_id" => $playerId,
            "player_name" => $this->getPlayerNameById($playerId),
        ]);

        // Discard the eliminated star's hand and assets.
        static::DbQuery("UPDATE `card` SET `card_location` = 'discard', `card_location_arg` = 0 WHERE `card_location` = 'hand' AND `card_location_arg` = $playerId");
        static::DbQuery("DELETE FROM `card` WHERE `card_location` = 'asset' AND `card_location_arg` = $playerId");

        $this->eliminatePlayer($playerId);
    }

    /* -------------------------------------------------------------------------
     *  Maintenance / debug
     * ---------------------------------------------------------------------- */

    public function upgradeTableDb($from_version)
    {
        $columns = static::getCollectionFromDB("SHOW COLUMNS FROM `player`");
        $columnNames = array_map(fn($c) => $c["Field"], $columns);
        $needed = [
            "player_air_muka" => "TINYINT UNSIGNED NOT NULL DEFAULT 7",
            "player_wang" => "SMALLINT UNSIGNED NOT NULL DEFAULT 2",
            "player_shield" => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
            "player_guard_used" => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
            "player_bought" => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
            "player_eliminated" => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
        ];
        foreach ($needed as $col => $definition) {
            if (!in_array($col, $columnNames)) {
                static::DbQuery("ALTER TABLE `player` ADD COLUMN `$col` $definition");
            }
        }
    }

    /**
     * Debug helper: jump straight to the active player's turn.
     */
    public function debug_goToTurn(): void
    {
        $this->gamestate->jumpToState(10);
    }
}
