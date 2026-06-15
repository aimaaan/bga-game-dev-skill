# High Frontier 4 — Board Game Arena Implementation

A digital adaptation of **High Frontier 4 All** (Phil Eklund / ION Game Design) for
the Board Game Arena Studio platform, covering the core game plus **Modules 1, 2 and 3**.

Built with the [`bga-game-dev-skill`](https://github.com/krishnashed/bga-game-dev-skill)
using the modern 2025/2026 BGA patterns: PHP 8 namespaced **State Classes**,
PHP attributes for action routing, and an **ESM** JavaScript frontend with
promise-based notifications.

---

## 🚀 The game

Players are space agencies racing to industrialize and settle the solar system.
**Aqua** (water) is both fuel and currency. You buy **patents** (thrusters,
robonauts, refineries…), build them onto your rocket, **burn** along the
Hohmann/Lagrange transfer network, and **prospect** sites to plant factories.

### Modules implemented

| Module | Name | What it adds |
| ------ | ---- | ------------ |
| Core   | Race | Patent decks, the solar-system map, boosting, prospecting, factories, income & VP. |
| **1**  | **Terawatt** | GW-Thruster and Freighter patent decks **+ Futures** (special victory-point goals). |
| **2**  | **Colonization** | Upgrade factories into **Bernal colonies** for extra VP, income and **colonists**. |
| **3**  | **Conflict** | The **War of Independence**: attack and capture rival factories. |

Each module is a toggle in `gameoptions.json` (all on by default) and its rules are
isolated in the operation handlers so combinations work cleanly.

> _Note: **Module 0 — Politics** (the core-box political phase) is not part of this
> build, which focuses on Modules 1-3 as requested._

---

## 🎮 Turn flow

On your turn you may take any number of **preparation** operations (they keep your
turn going):

- **Buy patent** — take a patent from the auction row, paying its aqua cost.
- **Build** — mount a patent from your hand onto your rocket (pay its mass in aqua).

…then exactly **one physical operation**, which ends your turn:

- **Move rocket** — burn to an adjacent site; cost rises with rocket mass, falls with thrust.
- **Prospect** — roll 1d6 + robonaut bonus vs the site value to build a factory (needs a robonaut aboard).
- **Colonize** *(M2)* — turn one of your factories into a Bernal colony.
- **Attack** *(M3)* — fight for a rival factory on your site.
- **Claim Future** *(M1/M2)* — bank a completed goal for victory points.
- **End turn** — pass.

After every faction has acted, **Upkeep** pays income (base + factories + colonies +
refineries), refills the auction and advances the round. The game ends after the
configured number of rounds; most victory points wins (ties broken by remaining aqua).

---

## 📂 Project structure

```
modules/php/Game.php            Setup, getAllDatas, shared rules helpers
modules/php/Material.php        Static data: map, edges, patents, futures
modules/php/States/
    PlayerTurn.php              All operations (Buy/Build/Move/Prospect/Colonize/Attack/Future/Pass)
    NextPlayer.php              Turn rotation + round detection
    Upkeep.php                  Income, auction refill, round/end check
    EndScore.php                Final scoring
modules/js/Game.js             ESM frontend: map, cards, action buttons, notifications
highfrontier4.css              Board, map nodes, cards and feedback styling
dbmodel.sql                    card / site / future tables + player columns
gameoptions.json               Module toggles + game length
stats.json                     Per-player and table statistics
```

---

## 🔭 Scope & faithfulness

High Frontier 4 is one of the most intricate board games ever published. This
implementation is a **faithful, playable abstraction of its core engine and the
signature mechanic of each of Modules 1-3** — the operation loop, the aqua economy,
the transfer-network map, prospecting, colonies, conflict and Futures. The full
physical patent/site catalogue and the finer rules (thermal/radiator interactions,
the complete Future deck, glory tracks, etc.) are intentionally condensed so the
game is approachable on BGA; the data lives in `Material.php` and is straightforward
to extend toward the full component set.

---

## 📄 License

Released under the **Board Game Arena (BGA) License**. See `LICENCE_BGA`.

_“This code has been produced on the BGA studio platform for use on https://boardgamearena.com”_
