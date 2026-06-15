<?php

declare(strict_types=1);

namespace Bga\Games\DramaPukul7\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\DramaPukul7\Game;

/**
 * Start of a player's turn: reset round flags, collect income from assets and
 * draw a fresh drama card. Then hand control to the player.
 */
class StartTurn extends GameState
{
    function __construct(
        protected Game $game,
    ) {
        parent::__construct($game,
            id: 2,
            type: StateType::GAME,
            updateGameProgression: true,
        );
    }

    public function onEnteringState(int $activePlayerId)
    {
        // Safety: a knocked-out star never gets a turn.
        $eliminated = (int) Game::getUniqueValueFromDB("SELECT `player_eliminated` FROM `player` WHERE `player_id` = $activePlayerId");
        if ($eliminated === 1) {
            return NextPlayer::class;
        }

        $this->game->incStat(1, "turns_number");

        // Reset the once-per-round defences and the per-turn purchase limit.
        Game::DbQuery("UPDATE `player` SET `player_guard_used` = 0, `player_bought` = 0 WHERE `player_id` = $activePlayerId");

        // Income: a base of 1 money plus whatever the owned assets generate.
        $income = 1;
        $assets = $this->game->getCollectionFromDB(
            "SELECT `card_id`, `card_type` AS `type` FROM `card` WHERE `card_location` = 'asset' AND `card_location_arg` = $activePlayerId"
        );
        foreach ($assets as $asset) {
            $def = Game::$CARD_DEFS[$asset["type"]] ?? [];
            $income += $def["income"] ?? 0;
        }

        $newWang = $this->game->getWang($activePlayerId) + $income;
        Game::DbQuery("UPDATE `player` SET `player_wang` = $newWang WHERE `player_id` = $activePlayerId");
        $this->bga->notify->all("income", clienttranslate('${player_name} earns ${amount} million (now ${wang})'), [
            "player_id" => $activePlayerId,
            "player_name" => $this->game->getPlayerNameById($activePlayerId),
            "amount" => $income,
            "wang" => $newWang,
        ]);

        // Draw one drama card for the turn.
        $this->game->drawBlue($activePlayerId, 1);

        return PlayerTurn::class;
    }
}
