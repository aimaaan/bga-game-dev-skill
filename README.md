# Drama Pukul 7 - Board Game Arena Implementation

A digital adaptation of **Drama Pukul 7**, the Malaysian "7 o'clock soap opera" party card game by [No Name Games](https://nonamegames.org/products/drama-pukul-7), built for the Board Game Arena (BGA) platform.

---

## 🚀 Overview

Every player is the star of a melodramatic Malay TV drama. The only way to become the **sole Main Character** is to publicly destroy everyone else's **Air Muka** (dignity / face value). Condemn your rivals, slander them, slap them, faint dramatically — whatever it takes to be the last star standing.

This project was built using **AI** and the [**bga-game-dev-skill**](https://github.com/krishnashed/bga-game-dev-skill) to demonstrate modern, automated development workflows for the BGA platform. It is a faithful-in-spirit, fully self-contained ruleset (the published game is a free-form party game with Malay-language cards).

### ✨ Key Features

- **Multiplayer:** 2 to 6 players, last-star-standing elimination.
- **Two decks:** blue "drama" action cards and green "asset" cards bought with money.
- **Tactical defence:** Pengsan shields, a Bodyguard, and a Peguam (lawyer) immune to slander.
- **Animated table:** heart-based Air Muka tracker with hit / heal / block flashes.

---

## 🎮 How to Play

Each player starts with **7 Air Muka**, **$2 million** and **4 drama cards**.

On your turn:

1. **Income** — gain $1 million (plus income from any assets you own).
2. **Draw** — draw one drama card.
3. **Act** — play any number of drama cards, and buy at most one asset, then **End turn**.

You are eliminated when your Air Muka reaches **0**. The last star with Air Muka left wins the show.

### Drama cards (blue)

| Card | Effect |
|------|--------|
| **Kutuk** (Condemn) | Remove 1 Air Muka from a rival |
| **Tampar** (Slap) | Remove 2 Air Muka from a rival |
| **Fitnah** (Slander) | Remove 1 Air Muka from *every* rival |
| **Menangis** (Cry) | Restore 2 of your own Air Muka |
| **Pengsan** (Faint) | Gain a shield that blocks the next attack on you |
| **Gosip** (Gossip) | Draw 2 drama cards |

### Asset cards (green, bought from the market)

| Card | Cost | Effect |
|------|------|--------|
| **Kereta Mewah** (Luxury car) | $3 | +1 income each turn |
| **Rumah Banglo** (Mansion) | $6 | +2 income each turn |
| **Bodyguard** | $4 | Blocks one attack against you per round |
| **Peguam** (Lawyer) | $4 | Immune to Fitnah (slander) |
| **Posting Viral** | $5 | Your Kutuk and Tampar deal +1 damage |

---

## 🛠️ Technical Implementation

Modern 2025/2026 BGA Studio patterns:

- **Backend (PHP 8+):** Namespaced State Classes in `modules/php/States/` (`StartTurn`, `PlayerTurn`, `NextPlayer`, `EndScore`) using PHP attributes (`#[PossibleAction]`) for action routing, secure randomization (`bga_rand`), `playerScore` ranking and `eliminatePlayer` for knock-outs.
- **Frontend (JS ESM):** `modules/js/Game.js` extends the `this.bga` hub with promise-based async notifications for frame-perfect animations, private hand notifications, and a two-step "select card → target rival" interaction.
- **Persistence:** A single `card` table (blue/green, multiple locations) plus custom `player` columns (`player_air_muka`, `player_wang`, `player_shield`, …) defined in `dbmodel.sql`.

### 📂 Project Structure

- `modules/php/Game.php`: Card catalogue, setup, and shared game logic (damage, healing, elimination).
- `modules/php/States/`: Turn-based state machine.
- `modules/js/Game.js`: Frontend ESM controller.
- `dramapukul7.css`: Table, cards and animations.
- `dbmodel.sql`: Database schema.
- `gameinfos.inc.php`, `gameoptions.json`, `stats.json`: Game metadata, the optional "Quick drama (5 Air Muka)" variant, and statistics.

---

## 📄 License

This project is released under the **Board Game Arena (BGA) License**. See `LICENCE_BGA` for full details.

_"This code has been produced on the BGA studio platform for use on https://boardgamearena.com"_
