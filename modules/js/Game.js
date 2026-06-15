/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * High Frontier 4 implementation : © aimaaan
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * Game.js — ESM frontend controller for High Frontier 4 (core + Modules 1-3).
 */

// Layout position of the Earth launch hub on the map (percent of the board).
const EARTH_POS = { x: 16, y: 64 };

/**
 * Client-side handler for the PlayerTurn state. Builds the operation buttons
 * and drives the click-to-select flow for buying, building, moving, etc.
 */
class PlayerTurnState {
    constructor(game, bga) {
        this.game = game;
        this.bga = bga;
        this.mode = null; // 'buy' | 'build' | 'move' | null
    }

    onEnteringState(args, isCurrentPlayerActive) {
        // Depending on framework version the inner args may be wrapped as { args: {...} }.
        this.args = (args && typeof args === 'object' && args.args) ? args.args : args;
        this.mode = null;
        this.game.clearSelectable();

        this.bga.statusBar.setTitle(isCurrentPlayerActive
            ? _('${you} must take an operation')
            : _('${actplayer} must take an operation'));

        if (!isCurrentPlayerActive) return;
        this.buildButtons();
    }

    onLeavingState() {
        this.mode = null;
        this.game.clearSelectable();
    }

    buildButtons() {
        const sb = this.bga.statusBar;
        sb.removeActionButtons();
        const a = this.args;

        if (a.buyable.length) {
            sb.addActionButton(_('Buy patent'), () => this.setMode('buy'));
        }
        if (a.buildable.length) {
            sb.addActionButton(_('Build'), () => this.setMode('build'));
        }
        if (Object.keys(a.destinations).length) {
            sb.addActionButton(_('Move rocket'), () => this.setMode('move'));
        }
        if (a.canProspect) {
            sb.addActionButton(_('Prospect'), () => this.perform('actProspect'));
        }
        if (a.canColonize) {
            sb.addActionButton(_('Colonize'), () => this.perform('actColonize'));
        }
        a.attackable.forEach(pid => {
            const name = this.game.gamedatas.players[pid]?.name ?? '?';
            sb.addActionButton(_('Attack') + ' ' + name, () => this.perform('actAttack', { targetPlayerId: pid }), { color: 'alert' });
        });
        a.claimable.forEach(fid => {
            const f = this.game.gamedatas.futures[fid];
            sb.addActionButton(_('Claim Future') + ': ' + (f ? f.name : fid), () => this.perform('actClaimFuture', { futureId: Number(fid) }), { color: 'secondary' });
        });

        sb.addActionButton(_('End turn'), () => this.perform('actPass'), { color: 'secondary' });
    }

    setMode(mode) {
        this.mode = (this.mode === mode) ? null : mode;
        this.game.clearSelectable();
        if (!this.mode) { this.bga.statusBar.removeActionButtons(); this.buildButtons(); return; }

        if (mode === 'buy') {
            this.bga.statusBar.setTitle(_('Select a patent to buy'));
            this.args.buyable.forEach(id => this.game.markSelectable('card_' + id));
        } else if (mode === 'build') {
            this.bga.statusBar.setTitle(_('Select a patent to build'));
            this.args.buildable.forEach(id => this.game.markSelectable('card_' + id));
        } else if (mode === 'move') {
            this.bga.statusBar.setTitle(_('Select a destination'));
            Object.keys(this.args.destinations).forEach(dest => this.game.markSelectable('site_' + dest));
        }

        this.bga.statusBar.removeActionButtons();
        this.buildButtons();
        this.bga.statusBar.addActionButton(_('Cancel'), () => this.setMode(null), { color: 'secondary' });
    }

    onCardClick(cardId) {
        if (!this.bga.players.isCurrentPlayerActive()) return;
        if (this.mode === 'buy' && this.args.buyable.includes(cardId)) {
            this.perform('actBuyPatent', { cardId });
        } else if (this.mode === 'build' && this.args.buildable.includes(cardId)) {
            this.perform('actBuild', { cardId });
        }
    }

    onSiteClick(siteKey) {
        if (!this.bga.players.isCurrentPlayerActive()) return;
        if (this.mode === 'move' && this.args.destinations[siteKey] !== undefined) {
            this.perform('actMove', { destination: siteKey });
        }
    }

