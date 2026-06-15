<?php

declare(strict_types=1);

namespace Bga\Games\HighFrontier4\States;

use Bga\GameFramework\StateType;
use Bga\Games\HighFrontier4\Game;
use Bga\Games\HighFrontier4\Material;

/**
 * End-of-round upkeep: pay income (base + factories + colonies + refineries),
 * refill the auction row, advance the round counter and check for game end.
 */
class Upkeep extends \Bga\GameFramework\States\GameState
{
    function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: 30,
            type: StateType::GAME,
        );
    }

    function onEnteringState()
    {
        $players = $this->game->getObjectListFromDB("SELECT `player_id` FROM `player`", true);

        foreach ($players as $playerId) {
            $playerId = (int) $playerId;

            $base = 2;
            $factories = (int) $this->game->getUniqueValueFromDB(
                "SELECT COUNT(*) FROM `site` WHERE `owner` = $playerId AND `factory` = 1"
            );
            $colonies = (int) $this->game->getUniqueValueFromDB(
                "SELECT COUNT(*) FROM `site` WHERE `owner` = $playerId AND `bernal` = 1"
            );

            // Income from patents (refineries / generators / freighters).
            $patentIncome = 0;
            foreach ($this->game->getStackPatents($playerId) as $p) {
                $patentIncome += $p['income'];
            }

            $income = $base + $factories + (2 * $colonies) + $patentIncome;
            $newAqua = $this->game->incAqua($playerId, $income);

            $this->bga->notify->all("income", clienttranslate('${player_name} collects ${income} aqua (now ${aqua})'), [
                'player_id'   => $playerId,
                'player_name' => $this->game->getPlayerNameById($playerId),
                'income'      => $income,
                'aqua'        => $newAqua,
            ]);
        }

        // Refresh the patent auction.
        $this->game->refillAuction();
        $this->bga->notify->all("refillAuction", '', [
            'cards' => $this->game->getCollectionFromDB(
                "SELECT `card_id` AS `id`, `card_type` AS `type`, `card_type_arg` AS `patent`,
                        `card_location` AS `location`, `card_location_arg` AS `owner`
                 FROM `card` WHERE `card_location` = 'auction'"
            ),
        ]);

        // Advance the round.
        $round = $this->game->globals->inc('round', 1);
        $this->bga->tableStats->set('rounds_number', $round - 1);

        $this->bga->notify->all("newRound", clienttranslate('— Round ${round} of ${max} —'), [
            'round' => $round,
            'max'   => $this->game->getMaxRounds(),
        ]);

        if ($round > $this->game->getMaxRounds()) {
            return EndScore::class;
        }

        return PlayerTurn::class;
    }
}
