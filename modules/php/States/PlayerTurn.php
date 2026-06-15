<?php

declare(strict_types=1);

namespace Bga\Games\HighFrontier4\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\HighFrontier4\Game;
use Bga\Games\HighFrontier4\Material;

/**
 * The heart of a player's turn.
 *
 * Buying patents and building them onto the rocket are free "preparation"
 * operations that loop back here. The physical operations — Move, Prospect,
 * Colonize, Attack, Claim Future and Pass — each end the turn.
 */
class PlayerTurn extends GameState
{
    function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: 10,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must take an operation'),
            descriptionMyTurn: clienttranslate('${you} must take an operation'),
        );
    }

    public function getArgs(): array
    {
        $playerId = (int) $this->game->getActivePlayerId();
        $aqua = $this->game->getAqua($playerId);
        $site = (string) $this->game->getUniqueValueFromDB(
            "SELECT `player_site` FROM `player` WHERE `player_id` = $playerId"
        );

        // Patents in the auction the player can afford.
        $patents = Material::patents();
        $buyable = [];
        foreach ($this->game->getCollectionFromDB(
            "SELECT `card_id` AS `id`, `card_type_arg` AS `patent` FROM `card` WHERE `card_location` = 'auction'"
        ) as $card) {
            if ($patents[$card['patent']]['buy'] <= $aqua) {
                $buyable[] = (int) $card['id'];
            }
        }

        // Patents in hand the player can afford to build.
        $buildable = [];
        foreach ($this->game->getCollectionFromDB(
            "SELECT `card_id` AS `id`, `card_type_arg` AS `patent` FROM `card`
             WHERE `card_location` = 'hand' AND `card_location_arg` = $playerId"
        ) as $card) {
            if ($patents[$card['patent']]['mass'] <= $aqua) {
                $buildable[] = (int) $card['id'];
            }
        }

        // Reachable destinations and their cost.
        $destinations = [];
        $hasThrust = $this->game->getTotalThrust($playerId) > 0;
        foreach (Material::adjacency()[$site] ?? [] as [$neighbour, $burn]) {
            $cost = $this->game->getMoveCost($playerId, (string) $neighbour);
            if ($hasThrust && $cost !== null && $cost <= $aqua) {
                $destinations[(string) $neighbour] = $cost;
            }
        }

        $modules = [
            'module1' => $this->game->isModuleOn(Material::OPT_MODULE1),
            'module2' => $this->game->isModuleOn(Material::OPT_MODULE2),
            'module3' => $this->game->isModuleOn(Material::OPT_MODULE3),
        ];

        return [
            'site'         => $site,
            'aqua'         => $aqua,
            'buyable'      => $buyable,
            'buildable'    => $buildable,
            'destinations' => $destinations,
            'canProspect'  => $this->canProspect($playerId, $site),
            'canColonize'  => $modules['module2'] && $this->canColonize($playerId, $site),
            'attackable'   => $modules['module3'] ? $this->attackTargets($playerId, $site) : [],
            'claimable'    => ($modules['module1'] || $modules['module2']) ? $this->claimableFutures($playerId) : [],
            'modules'      => $modules,
            '_no_notify'   => true,
        ];
    }

    /* -------------------- preparation operations (loop back) ------------- */

    #[PossibleAction]
    public function actBuyPatent(int $cardId, int $activePlayerId)
    {
        $card = $this->getCard($cardId, 'auction');
        $patent = Material::patents()[$card['patent']];

        if ($patent['buy'] > $this->game->getAqua($activePlayerId)) {
            throw new UserException(clienttranslate("You cannot afford this patent."));
        }

        $this->game->incAqua($activePlayerId, -$patent['buy']);
        Game::DbQuery("UPDATE `card` SET `card_location` = 'hand', `card_location_arg` = $activePlayerId WHERE `card_id` = $cardId");
        $this->bga->playerStats->inc('patents_bought', 1, $activePlayerId);

        $this->bga->notify->all("buyPatent", clienttranslate('${player_name} buys patent ${patent_name} for ${cost} aqua'), [
            'player_id'   => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
            'card_id'     => $cardId,
            'patent_name' => $patent['name'],
            'i18n'        => ['patent_name'],
            'cost'        => $patent['buy'],
            'aqua'        => $this->game->getAqua($activePlayerId),
        ]);

        return PlayerTurn::class; // free action — keep the turn
    }

    #[PossibleAction]
    public function actBuild(int $cardId, int $activePlayerId)
    {
        $card = $this->getCard($cardId, 'hand', $activePlayerId);
        $patent = Material::patents()[$card['patent']];

        if ($patent['mass'] > $this->game->getAqua($activePlayerId)) {
            throw new UserException(clienttranslate("You do not have enough aqua to build this patent."));
        }

        $this->game->incAqua($activePlayerId, -$patent['mass']);
        Game::DbQuery("UPDATE `card` SET `card_location` = 'stack' WHERE `card_id` = $cardId");

        $this->bga->notify->all("buildPatent", clienttranslate('${player_name} builds ${patent_name} onto their rocket'), [
            'player_id'   => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
            'card_id'     => $cardId,
            'patent_name' => $patent['name'],
            'i18n'        => ['patent_name'],
            'aqua'        => $this->game->getAqua($activePlayerId),
        ]);

        return PlayerTurn::class; // free action — keep the turn
    }

    /* -------------------- physical operations (end the turn) ------------- */

    #[PossibleAction]
    public function actMove(string $destination, int $activePlayerId)
    {
        $cost = $this->game->getMoveCost($activePlayerId, $destination);
        if ($cost === null) {
            throw new UserException(clienttranslate("That destination is not reachable from your current location."));
        }
        if ($this->game->getTotalThrust($activePlayerId) <= 0) {
            throw new UserException(clienttranslate("Your rocket has no thruster."));
        }
        if ($cost > $this->game->getAqua($activePlayerId)) {
            throw new UserException(clienttranslate("You do not have enough aqua for this burn."));
        }

        $this->game->incAqua($activePlayerId, -$cost);
        Game::DbQuery("UPDATE `player` SET `player_site` = '" . addslashes($destination) . "' WHERE `player_id` = $activePlayerId");

        $name = $destination === Material::EARTH
            ? clienttranslate('Earth')
            : Material::sites()[(int) $destination]['name'];

        $this->bga->notify->all("moveRocket", clienttranslate('${player_name} burns to ${dest_name} (${cost} aqua)'), [
            'player_id'   => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
            'destination' => $destination,
            'dest_name'   => $name,
            'i18n'        => ['dest_name'],
            'cost'        => $cost,
            'aqua'        => $this->game->getAqua($activePlayerId),
        ]);

        return NextPlayer::class;
    }

    #[PossibleAction]
    public function actProspect(int $activePlayerId)
    {
        $site = (string) $this->game->getUniqueValueFromDB(
            "SELECT `player_site` FROM `player` WHERE `player_id` = $activePlayerId"
        );
        if (!$this->canProspect($activePlayerId, $site)) {
            throw new UserException(clienttranslate("You cannot prospect here."));
        }

        $siteId = (int) $site;
        $siteRow = $this->game->getNonEmptyObjectFromDB(
            "SELECT `site_value` AS `value`, `site_vp` AS `vp`, `site_name` AS `name` FROM `site` WHERE `site_id` = $siteId"
        );

        $roll = bga_rand(1, 6);
        $bonus = $this->game->getProspectBonus($activePlayerId);
        $total = $roll + $bonus;
        $success = $total >= (int) $siteRow['value'];

        $this->bga->playerStats->inc('prospect_attempts', 1, $activePlayerId);

        if ($success) {
            Game::DbQuery("UPDATE `site` SET `owner` = $activePlayerId, `factory` = 1 WHERE `site_id` = $siteId");
            $this->bga->playerScore->inc($activePlayerId, (int) $siteRow['vp']);
            $this->bga->playerStats->inc('factories_built', 1, $activePlayerId);

            $this->bga->notify->all("prospect", clienttranslate('${player_name} rolls ${roll}+${bonus}=${total} and builds a factory on ${site_name} (+${vp} VP)'), [
                'player_id'   => $activePlayerId,
                'player_name' => $this->game->getPlayerNameById($activePlayerId),
                'site_id'     => $siteId,
                'site_name'   => $siteRow['name'],
                'i18n'        => ['site_name'],
                'roll'        => $roll,
                'bonus'       => $bonus,
                'total'       => $total,
                'vp'          => (int) $siteRow['vp'],
                'success'     => true,
            ]);
        } else {
            $this->bga->notify->all("prospect", clienttranslate('${player_name} rolls ${roll}+${bonus}=${total} and fails to prospect ${site_name}'), [
                'player_id'   => $activePlayerId,
                'player_name' => $this->game->getPlayerNameById($activePlayerId),
                'site_id'     => $siteId,
                'site_name'   => $siteRow['name'],
                'i18n'        => ['site_name'],
                'roll'        => $roll,
                'bonus'       => $bonus,
                'total'       => $total,
                'success'     => false,
            ]);
        }

        return NextPlayer::class;
    }

    #[PossibleAction]
    public function actColonize(int $activePlayerId)
    {
        $site = (string) $this->game->getUniqueValueFromDB(
            "SELECT `player_site` FROM `player` WHERE `player_id` = $activePlayerId"
        );
        if (!$this->game->isModuleOn(Material::OPT_MODULE2) || !$this->canColonize($activePlayerId, $site)) {
            throw new UserException(clienttranslate("You cannot found a colony here."));
        }

        $cost = 4;
        $siteId = (int) $site;
        $siteRow = $this->game->getNonEmptyObjectFromDB("SELECT `site_name` AS `name` FROM `site` WHERE `site_id` = $siteId");

        $this->game->incAqua($activePlayerId, -$cost);
        Game::DbQuery("UPDATE `site` SET `bernal` = 1 WHERE `site_id` = $siteId");
        Game::DbQuery("UPDATE `player` SET `player_colonists` = `player_colonists` + 1 WHERE `player_id` = $activePlayerId");
        $this->bga->playerScore->inc($activePlayerId, 3);
        $this->bga->playerStats->inc('colonies_built', 1, $activePlayerId);

        $this->bga->notify->all("colonize", clienttranslate('${player_name} founds a Bernal colony on ${site_name} (+3 VP, +1 colonist)'), [
            'player_id'   => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
            'site_id'     => $siteId,
            'site_name'   => $siteRow['name'],
            'i18n'        => ['site_name'],
            'aqua'        => $this->game->getAqua($activePlayerId),
        ]);

        return NextPlayer::class;
    }

    #[PossibleAction]
    public function actAttack(int $targetPlayerId, int $activePlayerId)
    {
        $site = (string) $this->game->getUniqueValueFromDB(
            "SELECT `player_site` FROM `player` WHERE `player_id` = $activePlayerId"
        );
        $targets = $this->attackTargets($activePlayerId, $site);
        if (!$this->game->isModuleOn(Material::OPT_MODULE3) || !in_array($targetPlayerId, $targets, true)) {
            throw new UserException(clienttranslate("There is no valid target to attack here."));
        }

        $siteId = (int) $site;
        $siteRow = $this->game->getNonEmptyObjectFromDB("SELECT `site_name` AS `name` FROM `site` WHERE `site_id` = $siteId");

        $attackRoll = bga_rand(1, 6) + $this->game->getProspectBonus($activePlayerId);
        $defenseRoll = bga_rand(1, 6);
        $won = $attackRoll > $defenseRoll;

        if ($won) {
            // Capture the factory; a colony is razed back to a plain factory.
            Game::DbQuery("UPDATE `site` SET `owner` = $activePlayerId, `bernal` = 0 WHERE `site_id` = $siteId");
            $this->bga->playerScore->inc($activePlayerId, 2);
            $this->bga->playerStats->inc('attacks_won', 1, $activePlayerId);

            $this->bga->notify->all("attack", clienttranslate('${player_name} attacks ${defender_name} on ${site_name} (${att} vs ${def}) and captures the factory (+2 VP)'), [
                'player_id'     => $activePlayerId,
                'player_name'   => $this->game->getPlayerNameById($activePlayerId),
                'defender_name' => $this->game->getPlayerNameById($targetPlayerId),
                'site_id'       => $siteId,
                'site_name'     => $siteRow['name'],
                'i18n'          => ['site_name'],
                'att'           => $attackRoll,
                'def'           => $defenseRoll,
                'success'       => true,
            ]);
        } else {
            $this->game->incAqua($activePlayerId, -2);
            $this->bga->notify->all("attack", clienttranslate('${player_name} attacks ${defender_name} on ${site_name} (${att} vs ${def}) but is repelled (-2 aqua)'), [
                'player_id'     => $activePlayerId,
                'player_name'   => $this->game->getPlayerNameById($activePlayerId),
                'defender_name' => $this->game->getPlayerNameById($targetPlayerId),
                'site_id'       => $siteId,
                'site_name'     => $siteRow['name'],
                'i18n'          => ['site_name'],
                'att'           => $attackRoll,
                'def'           => $defenseRoll,
                'success'       => false,
                'aqua'          => $this->game->getAqua($activePlayerId),
            ]);
        }

        return NextPlayer::class;
    }

    #[PossibleAction]
    public function actClaimFuture(int $futureId, int $activePlayerId)
    {
        $future = $this->game->getObjectFromDB(
            "SELECT `future_id` AS `id`, `future_name` AS `name`, `future_vp` AS `vp`, `cond`, `owner` FROM `future` WHERE `future_id` = $futureId"
        );
        if (!$future || (int) $future['owner'] != 0 || !$this->game->futureMet($future['cond'], $activePlayerId)) {
            throw new UserException(clienttranslate("You cannot claim this Future."));
        }

        Game::DbQuery("UPDATE `future` SET `owner` = $activePlayerId WHERE `future_id` = $futureId");
        $this->bga->playerScore->inc($activePlayerId, (int) $future['vp']);

        $this->bga->notify->all("claimFuture", clienttranslate('${player_name} claims the Future "${future_name}" (+${vp} VP)'), [
            'player_id'   => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
            'future_id'   => $futureId,
            'future_name' => $future['name'],
            'i18n'        => ['future_name'],
            'vp'          => (int) $future['vp'],
        ]);

        return NextPlayer::class;
    }

    #[PossibleAction]
    public function actPass(int $activePlayerId)
    {
        $this->bga->notify->all("pass", clienttranslate('${player_name} ends their turn'), [
            'player_id'   => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
        ]);
        return NextPlayer::class;
    }

    /* -------------------- helpers / validation --------------------------- */

    private function getCard(int $cardId, string $location, ?int $owner = null): array
    {
        $card = $this->game->getObjectFromDB(
            "SELECT `card_id` AS `id`, `card_type_arg` AS `patent`, `card_location` AS `location`, `card_location_arg` AS `owner`
             FROM `card` WHERE `card_id` = $cardId"
        );
        if (!$card || $card['location'] != $location || ($owner !== null && (int) $card['owner'] != $owner)) {
            throw new UserException(clienttranslate("That patent is not available."));
        }
        return $card;
    }

    private function canProspect(int $playerId, string $site): bool
    {
        if ($site === Material::EARTH) {
            return false;
        }
        if (!$this->game->hasRobonaut($playerId)) {
            return false;
        }
        $owner = (int) $this->game->getUniqueValueFromDB("SELECT `owner` FROM `site` WHERE `site_id` = " . (int) $site);
        return $owner == 0;
    }

    private function canColonize(int $playerId, string $site): bool
    {
        if ($site === Material::EARTH || $this->game->getAqua($playerId) < 4) {
            return false;
        }
        $row = $this->game->getObjectFromDB(
            "SELECT `owner`, `bernal` FROM `site` WHERE `site_id` = " . (int) $site
        );
        return $row && (int) $row['owner'] == $playerId && (int) $row['bernal'] == 0;
    }

    private function attackTargets(int $playerId, string $site): array
    {
        if ($site === Material::EARTH || !$this->game->hasRobonaut($playerId)) {
            return [];
        }
        $owner = (int) $this->game->getUniqueValueFromDB(
            "SELECT `owner` FROM `site` WHERE `site_id` = " . (int) $site . " AND `factory` = 1"
        );
        return ($owner != 0 && $owner != $playerId) ? [$owner] : [];
    }

    private function claimableFutures(int $playerId): array
    {
        $out = [];
        foreach ($this->game->getCollectionFromDB(
            "SELECT `future_id` AS `id`, `cond` FROM `future` WHERE `owner` = 0"
        ) as $f) {
            if ($this->game->futureMet($f['cond'], $playerId)) {
                $out[] = (int) $f['id'];
            }
        }
        return $out;
    }

    function zombie(int $playerId)
    {
        // A disconnected player simply ends their turn.
        return $this->actPass($playerId);
    }
}
