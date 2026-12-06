<template>
    <div class="ch-winners">
        <div class="ch-panel__head">
            <div class="min-w-0">
                <h2 class="ch-panel__title">Winning ads</h2>
                <p class="ch-panel__hint">
                    Live Meta Insights first, then detect.
                    Suggestions only — nothing auto-pauses or scales until admin Approve.
                    Meta ROAS ≠ Store ROAS.
                    <template v-if="board.synced_at">
                        · as of {{ formatSynced(board.synced_at) }}
                        <span v-if="board.stale" class="ch-winners__stale"> · stale — refresh</span>
                    </template>
                </p>
            </div>
            <div class="ch-panel__head-actions">
                <select v-model="localWindow" class="ch-winners__window" @change="$emit('change-window', localWindow)">
                    <option value="7d">7 days</option>
                    <option value="14d">14 days</option>
                    <option value="30d">30 days</option>
                </select>
                <button
                    type="button"
                    class="ch-btn ch-btn--meta ch-btn--sm"
                    :disabled="refreshing"
                    @click="$emit('refresh')"
                >
                    <i class="fa-brands fa-meta"></i>
                    <span>{{ refreshing ? 'Fetching…' : 'Refresh & Detect' }}</span>
                </button>
            </div>
        </div>

        <div class="ch-winners__kpis">
            <div class="ch-kpi" v-for="kpi in kpiCards" :key="kpi.key">
                <span class="ch-kpi__label">{{ kpi.label }}</span>
                <strong class="ch-kpi__value" :class="kpi.class">{{ kpi.value }}</strong>
            </div>
        </div>

        <div v-if="(board.recommendations || []).length" class="ch-winners__recs">
            <h3 class="ch-panel__title" style="font-size:1rem;margin-bottom:0.5rem">
                Suggestions for admin — Approve to apply, or Dismiss
            </h3>
            <article
                v-for="rec in board.recommendations"
                :key="'rec-' + rec.id"
                class="ch-winners__rec"
            >
                <div class="min-w-0">
                    <div class="ch-winners__rec-top">
                        <span class="ch-verdict" :class="'is-' + rec.status">{{ rec.status }}</span>
                        <strong class="truncate">{{ rec.meta_ad_name || rec.meta_ad_id }}</strong>
                    </div>
                    <p class="ch-panel__hint" style="margin:0.25rem 0 0">
                        {{ recActionLabel(rec.recommendation) }}
                        · Meta ROAS {{ formatRoas(rec.meta_roas) }}
                        · Store ROAS {{ formatRoas(rec.store_roas) }}
                        · {{ formatMoney(rec.spend) }} spend
                    </p>
                    <p v-if="(rec.reasons || [])[0]" class="ch-winners__reason">{{ rec.reasons[0] }}</p>
                </div>
                <div class="ch-winners__rec-actions">
                    <button type="button" class="ch-btn ch-btn--primary ch-btn--sm" @click="$emit('approve', rec)">
                        Approve
                    </button>
                    <button type="button" class="ch-btn ch-btn--soft ch-btn--sm" @click="$emit('dismiss', rec)">
                        Dismiss
                    </button>
                </div>
            </article>
        </div>

        <div class="ch-table-wrap" style="margin-top:1rem">
            <table class="ch-table ch-table--compact">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Ad</th>
                        <th class="text-right">Spend</th>
                        <th class="text-right hidden sm:table-cell">Purchases</th>
                        <th class="text-right">Meta ROAS</th>
                        <th class="text-right hidden md:table-cell">Store ROAS</th>
                        <th class="text-right hidden lg:table-cell">CTR</th>
                        <th class="hidden md:table-cell">Why</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="ad in board.ads || []" :key="'wad-' + ad.id">
                        <td>
                            <span class="ch-verdict" :class="'is-' + ad.status">{{ ad.status }}</span>
                        </td>
                        <td>
                            <div class="font-medium truncate" :title="ad.meta_ad_name">{{ ad.meta_ad_name || ad.meta_ad_id }}</div>
                            <div class="ch-panel__hint truncate">{{ ad.campaign_name || '—' }} · {{ ad.adset_name || 'ad set' }}</div>
                        </td>
                        <td class="text-right tabular-nums">{{ formatMoney(ad.spend) }}</td>
                        <td class="text-right tabular-nums hidden sm:table-cell">{{ ad.purchases }}</td>
                        <td class="text-right tabular-nums font-bold" :class="(ad.meta_roas || 0) >= 1 ? 'text-emerald-700' : ''">
                            {{ formatRoas(ad.meta_roas) }}
                        </td>
                        <td class="text-right tabular-nums hidden md:table-cell">{{ formatRoas(ad.store_roas) }}</td>
                        <td class="text-right tabular-nums hidden lg:table-cell">
                            {{ ad.ctr != null ? ad.ctr.toFixed(2) + '%' : '—' }}
                        </td>
                        <td class="hidden md:table-cell">
                            <span class="ch-winners__reason truncate" :title="(ad.reasons || []).join(' ')">
                                {{ (ad.reasons || [])[0] || '—' }}
                            </span>
                        </td>
                    </tr>
                    <tr v-if="board.needs_migrate">
                        <td colspan="8" class="ch-empty-cell">
                            Tables missing on server. Run
                            <code>php artisan migrate --force</code>
                            then click <strong>Refresh &amp; Detect</strong>.
                        </td>
                    </tr>
                    <tr v-else-if="!(board.ads || []).length">
                        <td colspan="8" class="ch-empty-cell">
                            No verdicts yet. Click <strong>Refresh &amp; Detect</strong> to live-fetch Meta ad Insights.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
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
    emits: ['refresh', 'approve', 'dismiss', 'change-window'],
    data() {
        return { localWindow: this.window };
    },
    watch: {
        window(v) {
            this.localWindow = v;
        },
    },
    computed: {
        kpiCards() {
            const s = this.board.summary || {};
            return [
                { key: 'winner', label: 'Winners', value: s.winner || 0, class: 'text-emerald-700' },
                { key: 'loser', label: 'Losers', value: s.loser || 0, class: 'text-rose-700' },
                { key: 'fatigued', label: 'Fatigued', value: s.fatigued || 0, class: 'text-amber-700' },
                { key: 'testing', label: 'Testing', value: s.testing || 0, class: '' },
                { key: 'total', label: 'Ads scored', value: s.total || 0, class: '' },
            ];
        },
    },
    methods: {
        formatRoas(v) {
            if (v == null || Number.isNaN(Number(v))) return '—';
            return Number(v).toFixed(2) + 'x';
        },
        formatSynced(iso) {
            try {
                return new Date(iso).toLocaleString();
            } catch (e) {
                return iso;
            }
        },
        recActionLabel(rec) {
            if (rec === 'pause') return 'Suggest: pause this losing ad';
            if (rec === 'scale') return 'Suggest: scale winner (+20% ad set budget)';
            if (rec === 'refresh') return 'Suggest: refresh fatigued creative';
            return rec || 'Keep watching';
        },
    },
};
</script>

