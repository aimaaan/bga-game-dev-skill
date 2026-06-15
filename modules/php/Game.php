<?php
/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * High Frontier 4 implementation : © aimaaan
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * Game.php — main game logic for High Frontier 4 (core game + Modules 1-3).
 *
 * The state machine lives in modules/php/States/, static material in Material.php.
 * Game.php holds setup, getAllDatas and the rules helpers shared across states.
 */
declare(strict_types=1);

namespace Bga\Games\HighFrontier4;

class Game extends \Bga\GameFramework\Table
{
    public function __construct()
    {
        parent::__construct();
    }

    /* -------------------------------------------------------------------------
     *  Setup
     * ---------------------------------------------------------------------- */

    protected function setupNewGame($players, $options = [])
    {
        $gameinfos = $this->getGameinfos();
        $default_colors = $gameinfos['player_colors'];

        $query_values = [];
        foreach ($players as $player_id => $player) {
            $query_values[] = vsprintf("(%s, '%s', '%s', %d, '%s')", [
                $player_id,
                array_shift($default_colors),
                addslashes($player["player_name"]),
                Material::STARTING_AQUA,
                Material::EARTH,
            ]);
        }
        static::DbQuery(
            sprintf(
                "INSERT INTO `player` (`player_id`, `player_color`, `player_name`, `player_aqua`, `player_site`) VALUES %s",
                implode(",", $query_values)
            )
        );

        $this->reattributeColorsBasedOnPreferences($players, $gameinfos["player_colors"]);
        $this->reloadPlayersBasicInfos();

        // --- Sites (the solar-system map) ---
        $siteRows = [];
        foreach (Material::sites() as $id => $s) {
            $siteRows[] = sprintf(
                "(%d, '%s', '%s', %d, %d)",
                $id, addslashes($s['name']), $s['spectral'], $s['value'], $s['vp']
            );
        }
        static::DbQuery(
            "INSERT INTO `site` (`site_id`, `site_name`, `spectral`, `site_value`, `site_vp`) VALUES " . implode(",", $siteRows)
        );

        // --- Patent decks ---
        $module1 = $this->isModuleOn(Material::OPT_MODULE1);
        $cardRows = [];
        foreach (Material::patents() as $patentId => $p) {
            if ($p['module'] == 1 && !$module1) {
                continue; // Terawatt patents only when Module 1 is on.
            }
            for ($i = 0; $i < $p['count']; $i++) {
                $cardRows[] = sprintf("('%s', %d, 'deck', %d)", $p['type'], $patentId, bga_rand(1, 100000));
            }
        }
        static::DbQuery(
            "INSERT INTO `card` (`card_type`, `card_type_arg`, `card_location`, `card_location_arg`) VALUES " . implode(",", $cardRows)
        );

        // Reveal the opening auction row (lowest location_arg = "top of the shuffled deck").
        $this->refillAuction();

        // --- Futures (Module 1 / Module 2) ---
        if ($module1 || $this->isModuleOn(Material::OPT_MODULE2)) {
            $module2 = $this->isModuleOn(Material::OPT_MODULE2);
            $futureRows = [];
            foreach (Material::futures() as $id => $f) {
                if ($f['module'] == 2 && !$module2) {
                    continue;
                }
                $futureRows[] = sprintf(
                    "(%d, '%s', %d, '%s')",
                    $id, addslashes($f['name']), $f['vp'], $f['cond']
                );
            }
            if ($futureRows) {
                static::DbQuery(
                    "INSERT INTO `future` (`future_id`, `future_name`, `future_vp`, `cond`) VALUES " . implode(",", $futureRows)
                );
            }
        }

        $this->globals->set('round', 1);
        $this->globals->set('turnsThisRound', 0);

        // Initialise statistics (auto-created from stats.json).
        $this->bga->tableStats->set('rounds_number', 1);
        $this->bga->playerStats->init([
            'patents_bought', 'factories_built', 'colonies_built',
            'prospect_attempts', 'attacks_won',
        ], 0);

        $this->activeNextPlayer();

        return States\PlayerTurn::class;
    }

    /* -------------------------------------------------------------------------
     *  Client data
     * ---------------------------------------------------------------------- */

