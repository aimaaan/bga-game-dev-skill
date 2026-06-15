<?php

declare(strict_types=1);

/**
 * High Frontier 4 — Static game material.
 *
 * Faithful (but deliberately tractable) abstraction of the solar-system map,
 * the patent decks and the Futures used by the core game and Modules 1-3.
 *
 * All data lives here so that the rules logic in Game.php / States stays
 * focused on flow. Spectral types follow the boardgame:
 *   C = Carbonaceous, S = Silicaceous, M = Metallic, V = Volatile, D = Dwarf/primitive.
 */

namespace Bga\Games\HighFrontier4;

class Material
{
    // Game option ids (must match gameoptions.json).
    public const OPT_MODULE1 = 100; // Terawatt (Freighters, GW Thrusters, Futures)
    public const OPT_MODULE2 = 101; // Colonization (Bernals, Colonists)
    public const OPT_MODULE3 = 102; // Conflict (War of Independence)
    public const OPT_LENGTH   = 110; // Game length

    public const EARTH = 'earth';

    /** Starting aqua (water = fuel + currency) for every faction. */
    public const STARTING_AQUA = 8;

    /** Number of patents offered face up in the auction row. */
    public const AUCTION_SIZE = 5;

    /**
     * Solar-system sites the players can prospect.
     *
     * value  = target for a 1d6 prospect roll (roll + robonaut bonus >= value succeeds)
     * vp     = victory points awarded when the site is claimed
     * x / y  = layout position on the map (percent of the board)
     */
    public static function sites(): array
    {
        return [
            1  => ['name' => 'Luna',     'spectral' => 'S', 'value' => 2, 'vp' => 1, 'x' => 30, 'y' => 50],
            2  => ['name' => 'Apophis',  'spectral' => 'C', 'value' => 2, 'vp' => 1, 'x' => 26, 'y' => 78],
            3  => ['name' => 'Venus',    'spectral' => 'D', 'value' => 5, 'vp' => 3, 'x' => 18, 'y' => 28],
            4  => ['name' => 'Mercury',  'spectral' => 'M', 'value' => 5, 'vp' => 3, 'x' => 8,  'y' => 50],
            5  => ['name' => 'Mars',     'spectral' => 'S', 'value' => 4, 'vp' => 2, 'x' => 50, 'y' => 32],
            6  => ['name' => 'Phobos',   'spectral' => 'C', 'value' => 3, 'vp' => 1, 'x' => 58, 'y' => 22],
            7  => ['name' => 'Vesta',    'spectral' => 'S', 'value' => 3, 'vp' => 2, 'x' => 48, 'y' => 70],
            8  => ['name' => 'Ceres',    'spectral' => 'V', 'value' => 3, 'vp' => 2, 'x' => 62, 'y' => 52],
            9  => ['name' => 'Pallas',   'spectral' => 'C', 'value' => 4, 'vp' => 2, 'x' => 60, 'y' => 80],
            10 => ['name' => 'Psyche',   'spectral' => 'M', 'value' => 5, 'vp' => 3, 'x' => 74, 'y' => 68],
            11 => ['name' => 'Hektor',   'spectral' => 'D', 'value' => 4, 'vp' => 2, 'x' => 80, 'y' => 40],
            12 => ['name' => 'Europa',   'spectral' => 'V', 'value' => 5, 'vp' => 3, 'x' => 90, 'y' => 26],
            13 => ['name' => 'Titan',    'spectral' => 'V', 'value' => 6, 'vp' => 4, 'x' => 92, 'y' => 60],
        ];
    }

    /**
     * Hohmann/Lagrange transfer network. Each edge has a base delta-v "burn"
     * cost in aqua. EARTH is the launch hub (id 0 conceptually).
     *
     * Format: [from, to, burn]. EARTH is referenced by the constant.
     */
    public static function edges(): array
    {
        return [
            [self::EARTH, 1, 1],  // Earth - Luna
            [self::EARTH, 2, 1],  // Earth - Apophis
            [self::EARTH, 3, 2],  // Earth - Venus
            [self::EARTH, 5, 3],  // Earth - Mars
            [3, 4, 2],            // Venus - Mercury
            [self::EARTH, 4, 4],  // Earth - Mercury
            [1, 5, 2],            // Luna - Mars
            [5, 6, 1],            // Mars - Phobos
            [5, 8, 2],            // Mars - Ceres
            [2, 7, 2],            // Apophis - Vesta
            [7, 8, 1],            // Vesta - Ceres
            [7, 9, 1],            // Vesta - Pallas
            [9, 10, 1],           // Pallas - Psyche
            [8, 10, 2],           // Ceres - Psyche
            [8, 11, 3],           // Ceres - Hektor
            [11, 12, 2],          // Hektor - Europa
            [12, 13, 2],          // Europa - Titan
            [10, 11, 2],          // Psyche - Hektor
        ];
    }

    /** Adjacency map: location => [ [neighbour, burn], ... ]. */
    public static function adjacency(): array
    {
        $adj = [];
        foreach (self::edges() as [$a, $b, $cost]) {
            $adj[$a][] = [$b, $cost];
            $adj[$b][] = [$a, $cost];
        }
        return $adj;
    }

