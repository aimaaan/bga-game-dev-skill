/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * DramaPukul7 implementation : © aimaaan
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * Frontend controller for "Drama Pukul 7".
 */

const CARD_ICONS = {
    kutuk: "🗣️",
    tampar: "✋",
    fitnah: "📰",
    menangis: "😭",
    pengsan: "💫",
    gosip: "🤫",
    kereta: "🚗",
    banglo: "🏠",
    bodyguard: "🕴️",
    peguam: "⚖️",
    viral: "📱",
};

class PlayerTurn {
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
    }

    onEnteringState(args, isCurrentPlayerActive) {
        // The framework wraps state args as { args: {...} }; fall back to the raw object.
        this.game.currentTurnArgs = args ? (args.args || args) : null;

        this.bga.statusBar.removeActionButtons();
        if (isCurrentPlayerActive) {
            this.bga.statusBar.setTitle(_("${you} may play cards, buy an asset, then end your turn"));
            this.bga.statusBar.addActionButton(_("End turn"), () => {
                this.game.clearSelection();
                this.bga.actions.performAction("actEndTurn");
            }, { color: "secondary" });
        } else {
            this.bga.statusBar.setTitle(_("${actplayer} is playing their drama"));
        }

        this.game.refreshInteractivity();
    }

    onLeavingState() {
        this.game.clearSelection();
    }
}

export class Game {
    constructor(bga) {
        this.bga = bga;
        this.selectedCard = null;
        this.handCounts = {};

        this.bga.states.register("PlayerTurn", new PlayerTurn(this, bga));
    }

    setup(gamedatas) {
        this.gamedatas = gamedatas;
        this.cardDefs = gamedatas.card_defs;
        this.maxAirMuka = gamedatas.max_air_muka;
        this.myId = this.bga.players.getCurrentPlayerId();
        this.deckCount = gamedatas.deck_count;

        this.bga.gameArea.getElement().insertAdjacentHTML("beforeend", `
            <div id="dp7_table">
                <div id="dp7_market_section">
                    <div class="dp7_section_title">${_("Asset market")} <span id="dp7_deck_info"></span></div>
                    <div id="dp7_market"></div>
                </div>
                <div id="dp7_board_section">
                    <div class="dp7_section_title">${_("The stars")}</div>
                    <div id="dp7_board"></div>
                </div>
                <div id="dp7_hand_section">
                    <div class="dp7_section_title">${_("Your drama cards")}</div>
                    <div id="dp7_myhand"></div>
                </div>
            </div>
        `);

        // Player boards.
        Object.values(gamedatas.players).forEach((player) => {
            this.handCounts[player.id] = Number(player.hand_count) || 0;
            this.renderPlayerBoard(player);
        });

        // Market.
        Object.values(gamedatas.market).forEach((card) => this.renderMarketCard(card));
        this.updateDeckInfo();

        // My hand.
        this.renderHand(Object.values(gamedatas.hand));

        this.setupNotifications();
    }

    /* ---------------------------------------------------------------------
     *  Rendering
     * ------------------------------------------------------------------ */

    renderPlayerBoard(player) {
        const board = document.getElementById("dp7_board");
        const eliminated = Number(player.eliminated) === 1;
        board.insertAdjacentHTML("beforeend", `
            <div id="dp7_player_${player.id}" class="dp7_player ${eliminated ? "dp7_eliminated" : ""}">
                <div class="dp7_player_name" style="color:#${player.color};">${player.name}</div>
                <div class="dp7_stats">
                    <span class="dp7_air_muka" id="dp7_airmuka_${player.id}"></span>
                    <span class="dp7_wang" id="dp7_wang_${player.id}">${player.wang}</span>
                    <span class="dp7_shield" id="dp7_shield_${player.id}"></span>
                    <span class="dp7_handcount" id="dp7_hand_${player.id}"></span>
                </div>
                <div class="dp7_assets" id="dp7_assets_${player.id}"></div>
            </div>
        `);

        this.updateAirMuka(player.id, player.air_muka);
        this.updateShield(player.id, player.shield);
        this.updateHandCount(player.id);
        (player.assets || []).forEach((asset) => this.renderAsset(player.id, asset));

        document.getElementById(`dp7_player_${player.id}`).addEventListener("click", () => {
            this.onPlayerClick(Number(player.id));
        });
    }

    updateAirMuka(playerId, value) {
        value = Number(value);
        const el = document.getElementById(`dp7_airmuka_${playerId}`);
        if (!el) return;
        let html = "";
        for (let i = 0; i < this.maxAirMuka; i++) {
            html += i < value
                ? '<span class="dp7_heart_full">❤</span>'
                : '<span class="dp7_heart_empty">♡</span>';
        }
        el.innerHTML = html;
    }

    updateWang(playerId, value) {
        const el = document.getElementById(`dp7_wang_${playerId}`);
        if (el) el.innerText = value;
    }

