<?php

declare(strict_types=1);

namespace Bga\Games\DramaPukul7\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\DramaPukul7\Game;

/**
 * End-of-turn bookkeeping: enforce the hand limit, check whether only one star
 * remains, and otherwise pass play to the next surviving player.
 */
class NextPlayer extends GameState
{
    function __construct(
        protected Game $game,
    ) {
        parent::__construct($game,
            id: 90,
            type: StateType::GAME,
            updateGameProgression: true,
        );
    }

    function onEnteringState(int $activePlayerId)
    {
        // Enforce the hand limit on the star who just played (discard oldest first).
        $hand = array_keys($this->game->getCollectionFromDB(
            "SELECT `card_id` FROM `card` WHERE `card_location` = 'hand' AND `card_location_arg` = $activePlayerId ORDER BY `card_id` ASC"
        ));
        $excess = count($hand) - Game::HAND_LIMIT;
        if ($excess > 0) {
            $toDiscard = array_slice($hand, 0, $excess);
            Game::DbQuery("UPDATE `card` SET `card_location` = 'discard', `card_location_arg` = 0 WHERE `card_id` IN (" . implode(",", $toDiscard) . ")");
            $this->bga->notify->player($activePlayerId, "discardPrivate", "", ["card_ids" => array_map("intval", $toDiscard)]);
            $this->bga->notify->all("discardPublic", clienttranslate('${player_name} discards down to the hand limit'), [
                "player_id" => $activePlayerId,
                "player_name" => $this->game->getPlayerNameById($activePlayerId),
                "count" => $excess,
            ]);
        }

        // Last star standing wins the show.
        if (count($this->game->getAlivePlayerIds()) <= 1) {
            return EndScore::class;
        }

        $this->game->giveExtraTime($activePlayerId);
        $this->game->activeNextPlayer();

        return StartTurn::class;
    }
}
