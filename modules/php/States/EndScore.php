<?php

declare(strict_types=1);

namespace Bga\Games\DramaPukul7\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\DramaPukul7\Game;

const ST_END_GAME = 99;

/**
 * The show is over. The last surviving star is crowned the main character and
 * receives the top ranking; eliminated stars keep the rank set when they left.
 */
class EndScore extends GameState
{
    function __construct(
        protected Game $game,
    ) {
        parent::__construct($game,
            id: 98,
            type: StateType::GAME,
        );
    }

    public function onEnteringState()
    {
        $totalPlayers = (int) Game::getUniqueValueFromDB("SELECT COUNT(*) FROM `player`");
        $survivors = $this->game->getAlivePlayerIds();

        // The single survivor outranks everyone (eliminated stars scored 0..n-2).
        foreach ($survivors as $playerId) {
            $this->bga->playerScore->set($playerId, $totalPlayers - 1);
            $this->bga->notify->all("crowned", clienttranslate('${player_name} is the sole Main Character and wins the show!'), [
                "player_id" => $playerId,
                "player_name" => $this->game->getPlayerNameById($playerId),
            ]);
        }

        return ST_END_GAME;
    }
}