    updateShield(playerId, value) {
        const el = document.getElementById(`dp7_shield_${playerId}`);
        if (el) el.innerHTML = Number(value) > 0 ? Number(value) : "";
    }

    updateHandCount(playerId) {
        const el = document.getElementById(`dp7_hand_${playerId}`);
        if (!el) return;
        // Show a count badge for rivals; the active player sees their actual cards.
        el.innerHTML = Number(playerId) === Number(this.myId) ? "" : (this.handCounts[playerId] || 0);
    }

    renderAsset(playerId, asset) {
        const container = document.getElementById(`dp7_assets_${playerId}`);
        if (!container) return;
        const def = this.cardDefs[asset.type];
        container.insertAdjacentHTML("beforeend", `
            <div id="dp7_card_${asset.id}" class="dp7_card dp7_green dp7_asset_mini" title="${def.text}">
                <div class="dp7_card_name">${CARD_ICONS[asset.type] || ""} ${def.name}</div>
            </div>
        `);
    }

    renderMarketCard(card) {
        const market = document.getElementById("dp7_market");
        market.insertAdjacentHTML("beforeend", this.cardHtml(card, true));
        const el = document.getElementById(`dp7_card_${card.id}`);
        el.dataset.slot = card.slot;
        el.addEventListener("click", () => this.onMarketClick(Number(card.id)));
    }

    renderHand(cards) {
        const hand = document.getElementById("dp7_myhand");
        hand.innerHTML = "";
        cards.forEach((card) => this.addHandCard(card));
    }

    addHandCard(card) {
        const hand = document.getElementById("dp7_myhand");
        hand.insertAdjacentHTML("beforeend", this.cardHtml(card, false));
        document.getElementById(`dp7_card_${card.id}`).addEventListener("click", () => {
            this.onHandCardClick(Number(card.id), card.type);
        });
    }

    cardHtml(card, isMarket) {
        const def = this.cardDefs[card.type];
        const kindClass = def.kind === "green" ? "dp7_green" : "dp7_blue";
        const cost = (isMarket && def.cost !== undefined)
            ? `<div class="dp7_card_cost">$${def.cost}</div>` : "";
        return `
            <div id="dp7_card_${card.id}" class="dp7_card ${kindClass}" data-type="${card.type}">
                ${cost}
                <div class="dp7_card_name">${def.name}</div>
                <div class="dp7_card_icon">${CARD_ICONS[card.type] || ""}</div>
                <div class="dp7_card_text">${def.text}</div>
            </div>
        `;
    }

    updateDeckInfo() {
        const el = document.getElementById("dp7_deck_info");
        if (el) el.innerText = `(${_("drama deck")}: ${this.deckCount})`;
    }

    /* ---------------------------------------------------------------------
     *  Interactivity
     * ------------------------------------------------------------------ */

    isMyTurn() {
        return this.bga.players.isCurrentPlayerActive()
            && this.bga.states.getCurrentMainStateName() === "PlayerTurn";
    }

    refreshInteractivity() {
        const myTurn = this.isMyTurn();
        const args = this.currentTurnArgs || {};

        // Hand cards are clickable on my turn.
        document.querySelectorAll("#dp7_myhand .dp7_card").forEach((el) => {
            el.classList.toggle("dp7_clickable", myTurn);
        });

        // Market cards clickable if I can buy and can afford them.
        const myWang = myTurn ? Number(document.getElementById(`dp7_wang_${this.myId}`).innerText) : 0;
        document.querySelectorAll("#dp7_market .dp7_card").forEach((el) => {
            const def = this.cardDefs[el.dataset.type];
            const affordable = myTurn && args.canBuy && myWang >= def.cost;
            el.classList.toggle("dp7_clickable", !!affordable);
            el.classList.toggle("dp7_unaffordable", myTurn && !affordable);
        });

        this.highlightTargets(false);
    }

    onHandCardClick(cardId, type) {
        if (!this.isMyTurn()) return;
        const def = this.cardDefs[type];

        if (def.target === "opponent") {
            // Two-step: select the card, then click a rival.
            this.clearSelection();
            this.selectedCard = cardId;
            document.getElementById(`dp7_card_${cardId}`).classList.add("dp7_selected");
            this.bga.statusBar.setTitle(_("Choose a rival to target (or click the card again to cancel)"));
            this.highlightTargets(true);
        } else if (this.selectedCard === cardId) {
            this.clearSelection();
        } else {
            // Self / everyone target — resolve immediately.
            this.bga.actions.performAction("actPlayCard", { cardId, targetId: null });
        }
    }

    onPlayerClick(playerId) {
        if (!this.isMyTurn() || this.selectedCard === null) return;
        const targets = (this.currentTurnArgs && this.currentTurnArgs.possibleTargets) || [];
        if (!targets.map(Number).includes(Number(playerId))) return;

        const cardId = this.selectedCard;
        this.clearSelection();
        this.bga.actions.performAction("actPlayCard", { cardId, targetId: playerId });
    }

