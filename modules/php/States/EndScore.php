<?php

declare(strict_types=1);

namespace Bga\Games\HighFrontier4\States;

use Bga\GameFramework\StateType;
use Bga\Games\HighFrontier4\Game;

const ST_END_GAME = 99;

/**
 * Final scoring: colonist bonus and aqua tie-breaker, then end the game.
 * The faction with the most victory points wins.
 */
class EndScore extends \Bga\GameFramework\States\GameState
{
    function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: 90,
            type: StateType::GAME,
        );
    }

    public function onEnteringState()
    {
        $this->game->applyFinalScoring();
        return ST_END_GAME;
    }
}