    perform(action, data = {}) {
        this.mode = null;
        this.game.clearSelectable();
        this.bga.actions.performAction(action, data);
    }
}

export class Game {
    constructor(bga) {
        this.bga = bga;
        this.playerTurnState = new PlayerTurnState(this, bga);
        this.bga.states.register('PlayerTurn', this.playerTurnState);
    }

    setup(gamedatas) {
        this.gamedatas = gamedatas;
        this.material = gamedatas.material;

        this.bga.gameArea.getElement().insertAdjacentHTML('beforeend', `
            <div id="hf_board">
                <div id="hf_round"></div>
                <div id="hf_map"><svg id="hf_edges"></svg></div>
                <div id="hf_panels">
                    <div class="hf_section"><h3>${_('Patent auction')}</h3><div id="hf_auction" class="hf_cards"></div></div>
                    <div class="hf_section"><h3>${_('Your hand')}</h3><div id="hf_hand" class="hf_cards"></div></div>
                    <div class="hf_section"><h3>${_('Your rocket')}</h3><div id="hf_stack" class="hf_cards"></div></div>
                    <div class="hf_section" id="hf_futures_section"><h3>${_('Futures')}</h3><div id="hf_futures" class="hf_cards"></div></div>
                </div>
            </div>
        `);

        this.renderRound();
        this.renderMap();
        this.renderAuction();
        this.renderTableau();
        this.renderFutures();
        this.setupPlayerCounters();

        this.setupNotifications();
    }

    /* ----------------------------- rendering ----------------------------- */

    renderRound() {
        document.getElementById('hf_round').innerHTML =
            _('Round') + ' ' + this.gamedatas.round + ' / ' + this.gamedatas.maxRounds;
    }

    nodePos(key) {
        if (String(key) === this.material.earth) return EARTH_POS;
        return this.material.sites[key];
    }

    renderMap() {
        const map = document.getElementById('hf_map');
        const svg = document.getElementById('hf_edges');

        // Edges first (under the nodes).
        let lines = '';
        this.material.edges.forEach(([a, b]) => {
            const pa = this.nodePos(a), pb = this.nodePos(b);
            if (!pa || !pb) return;
            lines += `<line x1="${pa.x}" y1="${pa.y}" x2="${pb.x}" y2="${pb.y}" />`;
        });
        svg.setAttribute('viewBox', '0 0 100 100');
        svg.setAttribute('preserveAspectRatio', 'none');
        svg.innerHTML = lines;

        // Earth hub.
        map.insertAdjacentHTML('beforeend', `
            <div id="site_${this.material.earth}" class="hf_site hf_earth" style="left:${EARTH_POS.x}%;top:${EARTH_POS.y}%;">
                <div class="hf_site_name">${_('Earth')}</div>
            </div>
        `);
        document.getElementById('site_' + this.material.earth)
            .addEventListener('click', () => this.playerTurnState.onSiteClick(this.material.earth));

        // Sites.
        Object.entries(this.gamedatas.sites).forEach(([id, site]) => {
            const def = this.material.sites[id];
            const color = this.material.spectral[site.spectral];
            map.insertAdjacentHTML('beforeend', `
                <div id="site_${id}" class="hf_site" style="left:${def.x}%;top:${def.y}%;border-color:${color};">
                    <div class="hf_site_dot" style="background:${color};">${site.spectral}</div>
                    <div class="hf_site_name">${site.name}</div>
                    <div class="hf_site_val">⚄≥${site.value} · ${site.vp}★</div>
                    <div class="hf_site_marks" id="site_marks_${id}"></div>
                </div>
            `);
            document.getElementById('site_' + id)
                .addEventListener('click', () => this.playerTurnState.onSiteClick(id));
            this.updateSiteMarks(id);
        });

        this.renderRockets();
    }

