<?php

declare(strict_types=1);

namespace Bga\Games\HighFrontier4\States;

use Bga\GameFramework\StateType;
use Bga\Games\HighFrontier4\Game;

/**
 * Passes control to the next faction. Once every faction has taken a turn the
 * round is complete and we move on to Upkeep.
 */
class NextPlayer extends \Bga\GameFramework\States\GameState
{
    function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: 20,
            type: StateType::GAME,
            updateGameProgression: true,
        );
    }

    function onEnteringState(int $activePlayerId)
    {
        $this->game->giveExtraTime($activePlayerId);
        $this->game->activeNextPlayer();

        $taken = $this->game->globals->inc('turnsThisRound', 1);
        $playerCount = (int) $this->game->getUniqueValueFromDB("SELECT COUNT(*) FROM `player`");

        if ($taken >= $playerCount) {
            $this->game->globals->set('turnsThisRound', 0);
            return Upkeep::class;
        }

        return PlayerTurn::class;
    }
}