    protected function getAllDatas(int $currentPlayerId): array
    {
        $result = [];

        $result["players"] = $this->getCollectionFromDB(
            "SELECT `player_id` AS `id`, `player_score` AS `score`, `player_color` AS `color`,
                    `player_name` AS `name`, `player_aqua` AS `aqua`, `player_site` AS `site`,
                    `player_colonists` AS `colonists`
             FROM `player`"
        );

        $result["sites"] = $this->getCollectionFromDB(
            "SELECT `site_id` AS `id`, `site_name` AS `name`, `spectral`, `site_value` AS `value`,
                    `site_vp` AS `vp`, `owner`, `factory`, `bernal` FROM `site`"
        );

        // Patents are public information in High Frontier, so we send all of them.
        $result["cards"] = $this->getCollectionFromDB(
            "SELECT `card_id` AS `id`, `card_type` AS `type`, `card_type_arg` AS `patent`,
                    `card_location` AS `location`, `card_location_arg` AS `owner`
             FROM `card` WHERE `card_location` IN ('auction', 'hand', 'stack')"
        );

        $result["futures"] = $this->getCollectionFromDB(
            "SELECT `future_id` AS `id`, `future_name` AS `name`, `future_vp` AS `vp`, `cond`, `owner` FROM `future`"
        );

        // Static material + module flags so the UI can render without hard-coding.
        $result["material"] = [
            "sites"     => Material::sites(),
            "edges"     => Material::edges(),
            "patents"   => Material::patents(),
            "spectral"  => Material::spectralColors(),
            "earth"     => Material::EARTH,
        ];
        $result["modules"] = [
            "module1" => $this->isModuleOn(Material::OPT_MODULE1),
            "module2" => $this->isModuleOn(Material::OPT_MODULE2),
            "module3" => $this->isModuleOn(Material::OPT_MODULE3),
        ];
        $result["round"]     = (int) $this->globals->get('round', 1);
        $result["maxRounds"] = $this->getMaxRounds();

        return $result;
    }

    public function getGameProgression(): int
    {
        $round = (int) $this->globals->get('round', 1);
        $max = $this->getMaxRounds();
        return (int) min(100, round(($round - 1) / $max * 100));
    }

    /* -------------------------------------------------------------------------
     *  Option / config helpers
     * ---------------------------------------------------------------------- */

    public function isModuleOn(int $optionId): bool
    {
        return (int) $this->tableOptions->get($optionId) == 1;
    }

    public function getMaxRounds(): int
    {
        return (int) $this->tableOptions->get(Material::OPT_LENGTH) == 1 ? 8 : 12;
    }

    /* -------------------------------------------------------------------------
     *  Rocket / stack helpers
     * ---------------------------------------------------------------------- */

    /** Returns the patent definitions currently built onto a player's rocket stack. */
    public function getStackPatents(int $playerId): array
    {
        $cards = $this->getCollectionFromDB(
            "SELECT `card_id` AS `id`, `card_type_arg` AS `patent` FROM `card`
             WHERE `card_location` = 'stack' AND `card_location_arg` = $playerId"
        );
        $patents = Material::patents();
        $out = [];
        foreach ($cards as $c) {
            $out[$c['id']] = $patents[$c['patent']];
        }
        return $out;
    }

    public function getTotalThrust(int $playerId): int
    {
        $t = 0;
        foreach ($this->getStackPatents($playerId) as $p) {
            $t += $p['thrust'];
        }
        return $t;
    }

    public function getTotalMass(int $playerId): int
    {
        $m = 0;
        foreach ($this->getStackPatents($playerId) as $p) {
            $m += $p['mass'];
        }
        return $m;
    }

    public function getProspectBonus(int $playerId): int
    {
        $b = 0;
        foreach ($this->getStackPatents($playerId) as $p) {
            $b += $p['prospect'];
        }
        return $b;
    }

    public function hasRobonaut(int $playerId): bool
    {
        foreach ($this->getStackPatents($playerId) as $p) {
            if ($p['type'] == 'robonaut') {
                return true;
            }
        }
        return false;
    }