    updateSiteMarks(id) {
        const site = this.gamedatas.sites[id];
        const el = document.getElementById('site_marks_' + id);
        if (!el) return;
        let html = '';
        if (Number(site.owner) > 0) {
            const color = '#' + this.gamedatas.players[site.owner].color;
            html += `<span class="hf_factory" style="background:${color}" title="${_('Factory')}">⌂</span>`;
            if (Number(site.bernal) > 0) {
                html += `<span class="hf_bernal" style="border-color:${color}" title="${_('Bernal colony')}">◎</span>`;
            }
        }
        el.innerHTML = html;
    }

    renderRockets() {
        document.querySelectorAll('.hf_rocket').forEach(e => e.remove());
        Object.values(this.gamedatas.players).forEach(p => {
            const node = document.getElementById('site_' + p.site);
            if (!node) return;
            node.insertAdjacentHTML('beforeend',
                `<div class="hf_rocket" style="background:#${p.color}" title="${p.name}">▲</div>`);
        });
    }

    patentHtml(card) {
        const p = this.material.patents[card.patent];
        const tags = [];
        if (p.thrust) tags.push(`🚀${p.thrust}`);
        if (p.prospect) tags.push(`⛏${p.prospect}`);
        if (p.income) tags.push(`💧${p.income}`);
        return `
            <div id="card_${card.id}" class="hf_card hf_type_${p.type}" data-id="${card.id}">
                <div class="hf_card_type">${p.type}</div>
                <div class="hf_card_name">${p.name}</div>
                <div class="hf_card_stats">${tags.join(' ')}</div>
                <div class="hf_card_cost">${_('buy')} ${p.buy} · ${_('mass')} ${p.mass}</div>
            </div>`;
    }

    bindCard(cardId) {
        const el = document.getElementById('card_' + cardId);
        if (el) el.addEventListener('click', () => this.playerTurnState.onCardClick(cardId));
    }

    renderAuction() {
        const el = document.getElementById('hf_auction');
        el.innerHTML = '';
        Object.values(this.gamedatas.cards)
            .filter(c => c.location === 'auction')
            .forEach(c => { el.insertAdjacentHTML('beforeend', this.patentHtml(c)); this.bindCard(c.id); });
    }

    renderTableau() {
        const me = this.bga.players?.getCurrentPlayerId?.() ?? this.gamedatas.currentPlayerId;
        const hand = document.getElementById('hf_hand');
        const stack = document.getElementById('hf_stack');
        hand.innerHTML = '';
        stack.innerHTML = '';
        Object.values(this.gamedatas.cards).forEach(c => {
            if (c.location === 'hand' && Number(c.owner) === Number(me)) {
                hand.insertAdjacentHTML('beforeend', this.patentHtml(c));
                this.bindCard(c.id);
            } else if (c.location === 'stack' && Number(c.owner) === Number(me)) {
                stack.insertAdjacentHTML('beforeend', this.patentHtml(c));
            }
        });
    }

    renderFutures() {
        const section = document.getElementById('hf_futures_section');
        const el = document.getElementById('hf_futures');
        if (!this.gamedatas.futures || Object.keys(this.gamedatas.futures).length === 0) {
            section.style.display = 'none';
            return;
        }
        el.innerHTML = '';
        Object.values(this.gamedatas.futures).forEach(f => {
            const owned = Number(f.owner) > 0
                ? `<div class="hf_future_owner" style="color:#${this.gamedatas.players[f.owner].color}">${this.gamedatas.players[f.owner].name}</div>`
                : '';
            el.insertAdjacentHTML('beforeend', `
                <div id="future_${f.id}" class="hf_card hf_future ${Number(f.owner) > 0 ? 'claimed' : ''}">
                    <div class="hf_card_name">${f.name}</div>
                    <div class="hf_card_stats">${f.vp}★</div>
                    ${owned}
                </div>`);
        });
    }

    setupPlayerCounters() {
        Object.values(this.gamedatas.players).forEach(p => {
            const panel = this.bga.playerPanels.getElement(Number(p.id));
            if (!panel) return;
            const showColonists = this.gamedatas.modules.module2;
            panel.insertAdjacentHTML('beforeend', `
                <div class="hf_panel_counters">
                    <span title="${_('Aqua')}">💧 <span id="aqua_${p.id}">${p.aqua}</span></span>
                    ${showColonists ? `<span title="${_('Colonists')}">👤 <span id="colonists_${p.id}">${p.colonists}</span></span>` : ''}
                </div>`);
        });
    }