<style scoped>
.ch-winners__kpis {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
    gap: 0.65rem;
    margin: 0.75rem 0 1rem;
}
.ch-winners__window {
    border: 1px solid rgba(15, 23, 42, 0.12);
    border-radius: 8px;
    padding: 0.35rem 0.55rem;
    font-size: 0.85rem;
    background: #fff;
}
.ch-winners__stale {
    color: #b45309;
    font-weight: 600;
}
.ch-winners__recs {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    margin-bottom: 0.5rem;
}
.ch-winners__rec {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    justify-content: space-between;
    align-items: flex-start;
    padding: 0.75rem 0.85rem;
    border: 1px solid rgba(15, 23, 42, 0.08);
    border-radius: 10px;
    background: rgba(248, 250, 252, 0.9);
}
.ch-winners__rec-top {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    min-width: 0;
}
.ch-winners__rec-actions {
    display: flex;
    gap: 0.4rem;
    flex-shrink: 0;
}
.ch-winners__reason {
    margin: 0.2rem 0 0;
    font-size: 0.78rem;
    color: #64748b;
    max-width: 42rem;
}
.ch-verdict {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.45rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    background: #e2e8f0;
    color: #334155;
}
.ch-verdict.is-winner { background: #d1fae5; color: #065f46; }
.ch-verdict.is-loser { background: #fee2e2; color: #991b1b; }
.ch-verdict.is-fatigued { background: #fef3c7; color: #92400e; }
.ch-verdict.is-testing { background: #e0e7ff; color: #3730a3; }
.ch-verdict.is-average { background: #f1f5f9; color: #475569; }
</style>