    /** Aqua cost to move from a player's current site to $destination, or null if not adjacent. */
    public function getMoveCost(int $playerId, string $destination): ?int
    {
        $from = (string) $this->getUniqueValueFromDB("SELECT `player_site` FROM `player` WHERE `player_id` = $playerId");
        foreach (Material::adjacency()[$from] ?? [] as [$neighbour, $burn]) {
            if ((string) $neighbour === $destination) {
                $extra = max(0, $this->getTotalMass($playerId) - $this->getTotalThrust($playerId));
                return max(1, $burn + $extra);
            }
        }
        return null;
    }

    /* -------------------------------------------------------------------------
     *  Economy helpers
     * ---------------------------------------------------------------------- */

    public function getAqua(int $playerId): int
    {
        return (int) $this->getUniqueValueFromDB("SELECT `player_aqua` FROM `player` WHERE `player_id` = $playerId");
    }

    public function incAqua(int $playerId, int $delta): int
    {
        static::DbQuery("UPDATE `player` SET `player_aqua` = GREATEST(0, `player_aqua` + ($delta)) WHERE `player_id` = $playerId");
        return $this->getAqua($playerId);
    }

    /** Refill the auction row from the deck up to AUCTION_SIZE cards. */
    public function refillAuction(): void
    {
        $current = (int) $this->getUniqueValueFromDB("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'auction'");
        $needed = Material::AUCTION_SIZE - $current;
        if ($needed <= 0) {
            return;
        }
        $draw = $this->getObjectListFromDB(
            "SELECT `card_id` FROM `card` WHERE `card_location` = 'deck' ORDER BY `card_location_arg` ASC LIMIT $needed",
            true
        );
        if ($draw) {
            static::DbQuery(
                "UPDATE `card` SET `card_location` = 'auction' WHERE `card_id` IN (" . implode(',', $draw) . ")"
            );
        }
    }

    /* -------------------------------------------------------------------------
     *  Futures (Module 1 / 2)
     * ---------------------------------------------------------------------- */

    /** Is a given Future's condition currently satisfied for $playerId? */
    public function futureMet(string $cond, int $playerId): bool
    {
        switch ($cond) {
            case 'claim_spectral_V':
                return $this->countSites($playerId, "spectral = 'V'") > 0;
            case 'claim_spectral_M':
                return $this->countSites($playerId, "spectral = 'M'") > 0;
            case 'factories_3':
                return $this->countSites($playerId, "factory = 1") >= 3;
            case 'colonies_2':
                return $this->countSites($playerId, "bernal = 1") >= 2;
            case 'reach_outer':
                $site = (string) $this->getUniqueValueFromDB("SELECT `player_site` FROM `player` WHERE `player_id` = $playerId");
                return in_array($site, ['12', '13'], true); // Europa or Titan
            default:
                return false;
        }
    }

    public function countSites(int $playerId, string $extra): int
    {
        return (int) $this->getUniqueValueFromDB(
            "SELECT COUNT(*) FROM `site` WHERE `owner` = $playerId AND $extra"
        );
    }

    /* -------------------------------------------------------------------------
     *  End-of-game scoring
     * ---------------------------------------------------------------------- */

    /** Final colonist bonus and tie-breaker once the last round is over. */
    public function applyFinalScoring(): void
    {
        $players = $this->getObjectListFromDB("SELECT `player_id`, `player_colonists` FROM `player`");
        foreach ($players as $p) {
            $pid = (int) $p['player_id'];
            // Each surviving colonist is worth 1 VP at the end of the game.
            if ((int) $p['player_colonists'] > 0) {
                $this->bga->playerScore->inc($pid, (int) $p['player_colonists']);
            }
            // Tie-breaker: remaining aqua.
            $this->bga->playerScoreAux->set($pid, $this->getAqua($pid));
        }
    }

    /* -------------------------------------------------------------------------
     *  Debug helpers
     * ---------------------------------------------------------------------- */

    public function debug_giveAqua(int $amount = 20): void
    {
        static::DbQuery("UPDATE `player` SET `player_aqua` = `player_aqua` + $amount");
    }

    public function debug_playOneMove(): void
    {
        $this->bga->debug->playUntil(fn(int $count) => $count == 1);
    }
}