    setAqua(playerId, value) {
        const el = document.getElementById('aqua_' + playerId);
        if (el && value !== undefined && value !== null) el.innerText = value;
    }

    setColonists(playerId, value) {
        const el = document.getElementById('colonists_' + playerId);
        if (el && value !== undefined && value !== null) el.innerText = value;
    }

    /* -------------------------- selection helpers ------------------------ */

    markSelectable(elementId) {
        document.getElementById(elementId)?.classList.add('hf_selectable');
    }

    clearSelectable() {
        document.querySelectorAll('.hf_selectable').forEach(e => e.classList.remove('hf_selectable'));
    }

    /* ----------------------------- notifications ------------------------- */

    setupNotifications() {
        this.bga.notifications.setupPromiseNotifications();
    }

    async notif_buyPatent(args) {
        // Move the card out of the auction; full re-render keeps hands/auction in sync.
        const card = this.gamedatas.cards[args.card_id];
        if (card) { card.location = 'hand'; card.owner = args.player_id; }
        else { this.gamedatas.cards[args.card_id] = { id: args.card_id, location: 'hand', owner: args.player_id, patent: this._patentOf(args.card_id) }; }
        this.setAqua(args.player_id, args.aqua);
        this.renderAuction();
        this.renderTableau();
    }

    async notif_buildPatent(args) {
        const card = this.gamedatas.cards[args.card_id];
        if (card) { card.location = 'stack'; }
        this.setAqua(args.player_id, args.aqua);
        this.renderTableau();
    }

    async notif_moveRocket(args) {
        this.gamedatas.players[args.player_id].site = args.destination;
        this.setAqua(args.player_id, args.aqua);
        this.renderRockets();
    }

    async notif_prospect(args) {
        if (args.success) {
            const site = this.gamedatas.sites[args.site_id];
            site.owner = args.player_id;
            site.factory = 1;
            this.updateSiteMarks(args.site_id);
        }
        const node = document.getElementById('site_' + args.site_id);
        if (node) {
            node.classList.add(args.success ? 'hf_flash_ok' : 'hf_flash_bad');
            setTimeout(() => node.classList.remove('hf_flash_ok', 'hf_flash_bad'), 900);
        }
        await new Promise(resolve => setTimeout(resolve, 700));
    }

    async notif_colonize(args) {
        const site = this.gamedatas.sites[args.site_id];
        site.bernal = 1;
        this.updateSiteMarks(args.site_id);
        const p = this.gamedatas.players[args.player_id];
        p.colonists = Number(p.colonists) + 1;
        this.setColonists(args.player_id, p.colonists);
        this.setAqua(args.player_id, args.aqua);
    }

    async notif_attack(args) {
        if (args.success) {
            const site = this.gamedatas.sites[args.site_id];
            site.owner = args.player_id;
            site.bernal = 0;
            this.updateSiteMarks(args.site_id);
        } else if (args.aqua !== undefined) {
            this.setAqua(args.player_id, args.aqua);
        }
        const node = document.getElementById('site_' + args.site_id);
        if (node) {
            node.classList.add(args.success ? 'hf_flash_ok' : 'hf_flash_bad');
            setTimeout(() => node.classList.remove('hf_flash_ok', 'hf_flash_bad'), 900);
        }
        await new Promise(resolve => setTimeout(resolve, 700));
    }

    async notif_claimFuture(args) {
        const f = this.gamedatas.futures[args.future_id];
        if (f) { f.owner = args.player_id; }
        this.renderFutures();
    }

    async notif_pass(args) { /* nothing to animate */ }

    async notif_income(args) {
        this.setAqua(args.player_id, args.aqua);
    }

    async notif_refillAuction(args) {
        Object.values(args.cards).forEach(c => {
            this.gamedatas.cards[c.id] = c;
        });
        this.renderAuction();
    }

    async notif_newRound(args) {
        this.gamedatas.round = args.round;
        if (args.round <= args.max) this.renderRound();
    }

    _patentOf(cardId) {
        const c = this.gamedatas.cards[cardId];
        return c ? c.patent : null;
    }
}