    /**
     * Patent decks.
     *
     * type     = deck the patent belongs to (drives its effect)
     * mass     = aqua cost to build the patent onto your rocket stack
     * buy      = aqua cost to acquire the patent from the auction row
     * thrust   = thrust contribution (thrusters / reactors / gwthrusters)
     * income   = extra aqua gained each upkeep (refineries / generators / freighters)
     * prospect = bonus added to prospect die rolls (robonauts)
     * module   = 0 for the core game, 1 for Module 1 (Terawatt)
     * count    = number of copies in the deck
     */
    public static function patents(): array
    {
        return [
            // --- Core thrusters ---
            1  => ['type' => 'thruster', 'name' => 'Chemical Rocket', 'mass' => 1, 'buy' => 2, 'thrust' => 1, 'income' => 0, 'prospect' => 0, 'module' => 0, 'count' => 4],
            2  => ['type' => 'thruster', 'name' => 'Ion Drive',       'mass' => 2, 'buy' => 3, 'thrust' => 2, 'income' => 0, 'prospect' => 0, 'module' => 0, 'count' => 3],
            3  => ['type' => 'thruster', 'name' => 'VASIMR',          'mass' => 3, 'buy' => 4, 'thrust' => 3, 'income' => 0, 'prospect' => 0, 'module' => 0, 'count' => 2],

            // --- Core robonauts (needed to prospect / colonize / attack) ---
            4  => ['type' => 'robonaut', 'name' => 'Miner Bot',       'mass' => 2, 'buy' => 3, 'thrust' => 0, 'income' => 0, 'prospect' => 1, 'module' => 0, 'count' => 3],
            5  => ['type' => 'robonaut', 'name' => 'Prospector',      'mass' => 2, 'buy' => 4, 'thrust' => 0, 'income' => 0, 'prospect' => 2, 'module' => 0, 'count' => 2],

            // --- Core refineries / generators (income) ---
            6  => ['type' => 'refinery',  'name' => 'Electrolysis Refinery', 'mass' => 2, 'buy' => 3, 'thrust' => 0, 'income' => 1, 'prospect' => 0, 'module' => 0, 'count' => 3],
            7  => ['type' => 'generator', 'name' => 'Solar Array',           'mass' => 1, 'buy' => 2, 'thrust' => 0, 'income' => 1, 'prospect' => 0, 'module' => 0, 'count' => 3],

            // --- Core reactors / radiators (support) ---
            8  => ['type' => 'reactor',  'name' => 'Fission Reactor', 'mass' => 3, 'buy' => 4, 'thrust' => 1, 'income' => 1, 'prospect' => 0, 'module' => 0, 'count' => 2],
            9  => ['type' => 'radiator', 'name' => 'Heat Radiator',   'mass' => 1, 'buy' => 2, 'thrust' => 0, 'income' => 0, 'prospect' => 0, 'module' => 0, 'count' => 2],

            // --- Module 1: Terawatt — GW thrusters & freighters ---
            20 => ['type' => 'gwthruster', 'name' => 'GW Mass Driver', 'mass' => 4, 'buy' => 6, 'thrust' => 4, 'income' => 0, 'prospect' => 0, 'module' => 1, 'count' => 2],
            21 => ['type' => 'gwthruster', 'name' => 'Bussard Ramjet', 'mass' => 5, 'buy' => 7, 'thrust' => 5, 'income' => 0, 'prospect' => 0, 'module' => 1, 'count' => 1],
            22 => ['type' => 'freighter',  'name' => 'Heavy Freighter', 'mass' => 3, 'buy' => 5, 'thrust' => 0, 'income' => 2, 'prospect' => 0, 'module' => 1, 'count' => 2],
            23 => ['type' => 'freighter',  'name' => 'Cargo Tug',       'mass' => 2, 'buy' => 4, 'thrust' => 0, 'income' => 1, 'prospect' => 0, 'module' => 1, 'count' => 2],
        ];
    }

    /**
     * Futures — mega-engineering goals worth victory points, available when
     * Module 1 or Module 2 is enabled.
     *
     * cond identifies the achievement condition, checked in Game::futureMet().
     */
    public static function futures(): array
    {
        return [
            1 => ['name' => 'Volatile Pioneer',  'vp' => 4, 'cond' => 'claim_spectral_V', 'module' => 1],
            2 => ['name' => 'Metal Baron',       'vp' => 4, 'cond' => 'claim_spectral_M', 'module' => 1],
            3 => ['name' => 'Industrial Magnate', 'vp' => 5, 'cond' => 'factories_3',     'module' => 1],
            4 => ['name' => 'Outer Reaches',     'vp' => 6, 'cond' => 'reach_outer',      'module' => 1],
            5 => ['name' => 'Colonial Power',    'vp' => 6, 'cond' => 'colonies_2',       'module' => 2],
        ];
    }

    /** CSS-friendly colour for each spectral type (used by the frontend too). */
    public static function spectralColors(): array
    {
        return ['C' => '#3d3d3d', 'S' => '#c0392b', 'M' => '#d4ac0d', 'V' => '#2471a3', 'D' => '#7d3c98'];
    }
}
