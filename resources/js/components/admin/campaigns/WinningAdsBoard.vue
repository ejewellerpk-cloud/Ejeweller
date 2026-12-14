<template>
    <div class="wa">
        <!-- Toolbar -->
        <header class="wa-toolbar">
            <div class="wa-toolbar__copy min-w-0">
                <p class="wa-kicker">Detection · admin approve only</p>
                <h2 class="wa-title">Winning ads</h2>
                <p class="wa-sub">
                    Live Meta Insights → score → suggest (admin Approve).
                    Matches Ads Manager: <strong>Purchases</strong> + <strong>Meta CPA</strong> (cost/purchase).
                    <strong>Meta ROAS</strong> needs purchase <em>value</em> from Pixel/CAPI — if Meta shows value Rs0, ROAS stays —.
                    Use <strong>Pause all weak ads</strong> to apply every open pause suggestion in one click.
                </p>
            </div>
            <div class="wa-toolbar__actions">
                <div class="wa-sync" :class="{ 'is-stale': board.stale, 'is-fresh': board.synced_at && !board.stale }">
                    <span class="wa-sync__dot" aria-hidden="true"></span>
                    <span class="wa-sync__text">
                        <template v-if="board.needs_migrate">Migrate required</template>
                        <template v-else-if="board.synced_at">
                            {{ board.stale ? 'Stale' : 'Synced' }} · {{ formatSynced(board.synced_at) }}
                        </template>
                        <template v-else>Not synced yet</template>
                    </span>
                </div>
                <label class="wa-select">
                    <span class="wa-select__label">Window</span>
                    <select v-model="localWindow" @change="$emit('change-window', localWindow)">
                        <option value="7d">Last 7 days</option>
                        <option value="14d">Last 14 days</option>
                        <option value="30d">Last 30 days</option>
                    </select>
                </label>
                <button
                    v-if="pauseRecCount > 0"
                    type="button"
                    class="ch-btn ch-btn--primary"
                    :disabled="refreshing"
                    @click="$emit('approve-pauses')"
                >
                    <i class="fa-solid fa-ban" aria-hidden="true"></i>
                    <span>Pause all weak ads ({{ pauseRecCount }})</span>
                </button>
                <button
                    type="button"
                    class="ch-btn ch-btn--meta"
                    :disabled="refreshing"
                    @click="$emit('refresh')"
                >
                    <i class="fa-brands fa-meta" aria-hidden="true"></i>
                    <span>{{ refreshing ? 'Fetching live…' : 'Refresh & Detect' }}</span>
                </button>
            </div>
        </header>

        <!-- KPI strip -->
        <div class="wa-kpis" role="list">
            <button
                v-for="kpi in kpiCards"
                :key="kpi.key"
                type="button"
                class="wa-kpi"
                :class="[kpi.tone, { 'is-active': statusFilter === kpi.key }]"
                role="listitem"
                @click="toggleFilter(kpi.key)"
            >
                <span class="wa-kpi__icon" aria-hidden="true"><i :class="kpi.icon"></i></span>
                <span class="wa-kpi__meta">
                    <span class="wa-kpi__label">{{ kpi.label }}</span>
                    <strong class="wa-kpi__value">{{ kpi.value }}</strong>
                </span>
            </button>
        </div>

        <!-- Recommendations -->
        <section v-if="(board.recommendations || []).length" class="wa-section">
            <div class="wa-section__head">
                <h3 class="wa-section__title">
                    <i class="fa-solid fa-hand-pointer" aria-hidden="true"></i>
                    Needs your approval
                </h3>
                <p class="wa-section__hint">{{ board.recommendations.length }} suggestion{{ board.recommendations.length === 1 ? '' : 's' }} — Approve applies on Meta; Dismiss hides it.</p>
            </div>
            <div class="wa-recs">
                <article
                    v-for="rec in board.recommendations"
                    :key="'rec-' + rec.id"
                    class="wa-rec"
                    :class="'wa-rec--' + (rec.recommendation || 'keep')"
                >
                    <div class="wa-rec__rail" aria-hidden="true"></div>
                    <div class="wa-rec__body min-w-0">
                        <div class="wa-rec__top">
                            <span class="wa-badge" :class="'is-' + rec.status">{{ rec.status }}</span>
                            <span class="wa-rec__action">{{ recActionShort(rec.recommendation) }}</span>
                        </div>
                        <h4 class="wa-rec__name truncate" :title="rec.meta_ad_name || rec.meta_ad_id">
                            {{ rec.meta_ad_name || rec.meta_ad_id }}
                        </h4>
                        <p class="wa-rec__path truncate">
                            {{ rec.campaign_name || 'Campaign' }}
                            <span aria-hidden="true">·</span>
                            {{ rec.adset_name || 'Ad set' }}
                        </p>
                        <div class="wa-rec__metrics">
                            <span><em>Spend</em> {{ formatMoney(rec.spend) }}</span>
                            <span><em>Purchases</em> {{ rec.purchases ?? 0 }}</span>
                            <span><em>Meta CPA</em> {{ formatCpa(rec.meta_cpa) }}</span>
                            <span><em>Meta ROAS</em> {{ formatRoas(rec.meta_roas) }}</span>
                            <span><em>Store ROAS</em> {{ formatRoas(rec.store_roas) }}</span>
                            <span v-if="rec.confidence != null"><em>Conf.</em> {{ Math.round(rec.confidence * 100) }}%</span>
                        </div>
                        <p v-if="(rec.reasons || [])[0]" class="wa-rec__reason">{{ rec.reasons[0] }}</p>
                    </div>
                    <div class="wa-rec__actions">
                        <button type="button" class="ch-btn ch-btn--primary ch-btn--sm" @click="$emit('approve', rec)">
                            Approve
                        </button>
                        <button type="button" class="ch-btn ch-btn--soft ch-btn--sm" @click="$emit('dismiss', rec)">
                            Dismiss
                        </button>
                    </div>
                </article>
            </div>
        </section>

        <!-- Leaderboard -->
        <section class="wa-section">
            <div class="wa-section__head">
                <h3 class="wa-section__title">
                    <i class="fa-solid fa-chart-simple" aria-hidden="true"></i>
                    Ad leaderboard
                </h3>
                <div class="wa-filters">
                    <button
                        v-for="f in filterChips"
                        :key="f.key"
                        type="button"
                        class="wa-chip"
                        :class="{ 'is-active': statusFilter === f.key }"
                        @click="statusFilter = f.key"
                    >
                        {{ f.label }}
                        <span v-if="f.count != null" class="wa-chip__n">{{ f.count }}</span>
                    </button>
                </div>
            </div>

            <div v-if="board.needs_migrate" class="wa-empty">
                <div class="wa-empty__icon"><i class="fa-solid fa-database"></i></div>
                <h4>Database tables missing</h4>
                <p>Run <code>php artisan migrate --force</code> on the server, then Refresh &amp; Detect.</p>
            </div>

            <div v-else-if="!filteredAds.length" class="wa-empty">
                <div class="wa-empty__icon"><i class="fa-solid fa-trophy"></i></div>
                <h4>{{ (board.ads || []).length ? 'No ads in this filter' : 'No scores yet' }}</h4>
                <p>
                    <template v-if="(board.ads || []).length">Try another status chip above.</template>
                    <template v-else>Click <strong>Refresh &amp; Detect</strong> to live-fetch Meta ad Insights and classify ads.</template>
                </p>
            </div>

            <div v-else class="wa-table-wrap">
                <table class="wa-table">
                    <thead>
                        <tr>
                            <th>Status</th>
                            <th>Ad</th>
                            <th class="text-right">Spend</th>
                            <th class="text-right">Purch.</th>
                            <th class="text-right">Meta CPA</th>
                            <th class="text-right wa-hide-sm">Meta ROAS</th>
                            <th class="text-right wa-hide-md">Store ROAS</th>
                            <th class="text-right wa-hide-lg">CTR</th>
                            <th class="text-right wa-hide-md">Conf.</th>
                            <th class="wa-hide-md">Insight</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="ad in filteredAds"
                            :key="'wad-' + ad.id"
                            class="wa-row"
                            :class="'is-' + ad.status"
                        >
                            <td>
                                <span class="wa-badge" :class="'is-' + ad.status">{{ ad.status }}</span>
                            </td>
                            <td>
                                <div class="wa-adname truncate" :title="ad.meta_ad_name">{{ ad.meta_ad_name || ad.meta_ad_id }}</div>
                                <div class="wa-adpath truncate">{{ ad.campaign_name || '—' }} · {{ ad.adset_name || 'ad set' }}</div>
                            </td>
                            <td class="text-right tabular-nums">{{ formatMoney(ad.spend) }}</td>
                            <td class="text-right tabular-nums">{{ ad.purchases }}</td>
                            <td class="text-right tabular-nums wa-cpa">{{ formatCpa(ad.meta_cpa) }}</td>
                            <td class="text-right tabular-nums wa-roas wa-hide-sm" :class="{ 'is-good': (ad.meta_roas || 0) >= 1 }">
                                {{ formatRoas(ad.meta_roas) }}
                            </td>
                            <td class="text-right tabular-nums wa-hide-md">{{ formatRoas(ad.store_roas) }}</td>
                            <td class="text-right tabular-nums wa-hide-lg">
                                {{ ad.ctr != null ? Number(ad.ctr).toFixed(2) + '%' : '—' }}
                            </td>
                            <td class="text-right tabular-nums wa-hide-md">
                                {{ ad.confidence != null ? Math.round(ad.confidence * 100) + '%' : '—' }}
                            </td>
                            <td class="wa-hide-md">
                                <span class="wa-insight truncate" :title="(ad.reasons || []).join(' ')">
                                    {{ (ad.reasons || [])[0] || '—' }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>

<script>
export default {
    name: 'WinningAdsBoard',
    props: {
        board: { type: Object, default: () => ({ ads: [], recommendations: [], summary: {}, stale: true }) },
        window: { type: String, default: '7d' },
        refreshing: { type: Boolean, default: false },
        formatMoney: { type: Function, required: true },
    },
    emits: ['refresh', 'approve', 'dismiss', 'approve-pauses', 'change-window'],
    data() {
        return {
            localWindow: this.window,
            statusFilter: 'all',
        };
    },
    watch: {
        window(v) {
            this.localWindow = v;
        },
    },
    computed: {
        pauseRecCount() {
            return (this.board.recommendations || []).filter((r) => r.recommendation === 'pause').length;
        },
        summary() {
            return this.board.summary || {};
        },
        kpiCards() {
            const s = this.summary;
            return [
                { key: 'winner', label: 'Winners', value: s.winner || 0, tone: 'tone-winner', icon: 'fa-solid fa-trophy' },
                { key: 'loser', label: 'Losers', value: s.loser || 0, tone: 'tone-loser', icon: 'fa-solid fa-ban' },
                { key: 'fatigued', label: 'Fatigued', value: s.fatigued || 0, tone: 'tone-fatigued', icon: 'fa-solid fa-battery-quarter' },
                { key: 'testing', label: 'Testing', value: s.testing || 0, tone: 'tone-testing', icon: 'fa-solid fa-flask' },
                { key: 'average', label: 'Average', value: s.average || 0, tone: 'tone-average', icon: 'fa-solid fa-minus' },
                { key: 'all', label: 'Scored', value: s.total || 0, tone: 'tone-total', icon: 'fa-solid fa-layer-group' },
            ];
        },
        filterChips() {
            const s = this.summary;
            return [
                { key: 'all', label: 'All', count: s.total || 0 },
                { key: 'winner', label: 'Winners', count: s.winner || 0 },
                { key: 'loser', label: 'Losers', count: s.loser || 0 },
                { key: 'fatigued', label: 'Fatigued', count: s.fatigued || 0 },
                { key: 'testing', label: 'Testing', count: s.testing || 0 },
                { key: 'average', label: 'Average', count: s.average || 0 },
            ];
        },
        filteredAds() {
            const ads = this.board.ads || [];
            if (this.statusFilter === 'all') return ads;
            return ads.filter((a) => a.status === this.statusFilter);
        },
    },
    methods: {
        toggleFilter(key) {
            this.statusFilter = this.statusFilter === key ? 'all' : key;
        },
        formatRoas(v) {
            if (v == null || v === '' || Number.isNaN(Number(v))) return '—';
            return Number(v).toFixed(2) + 'x';
        },
        formatCpa(v) {
            if (v == null || v === '' || Number.isNaN(Number(v))) return '—';
            return this.formatMoney(Number(v));
        },
        formatSynced(iso) {
            try {
                const d = new Date(iso);
                return d.toLocaleString(undefined, {
                    month: 'short',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                });
            } catch (e) {
                return iso;
            }
        },
        recActionShort(rec) {
            if (rec === 'pause') return 'Suggest pause';
            if (rec === 'scale') return 'Suggest +20% budget';
            if (rec === 'refresh') return 'Suggest new creative';
            return 'Watch';
        },
    },
};
</script>

<style scoped>
.wa {
    --wa-ink: #1c1917;
    --wa-muted: #78716c;
    --wa-line: #e7e5e4;
    --wa-soft: #f5f5f4;
    --wa-card: #ffffff;
    --wa-accent: #0f766e;
    --wa-amber: #b45309;
    --wa-danger: #b91c1c;
    --wa-radius: 14px;
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
}

.wa-toolbar {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1.15rem 1.2rem;
    border-radius: var(--wa-radius);
    border: 1px solid var(--wa-line);
    background:
        radial-gradient(900px 200px at 0% 0%, rgba(15, 118, 110, 0.09), transparent 55%),
        linear-gradient(180deg, #fff 0%, #fafaf9 100%);
}

@media (min-width: 900px) {
    .wa-toolbar {
        flex-direction: row;
        align-items: flex-end;
        justify-content: space-between;
        padding: 1.25rem 1.4rem;
    }
}

.wa-kicker {
    margin: 0;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--wa-accent);
}

.wa-title {
    margin: 0.3rem 0 0;
    font-size: clamp(1.35rem, 2.4vw, 1.7rem);
    font-weight: 800;
    letter-spacing: -0.03em;
    line-height: 1.15;
}

.wa-sub {
    margin: 0.4rem 0 0;
    max-width: 36rem;
    color: var(--wa-muted);
    font-size: 0.875rem;
    line-height: 1.45;
}

.wa-toolbar__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.55rem;
}