    onMarketClick(cardId) {
        if (!this.isMyTurn()) return;
        const el = document.getElementById(`dp7_card_${cardId}`);
        if (!el || !el.classList.contains("dp7_clickable")) return;
        this.bga.actions.performAction("actBuyAsset", { cardId });
    }

    highlightTargets(on) {
        const targets = (this.currentTurnArgs && this.currentTurnArgs.possibleTargets) || [];
        Object.keys(this.handCounts).forEach((pid) => {
            const el = document.getElementById(`dp7_player_${pid}`);
            if (el) el.classList.remove("dp7_targetable");
        });
        if (on) {
            targets.forEach((pid) => {
                const el = document.getElementById(`dp7_player_${pid}`);
                if (el) el.classList.add("dp7_targetable");
            });
        }
    }

    clearSelection() {
        if (this.selectedCard !== null) {
            const el = document.getElementById(`dp7_card_${this.selectedCard}`);
            if (el) el.classList.remove("dp7_selected");
            this.selectedCard = null;
        }
        this.highlightTargets(false);
        if (this.isMyTurn()) {
            this.bga.statusBar.setTitle(_("${you} may play cards, buy an asset, then end your turn"));
        }
    }

    /* ---------------------------------------------------------------------
     *  Notifications
     * ------------------------------------------------------------------ */

    setupNotifications() {
        this.bga.notifications.setupPromiseNotifications({
            // logger: console.log
        });
    }

    async notif_income(args) {
        this.updateWang(args.player_id, args.wang);
    }

    async notif_drawPrivate(args) {
        args.cards.forEach((card) => this.addHandCard(card));
        await this.pause(150);
    }

    async notif_drawPublic(args) {
        this.deckCount = args.deck_count;
        this.updateDeckInfo();
        if (Number(args.player_id) !== Number(this.myId)) {
            this.handCounts[args.player_id] = (this.handCounts[args.player_id] || 0) + Number(args.count);
            this.updateHandCount(args.player_id);
        }
    }

    async notif_cardPlayed(args) {
        const card = args.card;
        if (Number(args.player_id) === Number(this.myId)) {
            const el = document.getElementById(`dp7_card_${card.id}`);
            if (el) el.remove();
        } else {
            this.handCounts[args.player_id] = Math.max(0, (this.handCounts[args.player_id] || 0) - 1);
            this.updateHandCount(args.player_id);
        }
        await this.pause(300);
    }

    async notif_damage(args) {
        this.updateAirMuka(args.player_id, args.air_muka);
        this.flash(args.player_id, "dp7_flash_hit");
        await this.pause(450);
    }

    async notif_heal(args) {
        this.updateAirMuka(args.player_id, args.air_muka);
        this.flash(args.player_id, "dp7_flash_heal");
        await this.pause(450);
    }

    async notif_blocked(args) {
        if (args.reason === "pengsan" && args.shield !== undefined) {
            this.updateShield(args.player_id, args.shield);
        }
        this.flash(args.player_id, "dp7_flash_block");
        await this.pause(450);
    }

    async notif_shieldGained(args) {
        this.updateShield(args.player_id, args.shield);
        this.flash(args.player_id, "dp7_flash_block");
        await this.pause(300);
    }

    async notif_assetBought(args) {
        this.updateWang(args.player_id, args.wang);
        const marketEl = document.getElementById(`dp7_card_${args.card.id}`);
        if (marketEl) marketEl.remove();
        this.renderAsset(args.player_id, args.card);
        await this.pause(300);
    }

    async notif_marketRefill(args) {
        const card = { id: args.card.id, type: args.card.type, slot: args.slot };
        // Avoid duplicates if the slot already holds this card.
        if (!document.getElementById(`dp7_card_${card.id}`)) {
            this.renderMarketCard(card);
        }
        this.refreshInteractivity();
    }

    async notif_discardPrivate(args) {
        args.card_ids.forEach((id) => {
            const el = document.getElementById(`dp7_card_${id}`);
            if (el) el.remove();
        });
    }

    async notif_discardPublic(args) {
        if (Number(args.player_id) !== Number(this.myId)) {
            this.handCounts[args.player_id] = Math.max(0, (this.handCounts[args.player_id] || 0) - Number(args.count));
            this.updateHandCount(args.player_id);
        }
    }

    async notif_eliminated(args) {
        const el = document.getElementById(`dp7_player_${args.player_id}`);
        if (el) el.classList.add("dp7_eliminated");
        await this.pause(600);
    }

    async notif_crowned() {
        await this.pause(200);
    }

    /* ---------------------------------------------------------------------
     *  Helpers
     * ------------------------------------------------------------------ */

    flash(playerId, cls) {
        const el = document.getElementById(`dp7_player_${playerId}`);
        if (!el) return;
        el.classList.remove(cls);
        // Force reflow so the animation restarts.
        void el.offsetWidth;
        el.classList.add(cls);
    }

    pause(ms) {
        return new Promise((resolve) => setTimeout(resolve, ms));
    }
}
