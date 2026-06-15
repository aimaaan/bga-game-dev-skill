<?php

declare(strict_types=1);

namespace Bga\Games\DramaPukul7\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\DramaPukul7\Game;

/**
 * The active player's turn. They may play drama cards from hand and buy at most
 * one asset, then end their turn.
 */
class PlayerTurn extends GameState
{
    function __construct(
        protected Game $game,
    ) {
        parent::__construct($game,
            id: 10,
            type: StateType::ACTIVE_PLAYER,
        );
    }

    public function getArgs(): array
    {
        $activePlayerId = (int) $this->game->getActivePlayerId();

        // Rivals still in the show are the legal attack targets.
        $targets = array_values(array_filter(
            $this->game->getAlivePlayerIds(),
            fn($id) => $id !== $activePlayerId
        ));

        return [
            "possibleTargets" => $targets,
            "canBuy" => (int) Game::getUniqueValueFromDB("SELECT `player_bought` FROM `player` WHERE `player_id` = $activePlayerId") === 0,
            "_no_notify" => true,
        ];
    }

    #[PossibleAction]
    public function actPlayCard(int $cardId, ?int $targetId, int $activePlayerId)
    {
        $card = $this->getOwnedHandCard($cardId, $activePlayerId);
        $def = Game::$CARD_DEFS[$card["type"]];
        $type = $card["type"];

        // The card is spent regardless of effect.
        Game::DbQuery("UPDATE `card` SET `card_location` = 'discard', `card_location_arg` = 0 WHERE `card_id` = $cardId");
        $this->bga->notify->all("cardPlayed", clienttranslate('${player_name} plays ${card_name}'), [
            "player_id" => $activePlayerId,
            "player_name" => $this->game->getPlayerNameById($activePlayerId),
            "card" => ["id" => $cardId, "type" => $type],
            "card_name" => $def["name"],
            "i18n" => ["card_name"],
        ]);

        switch ($def["target"]) {
            case "opponent":
                $this->validateTarget($targetId, $activePlayerId);
                $damage = $def["damage"];
                if (in_array($type, ["kutuk", "tampar"], true) && $this->game->ownsAsset($activePlayerId, "viral")) {
                    $damage += 1; // Posting Viral makes condemnations hit harder.
                }
                $this->game->dealDamage($activePlayerId, $targetId, $damage);
                break;

            case "all":
                $isSlander = ($type === "fitnah");
                foreach ($this->game->getAlivePlayerIds() as $pid) {
                    if ($pid !== $activePlayerId) {
                        $this->game->dealDamage($activePlayerId, $pid, $def["damage"], $isSlander);
                    }
                }
                break;

            case "self":
                if (isset($def["heal"])) {
                    $this->game->healSelf($activePlayerId, $def["heal"]);
                } elseif ($type === "pengsan") {
                    Game::DbQuery("UPDATE `player` SET `player_shield` = `player_shield` + 1 WHERE `player_id` = $activePlayerId");
                    $shield = (int) Game::getUniqueValueFromDB("SELECT `player_shield` FROM `player` WHERE `player_id` = $activePlayerId");
                    $this->bga->notify->all("shieldGained", clienttranslate('${player_name} faints and gains a shield'), [
                        "player_id" => $activePlayerId,
                        "player_name" => $this->game->getPlayerNameById($activePlayerId),
                        "shield" => $shield,
                    ]);
                } elseif (isset($def["draw"])) {
                    $this->game->drawBlue($activePlayerId, $def["draw"]);
                }
                break;
        }

        return $this->continueOrEnd();
    }

    #[PossibleAction]
    public function actBuyAsset(int $cardId, int $activePlayerId)
    {
        if ((int) Game::getUniqueValueFromDB("SELECT `player_bought` FROM `player` WHERE `player_id` = $activePlayerId") !== 0) {
            throw new UserException(clienttranslate("You can only buy one asset per turn."));
        }

        $card = $this->game->getObjectFromDB(
            "SELECT `card_id` AS `id`, `card_type` AS `type`, `card_location` AS `loc`, `card_location_arg` AS `slot` FROM `card` WHERE `card_id` = $cardId"
        );
        if ($card === null || $card["loc"] !== "market") {
            throw new UserException(clienttranslate("That asset is not available."));
        }

        $def = Game::$CARD_DEFS[$card["type"]];
        $cost = $def["cost"];
        $wang = $this->game->getWang($activePlayerId);
        if ($wang < $cost) {
            throw new UserException(clienttranslate("You cannot afford that asset."));
        }

        $newWang = $wang - $cost;
        $slot = (int) $card["slot"];
        Game::DbQuery("UPDATE `player` SET `player_wang` = $newWang, `player_bought` = 1 WHERE `player_id` = $activePlayerId");
        Game::DbQuery("UPDATE `card` SET `card_location` = 'asset', `card_location_arg` = $activePlayerId WHERE `card_id` = $cardId");
        $this->game->incStat(1, "assets_bought", $activePlayerId);

        $this->bga->notify->all("assetBought", clienttranslate('${player_name} buys ${card_name} for ${cost} million'), [
            "player_id" => $activePlayerId,
            "player_name" => $this->game->getPlayerNameById($activePlayerId),
            "card" => ["id" => $cardId, "type" => $card["type"]],
            "card_name" => $def["name"],
            "i18n" => ["card_name"],
            "cost" => $cost,
            "wang" => $newWang,
            "slot" => $slot,
        ]);

        // Bring out the next asset.
        $this->game->refillMarketSlot($slot);

        return PlayerTurn::class;
    }

    #[PossibleAction]
    public function actEndTurn(int $activePlayerId)
    {
        return NextPlayer::class;
    }

    /* ----------------------------------------------------------------------- */

    private function getOwnedHandCard(int $cardId, int $activePlayerId): array
    {
        $card = $this->game->getObjectFromDB(
            "SELECT `card_id` AS `id`, `card_type` AS `type`, `card_location` AS `loc`, `card_location_arg` AS `owner` FROM `card` WHERE `card_id` = $cardId"
        );
        if ($card === null || $card["loc"] !== "hand" || (int) $card["owner"] !== $activePlayerId) {
            throw new UserException(clienttranslate("That card is not in your hand."));
        }
        return $card;
    }

    private function validateTarget(?int $targetId, int $activePlayerId): void
    {
        if ($targetId === null || $targetId === $activePlayerId || !in_array($targetId, $this->game->getAlivePlayerIds(), true)) {
            throw new UserException(clienttranslate("You must choose a valid rival to target."));
        }
    }

    /** Stay in the turn unless the attack just ended the show. */
    private function continueOrEnd()
    {
        if (count($this->game->getAlivePlayerIds()) <= 1) {
            return NextPlayer::class;
        }
        return PlayerTurn::class;
    }

    function zombie(int $playerId)
    {
        // A disconnected star throws one random condemnation, then ends the turn.
        $attackCards = $this->game->getCollectionFromDB(
            "SELECT `card_id` AS `id`, `card_type` AS `type` FROM `card`
             WHERE `card_location` = 'hand' AND `card_location_arg` = $playerId AND `card_type` IN ('kutuk', 'tampar')"
        );
        $targets = array_values(array_filter(
            $this->game->getAlivePlayerIds(),
            fn($id) => $id !== $playerId
        ));

        if (!empty($attackCards) && !empty($targets)) {
            $card = $attackCards[array_rand($attackCards)];
            $target = $targets[array_rand($targets)];
            // Resolve the attack for its side effects, then always end the zombie's turn.
            $this->actPlayCard((int) $card["id"], (int) $target, $playerId);
        }

        return NextPlayer::class;
    }
}