.wa-sync {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.4rem 0.7rem;
    border-radius: 999px;
    border: 1px solid var(--wa-line);
    background: #fff;
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--wa-muted);
}

.wa-sync__dot {
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 999px;
    background: #a8a29e;
}

.wa-sync.is-fresh .wa-sync__dot { background: #0f766e; box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.15); }
.wa-sync.is-fresh { color: #0f766e; border-color: rgba(15, 118, 110, 0.25); }
.wa-sync.is-stale .wa-sync__dot { background: #b45309; }
.wa-sync.is-stale { color: #b45309; border-color: rgba(180, 83, 9, 0.3); }

.wa-select {
    display: inline-flex;
    flex-direction: column;
    gap: 0.15rem;
}

.wa-select__label {
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: var(--wa-muted);
}

.wa-select select {
    border: 1px solid var(--wa-line);
    border-radius: 10px;
    padding: 0.45rem 0.7rem;
    font-size: 0.85rem;
    background: #fff;
    color: var(--wa-ink);
    min-width: 8.5rem;
}

.wa-kpis {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.65rem;
}

@media (min-width: 640px) {
    .wa-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}

@media (min-width: 1100px) {
    .wa-kpis { grid-template-columns: repeat(6, minmax(0, 1fr)); }
}

.wa-kpi {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    padding: 0.85rem 0.9rem;
    border-radius: 12px;
    border: 1px solid var(--wa-line);
    background: linear-gradient(180deg, #fff, #fafaf9);
    text-align: left;
    cursor: pointer;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
}

.wa-kpi:hover {
    border-color: rgba(15, 118, 110, 0.35);
    box-shadow: 0 6px 18px rgba(28, 25, 23, 0.05);
}

.wa-kpi.is-active {
    border-color: rgba(15, 118, 110, 0.45);
    box-shadow: inset 0 0 0 1px rgba(15, 118, 110, 0.2);
}

.wa-kpi__icon {
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 0.85rem;
    flex-shrink: 0;
    background: var(--wa-soft);
    color: var(--wa-muted);
}

.wa-kpi.tone-winner .wa-kpi__icon { background: #d1fae5; color: #047857; }
.wa-kpi.tone-loser .wa-kpi__icon { background: #fee2e2; color: #b91c1c; }
.wa-kpi.tone-fatigued .wa-kpi__icon { background: #ffedd5; color: #b45309; }
.wa-kpi.tone-testing .wa-kpi__icon { background: #e0e7ff; color: #4338ca; }
.wa-kpi.tone-average .wa-kpi__icon { background: #f1f5f9; color: #475569; }
.wa-kpi.tone-total .wa-kpi__icon { background: rgba(15, 118, 110, 0.12); color: #0f766e; }

.wa-kpi__label {
    display: block;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--wa-muted);
}

.wa-kpi__value {
    display: block;
    margin-top: 0.15rem;
    font-size: 1.35rem;
    font-weight: 800;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
    line-height: 1;
}

.wa-section {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.wa-section__head {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
}

@media (min-width: 768px) {
    .wa-section__head {
        flex-direction: row;
        align-items: flex-end;
        justify-content: space-between;
    }
}

.wa-section__title {
    margin: 0;
    font-size: 1rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    display: flex;
    align-items: center;
    gap: 0.45rem;
}

.wa-section__title i { color: var(--wa-accent); font-size: 0.9rem; }

.wa-section__hint {
    margin: 0.2rem 0 0;
    font-size: 0.8rem;
    color: var(--wa-muted);
}

.wa-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.wa-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.32rem 0.65rem;
    border-radius: 999px;
    border: 1px solid var(--wa-line);
    background: #fff;
    font-size: 0.75rem;
    font-weight: 650;
    color: var(--wa-muted);
    cursor: pointer;
}

.wa-chip.is-active {
    background: rgba(15, 118, 110, 0.1);
    border-color: rgba(15, 118, 110, 0.35);
    color: #0f766e;
}

.wa-chip__n {
    font-variant-numeric: tabular-nums;
    font-size: 0.68rem;
    opacity: 0.85;
}

.wa-recs {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.wa-rec {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    gap: 0.85rem;
    justify-content: space-between;
    align-items: flex-start;
    padding: 0.95rem 1rem 0.95rem 1.15rem;
    border-radius: 12px;
    border: 1px solid var(--wa-line);
    background: #fff;
    overflow: hidden;
}

.wa-rec__rail {
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 4px;
    background: #a8a29e;
}

.wa-rec--pause .wa-rec__rail { background: #b91c1c; }
.wa-rec--scale .wa-rec__rail { background: #0f766e; }
.wa-rec--refresh .wa-rec__rail { background: #b45309; }

.wa-rec__top {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
    margin-bottom: 0.35rem;
}

.wa-rec__action {
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--wa-muted);
}

.wa-rec__name {
    margin: 0;
    font-size: 0.98rem;
    font-weight: 750;
    letter-spacing: -0.02em;
}

.wa-rec__path {
    margin: 0.2rem 0 0;
    font-size: 0.78rem;
    color: var(--wa-muted);
}

.wa-rec__metrics {
    display: flex;
    flex-wrap: wrap;
    gap: 0.55rem 0.9rem;
    margin-top: 0.55rem;
    font-size: 0.8rem;
    font-variant-numeric: tabular-nums;
}

.wa-rec__metrics em {
    font-style: normal;
    font-size: 0.65rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--wa-muted);
    margin-right: 0.25rem;
}

.wa-rec__reason {
    margin: 0.5rem 0 0;
    font-size: 0.78rem;
    color: #57534e;
    line-height: 1.4;
    max-width: 44rem;
}

.wa-rec__actions {
    display: flex;
    gap: 0.4rem;
    flex-shrink: 0;
    align-items: flex-start;
}

.wa-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.14rem 0.5rem;
    border-radius: 999px;
    font-size: 0.65rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    background: #f1f5f9;
    color: #475569;
}

.wa-badge.is-winner { background: #d1fae5; color: #065f46; }
.wa-badge.is-loser { background: #fee2e2; color: #991b1b; }
.wa-badge.is-fatigued { background: #ffedd5; color: #9a3412; }
.wa-badge.is-testing { background: #e0e7ff; color: #3730a3; }
.wa-badge.is-average { background: #f1f5f9; color: #475569; }

.wa-table-wrap {
    overflow-x: auto;
    border: 1px solid var(--wa-line);
    border-radius: 12px;
    background: #fff;
}

.wa-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.84rem;
}

.wa-table th {
    text-align: left;
    padding: 0.7rem 0.85rem;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--wa-muted);
    background: #fafaf9;
    border-bottom: 1px solid var(--wa-line);
    white-space: nowrap;
}

.wa-table td {
    padding: 0.75rem 0.85rem;
    border-bottom: 1px solid #f5f5f4;
    vertical-align: middle;
}

.wa-table tbody tr:last-child td { border-bottom: 0; }

.wa-row:hover { background: #fafaf9; }
.wa-row.is-winner { box-shadow: inset 3px 0 0 #34d399; }
.wa-row.is-loser { box-shadow: inset 3px 0 0 #f87171; }
.wa-row.is-fatigued { box-shadow: inset 3px 0 0 #fb923c; }
.wa-row.is-testing { box-shadow: inset 3px 0 0 #818cf8; }

.wa-adname {
    font-weight: 700;
    letter-spacing: -0.01em;
    max-width: 16rem;
}

.wa-adpath {
    margin-top: 0.15rem;
    font-size: 0.72rem;
    color: var(--wa-muted);
    max-width: 16rem;
}

.wa-cpa { font-weight: 700; color: #44403c; }
.wa-roas { font-weight: 750; }
.wa-roas.is-good { color: #047857; }

.wa-insight {
    display: inline-block;
    max-width: 18rem;
    font-size: 0.75rem;
    color: #57534e;
}

.wa-empty {
    text-align: center;
    padding: 2.25rem 1.25rem;
    border: 1px dashed var(--wa-line);
    border-radius: 12px;
    background: #fafaf9;
}

.wa-empty__icon {
    width: 3rem;
    height: 3rem;
    margin: 0 auto 0.75rem;
    display: grid;
    place-items: center;
    border-radius: 999px;
    background: rgba(15, 118, 110, 0.1);
    color: var(--wa-accent);
    font-size: 1.15rem;
}

.wa-empty h4 {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 800;
}

.wa-empty p {
    margin: 0.4rem auto 0;
    max-width: 26rem;
    color: var(--wa-muted);
    font-size: 0.88rem;
    line-height: 1.45;
}

.wa-empty code {
    font-size: 0.78rem;
    padding: 0.1rem 0.35rem;
    border-radius: 4px;
    background: #fff;
    border: 1px solid var(--wa-line);
}

.wa-hide-sm,
.wa-hide-md,
.wa-hide-lg { display: none; }

@media (min-width: 640px) {
    .wa-hide-sm { display: table-cell; }
}

@media (min-width: 900px) {
    .wa-hide-md { display: table-cell; }
}

@media (min-width: 1200px) {
    .wa-hide-lg { display: table-cell; }
}

</style>
