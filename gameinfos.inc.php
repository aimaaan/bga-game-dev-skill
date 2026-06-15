<?php

/*
 * From this file, you can edit the various meta-information of your game.
 *
 * Once you modified the file, don't forget to click on "Reload game informations" from the Control Panel in order in can be taken into account.
 *
 * See documentation about this file here:
 * http://en.doc.boardgamearena.com/Game_meta-information:_gameinfos.inc.php
*/

$gameinfos = [
    // Name of the game in English (will serve as the basis for translation)
    'game_name' => "DramaPukul7",

    // Game publisher (use empty string if there is no publisher)
    'publisher' => 'No Name Games',

    // Url of game publisher website
    'publisher_website' => 'https://nonamegames.org/',

    // Board Game Geek ID of the publisher
    'publisher_bgg_id' => 0,

    // Board game geek ID of the game
    'bgg_id' => 284094,

    // Players configuration that can be played (ex: 2 to 6 players)
    'players' => [2, 3, 4, 5, 6],

    // Suggest players to play with this number of players. Must be null if there is no such advice, or if there is only one possible player configuration.
    'suggest_player_number' => 4,

    // Discourage players to play with these numbers of players. Must be null if there is no such advice.
    'not_recommend_player_number' => null,

    // Estimated game duration, in minutes (used only for the launch, afterward the real duration is computed)
    'estimated_duration' => 25,

    // Time in second add to a player when "giveExtraTime" is called (speed profile = fast)
    'fast_additional_time' => 30,

    // Time in second add to a player when "giveExtraTime" is called (speed profile = medium)
    'medium_additional_time' => 40,

    // Time in second add to a player when "giveExtraTime" is called (speed profile = slow)
    'slow_additional_time' => 50,

    // Tie breaker: when players are eliminated, they are ranked by how long they survived.
    'tie_breaker_description' => "",

    // In Drama Pukul 7 there is a single winner (the last star standing); the rest are not ranked between them.
    'losers_not_ranked' => false,

    // Allow to rank solo games for games where it's the only available mode.
    'solo_mode_ranked' => false,

    // Is this game cooperative (all players wins together or loose together)
    'is_coop' => 0,

    // Language dependency. Card meanings are conveyed via icons + names, so no shared-language requirement.
    'language_dependency' => false,

    // Colors attributed to players
    'player_colors' => ['ff0000', '008000', '0000ff', 'ffa500', 'e94190', '982fff', '72c3b1', 'f07f16', 'bdd002', '7b7b7b', '000000', 'ffffff'],

    // Favorite colors support
    'favorite_colors_support' => true,

    // When doing a rematch, the player order is swapped using a "rotation" so the starting player is not the same
    'disable_player_order_swap_on_rematch' => false,

    // Game interface width range (pixels)
    'game_interface_width' => [
        'min' => 740,
    ],

    // Trigger an exception when PHP detect warnings.
    'exception_on_warning' => true,
];
