<template>
    <LoadingComponent :props="loading" />

    <div class="col-12">
        <div ref="campaignHubRoot" class="ch-hub">
            <!-- Hero header -->
            <header ref="campaignHubHero" class="ch-hero">
                <div class="ch-hero__copy min-w-0">
                    <p class="ch-kicker">
                        <template v-if="plannerOpen && plannerFocusAdId">Meta · Ad editor</template>
                        <template v-else-if="plannerOpen && plannerFocusAdsetId">Meta · Ad set editor</template>
                        <template v-else-if="plannerOpen">Meta · Ad set planner</template>
                        <template v-else-if="editorOpen">Campaign workspace</template>
                        <template v-else>Growth workspace</template>
                    </p>
                    <h1 class="ch-title">
                        <template v-if="plannerOpen && plannerFocusAdId">
                            {{ plannerFocusedAd?.name || 'Edit ad' }}
                        </template>
                        <template v-else-if="plannerOpen && plannerFocusAdset">
                            {{ plannerFocusAdset.name || 'Edit ad set' }}
                        </template>
                        <template v-else-if="plannerOpen">{{ plannerCampaign?.name || 'Plan ad sets' }}</template>
                        <template v-else-if="editorOpen">{{ form.id ? 'Edit campaign' : 'New campaign' }}</template>
                        <template v-else>{{ $t('menu.campaigns') || 'Campaigns' }}</template>
                    </h1>
                    <p class="ch-sub">
                        <template v-if="plannerOpen && plannerFocusAdId">
                            Only this ad — enable/pause and review status. Other ads stay hidden.
                        </template>
                        <template v-else-if="plannerOpen && plannerFocusAdsetId">
                            Editing this ad set only — other ad sets are hidden until you go back.
                        </template>
                        <template v-else-if="plannerOpen">
                            Review each ad set, merge products, edit audience & budget — then push drafts to Meta as PAUSED.
                        </template>
                        <template v-else-if="editorOpen">
                            Set name, objective & products — budgets and landing pages are configured per ad set.
                        </template>
                        <template v-else>
                            Launch Meta ads, track ROAS, recover carts, sync audiences & catalog — one place.
                        </template>
                    </p>
                </div>

                <div class="ch-hero__actions">
                    <template v-if="plannerOpen">
                        <button type="button" class="ch-btn ch-btn--soft" @click="plannerBack">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>{{ plannerFocusAdsetId ? 'Back' : 'Back to list' }}</span>
                        </button>
                        <button
                            v-if="plannerFocusAdsetId"
                            type="button"
                            class="ch-btn ch-btn--soft"
                            @click="clearPlannerFocus"
                        >
                            <span>All ad sets</span>
                        </button>
                        <button
                            v-if="!plannerFocusAdsetId"
                            type="button"
                            class="ch-btn ch-btn--soft"
                            @click="rebuildPlanner(true)"
                        >
                            <i class="fa-solid fa-rotate"></i>
                            <span>Reset 1:1</span>
                        </button>
                        <button
                            type="button"
                            class="ch-btn ch-btn--meta"
                            :disabled="!plannerDrafts.length"
                            @click="confirmPushFromPlanner"
                        >
                            <i class="fa-solid fa-paper-plane"></i>
                            <span>Push {{ plannerDrafts.length }} draft{{ plannerDrafts.length === 1 ? '' : 's' }}</span>
                        </button>
                    </template>
                    <template v-else-if="editorOpen">
                        <button type="button" class="ch-btn ch-btn--soft" @click="closeDrawer">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Back to list</span>
                        </button>
                        <button
                            v-if="!form.id"
                            type="button"
                            class="ch-btn ch-btn--soft"
                            @click="fillDummyForm"
                        >
                            <i class="lab lab-line-flash"></i>
                            <span>Fill dummy</span>
                        </button>
                        <button type="button" class="ch-btn ch-btn--primary" @click="saveCampaign">
                            <i class="lab lab-fill-save"></i>
                            <span>Save campaign</span>
                        </button>
                    </template>
                    <template v-else>
                        <div
                            class="ch-meta-pill"
                            :class="metaPillClass"
                            @click="checkMetaStatus"
                            role="button"
                            tabindex="0"
                        >
                            <span class="ch-meta-pill__dot"></span>
                            <span class="ch-meta-pill__text">
                                <template v-if="!metaStatus.checked">Check Meta</template>
                                <template v-else-if="metaStatus.ok && metaStatus.billingReady">Meta · billing ready</template>
                                <template v-else-if="metaStatus.ok">Meta · billing needed</template>
                                <template v-else>Meta issue</template>
                            </span>
                        </div>

                        <div class="ch-date-range">
                            <label class="ch-date-range__label">From</label>
                            <input type="date" v-model="from" class="ch-date-range__input" @change="refreshActive" />
                            <label class="ch-date-range__label">To</label>
                            <input type="date" v-model="to" class="ch-date-range__input" @change="refreshActive" />
                        </div>

                        <template v-if="activeTab === 'campaigns'">
                            <button type="button" class="ch-btn ch-btn--soft" @click="createDummyCampaign">
                                <i class="lab lab-line-flash"></i>
                                <span>Dummy campaign</span>
                            </button>
                            <button type="button" class="ch-btn ch-btn--primary" @click="openCreate">
                                <i class="lab lab-line-plus"></i>
                                <span>New campaign</span>
                            </button>
                        </template>
                        <template v-else-if="activeTab === 'overview' || activeTab === 'performance' || activeTab === 'product-pnl'">
                            <button type="button" class="ch-btn ch-btn--meta" @click="syncMetaSpendThenPnL">
                                <i class="fa-brands fa-meta"></i>
                                <span>Sync Meta spend</span>
                            </button>
                        </template>
                        <template v-else-if="activeTab === 'winners'">
                            <button
                                type="button"
                                class="ch-btn ch-btn--meta"
                                :disabled="winningRefreshing"
                                @click="refreshWinningAds"
                            >
                                <i class="fa-brands fa-meta"></i>
                                <span>{{ winningRefreshing ? 'Fetching…' : 'Refresh & Detect' }}</span>
                            </button>
                        </template>
                    </template>
                </div>
            </header>

            <!-- Tabs (hidden while editing / planning) -->
            <nav v-show="!workspaceOpen" class="ch-tabs" aria-label="Campaign sections">
                <button
                    v-for="tab in tabs"
                    :key="tab.id"
                    type="button"
                    class="ch-tab"
                    :class="{ 'is-active': activeTab === tab.id }"
                    @click="switchTab(tab.id)"
                >
                    <i :class="tab.icon"></i>
                    <span>{{ tab.label }}</span>
                </button>
            </nav>

            <!-- CAMPAIGN EDITOR (full section, not modal) -->
            <section v-if="editorOpen" class="ch-panel ch-editor" aria-labelledby="campaign-editor-title">
                <form class="ch-editor__form" @submit.prevent="saveCampaign">
                    <div class="ch-editor__layout">
                        <div class="ch-editor__main">
                            <section class="ch-form-section">
                                <h2 id="campaign-editor-title" class="ch-form-section__title">Basics</h2>
                                <p class="ch-panel__hint" style="margin-top:-0.35rem;margin-bottom:0.85rem">
                                    Campaign shell only — landing page, budget &amp; audience live on each ad set.
                                </p>
                                <div class="ch-form-grid ch-form-grid--2">
                                    <div class="ch-field ch-field--full">
                                        <label for="campaign_name">Name</label>
                                        <input id="campaign_name" v-model="form.name" required />
                                    </div>
                                    <div class="ch-field">
                                        <label for="campaign_objective">Objective</label>
                                        <select id="campaign_objective" v-model="form.objective">
                                            <option
                                                v-for="opt in objectiveOptions"
                                                :key="opt.value"
                                                :value="opt.value"
                                            >
                                                {{ opt.label }}
                                            </option>
                                        </select>
                                    </div>
                                    <div class="ch-field">
                                        <label for="campaign_channel">Channel</label>
                                        <select id="campaign_channel" v-model="form.channel">
                                            <option value="meta">Meta (Facebook/IG)</option>
                                            <option value="google">Google Ads</option>
                                            <option value="tiktok">TikTok</option>
                                            <option value="other">Other</option>
                                        </select>
                                    </div>
                                    <div class="ch-field">
                                        <label for="campaign_status">Status</label>
                                        <select id="campaign_status" v-model="form.status">
                                            <option value="draft">Draft</option>
                                            <option value="active">Active</option>
                                            <option value="paused">Paused</option>
                                            <option value="completed">Completed</option>
                                        </select>
                                    </div>
                                </div>
                            </section>
                        </div>

                        <aside class="ch-editor__aside">
                            <section class="ch-form-section ch-form-section--products">
                                <div class="ch-form-section__head">
                                    <div>
                                        <h2 class="ch-form-section__title">Products</h2>
                                        <p class="ch-panel__hint">
                                            Select products for this campaign. Landing page &amp; creatives are set in the ad set planner.
                                        </p>
                                    </div>
                                    <div class="ch-toolbar">
                                        <span class="ch-pill-count" v-if="selectedProducts.length">{{ selectedProducts.length }} selected</span>
                                    </div>
                                </div>

                                <div class="ch-selected-products" v-if="selectedProducts.length">
                                    <article
                                        v-for="p in selectedProducts"
                                        :key="'sel-' + p.id"
                                        class="ch-selected-product"
                                    >
                                        <img :src="p.cover || p.thumb" :alt="p.name" />
                                        <div class="min-w-0">
                                            <strong class="truncate block">{{ p.name }}</strong>
                                        </div>
                                        <button type="button" class="ch-icon-btn" aria-label="Remove" @click.stop="removeSelectedProduct(p.id)">
                                            <i class="fa-solid fa-xmark"></i>
                                        </button>
                                    </article>
                                </div>

                                <div class="ch-product-search">
                                    <input
                                        v-model="productSearch"
                                        type="search"
                                        placeholder="Search products by name or SKU…"
                                        @input="onProductSearch"
                                    />
                                </div>

                                <div class="ch-product-list ch-product-list--editor" v-if="productResults.length">
                                    <button
                                        v-for="p in productResults"
                                        :key="'pick-' + p.id"
                                        type="button"
                                        class="ch-product-row"
                                        :class="{ 'is-selected': isProductSelected(p.id) }"
                                        @click="toggleProduct(p)"
                                    >
                                        <div class="ch-product-row__media">
                                            <img :src="p.thumb || p.cover" :alt="p.name" />
                                        </div>
                                        <div class="ch-product-row__body min-w-0">
                                            <strong class="truncate block">{{ p.name }}</strong>
                                            <span class="ch-product-row__meta">
                                                <template v-if="p.sale_price">{{ formatMoney(p.sale_price) }} · </template>
                                                {{ formatMoney(p.selling_price) }}
                                                <template v-if="(p.videos || []).length"> · Video</template>
                                                <template v-if="p.meta_sync?.sync_status"> · {{ p.meta_sync.sync_status }}</template>
                                            </span>
                                        </div>
                                        <span v-if="isProductSelected(p.id)" class="ch-product-row__check" aria-hidden="true">
                                            <i class="fa-solid fa-check"></i>
                                        </span>
                                    </button>
                                </div>
                                <p v-else-if="productSearchLoading" class="ch-panel__hint">Loading products…</p>
                                <p v-else class="ch-panel__hint">No products found. Try another search.</p>
                            </section>
                        </aside>
                    </div>

                    <div class="ch-editor__foot">
                        <button type="button" class="ch-btn ch-btn--soft" @click="closeDrawer">Cancel</button>
                        <button
                            v-if="!form.id"
                            type="button"
                            class="ch-btn ch-btn--soft"
                            @click="fillDummyForm"
                        >
                            Fill dummy data
                        </button>
                        <button type="submit" class="ch-btn ch-btn--primary">Save campaign</button>
                    </div>
                </form>
            </section>

            <!-- AD SET PLANNER (full section, not modal) -->
            <section
                v-if="plannerOpen"
                ref="plannerSection"
                class="ch-panel ch-planner"
                aria-labelledby="planner-workspace-title"
            >
                <div class="ch-planner__layout">
                    <aside class="ch-planner__rail" aria-label="Planner summary">
                        <p class="ch-planner__rail-kicker">
                            <template v-if="plannerFocusAdId">Single ad</template>
                            <template v-else-if="plannerFocusAdsetId">Single ad set</template>
                            <template v-else>Before Meta push</template>
                        </p>
                        <h2 id="planner-workspace-title" class="ch-planner__rail-title">
                            <template v-if="plannerFocusAdId">Ad editor</template>
                            <template v-else-if="plannerFocusAdsetId">Ad set editor</template>
                            <template v-else>Ad set plan</template>
                        </h2>
                        <p class="ch-planner__rail-copy">
                            <template v-if="plannerFocusAdId">
                                Only this Meta ad is open. Use Enable/Pause here, or open the ad set editor for creatives.
                            </template>
                            <template v-else-if="plannerFocusAdsetId">
                                Only this ad set is open — edit audience, budget, creatives &amp; ads without the rest of the campaign.
                            </template>
                            <template v-else>
                            Default is 1 product = 1 ad set. Merge products, tweak audience &amp; budget, then push drafts as PAUSED.
                            </template>
                        </p>
                        <div class="ch-planner__stats">
                            <div class="ch-planner__stat">
                                <span>Drafts</span>
                                <strong>{{ plannerDrafts.length }}</strong>
                            </div>
                            <div class="ch-planner__stat">
                                <span>On Meta</span>
                                <strong>{{ plannerPushed.length }}</strong>
                            </div>
                            <div class="ch-planner__stat">
                                <span>{{ plannerFocusAdsetId ? 'Showing' : 'Total sets' }}</span>
                                <strong>{{ plannerAdsets.length }}</strong>
                            </div>
                        </div>
                        <div class="ch-planner__rail-actions">
                            <button
                                v-if="plannerFocusAdsetId"
                                type="button"
                                class="ch-btn ch-btn--soft"
                                @click="clearPlannerFocus"
                            >
                                <i class="fa-solid fa-layer-group"></i>
                                <span>All ad sets</span>
                            </button>
                            <button
                                v-if="!plannerFocusAdsetId"
                                type="button"
                                class="ch-btn ch-btn--soft"
                                @click="rebuildPlanner(true)"
                            >
                                <i class="fa-solid fa-diagram-project"></i>
                                <span>Reset 1:1 plan</span>
                            </button>
                            <button type="button" class="ch-btn ch-btn--soft" @click="rebuildPlanner(false)">
                                <i class="fa-solid fa-rotate"></i>
                                <span>Refresh</span>
                            </button>
                            <button
                                v-if="plannerCampaign?.external_campaign_id"
                                type="button"
                                class="ch-btn ch-btn--soft"
                                @click="syncAdsets(plannerCampaign)"
                            >
                                <i class="fa-solid fa-cloud-arrow-down"></i>
                                <span>Sync from Meta</span>
                            </button>
                        </div>
                        <p class="ch-planner__rail-note">
                            <template v-if="plannerFocusAdsetId">
                                Other ad sets are hidden. Use All ad sets to manage the full campaign plan.
                            </template>
                            <template v-else>
                            Pushed sets stay editable here for products/status; new drafts need Push again.
                            </template>
                        </p>
                    </aside>

                    <div class="ch-planner__main">
                        <div class="ch-planner__toolbar">
                            <div class="ch-planner__toolbar-copy">
                                <h3 class="ch-planner__section-title">
                                    <template v-if="plannerFocusAdId">Ad</template>
                                    <template v-else-if="plannerFocusAdsetId">Ad set</template>
                                    <template v-else>Ad sets</template>
                                </h3>
                                <p class="ch-panel__hint" style="margin:0">
                                    <template v-if="plannerFocusAdId">
                                        Focused on 1 ad · other ads hidden
                                    </template>
                                    <template v-else-if="plannerFocusAdsetId">
                                        Focused on 1 ad set · {{ plannerDrafts.length }} draft · {{ plannerPushed.length }} on Meta
                                    </template>
                                    <template v-else>
                                    {{ plannerDrafts.length }} ready to push · {{ plannerPushed.length }} already on Meta
                                    </template>
                                </p>
                            </div>
                            <button
                                type="button"
                                class="ch-btn ch-btn--meta"
                                :disabled="!plannerDrafts.length"
                                @click="confirmPushFromPlanner"
                            >
                                <i class="fa-solid fa-paper-plane"></i>
                                <span>Push {{ plannerDrafts.length }} draft{{ plannerDrafts.length === 1 ? '' : 's' }}</span>
                            </button>
                        </div>

                        <div class="ch-planner__list">
                            <article
                                v-for="a in plannerAdsets"
                                :key="'plan-' + a.id"
                                class="ch-plan-card"
                                :class="{ 'is-pushed': !a.is_draft && a.external_adset_id, 'is-editing': plannerEditId === a.id }"
                            >
                                <div class="ch-plan-card__top">
                                    <div class="ch-thumb-stack ch-thumb-stack--lg" aria-hidden="true">
                                        <img
                                            v-for="(src, ti) in adsetThumbList(a).slice(0, 3)"
                                            :key="'pthumb-' + a.id + '-' + ti"
                                            :src="src"
                                            alt=""
                                        />
                                        <span
                                            v-if="!adsetThumbList(a).length"
                                            class="ch-thumb-stack__empty"
                                        >
                                            <i class="fa-regular fa-image"></i>
                                        </span>
                                    </div>
                                    <div class="min-w-0">
                                        <input
                                            v-if="plannerEditId === a.id"
                                            v-model="plannerEditForm.name"
                                            class="ch-plan-card__name-input"
                                        />
                                        <h4 v-else class="ch-plan-card__title">{{ a.name }}</h4>
                                        <p class="ch-plan-card__meta">
                                            <span :class="a.external_adset_id ? adsetLiveClass(a) : 'is-draft'">
                                                {{ a.external_adset_id ? ('On Meta · ' + adsetLiveLabel(a)) : 'Draft' }}
                                            </span>
                                            · Budget {{ formatMoney(a.daily_budget) }}/day
                                            · Margin {{ formatMoney(a.margin) }}
                                            · Max CPA {{ formatMoney(a.max_cpa) }}
                                            · {{ bidSummary(a) }}
                                            · {{ placementSummary(a) }}
                                            · CTA {{ ctaSummary(a) }}
                                            · {{ formatSummary(a) }}
                                            · Tracking UTM
                                            <template v-if="a.external_adset_id">
                                                · {{ visibleMetaAds(a.meta_ads).length }} Meta ad(s)
                                                · {{ visibleMetaAds(a.meta_ads).filter((ad) => metaAdIsActive(ad)).length }} live
                                            </template>
                                        </p>
                                    </div>
                                    <div class="ch-plan-card__actions">
                                        <button type="button" class="ch-btn ch-btn--soft ch-btn--sm" @click="togglePlannerEdit(a)">
                                            {{ plannerEditId === a.id ? 'Close edit' : 'Edit' }}
                                        </button>
                                        <template v-if="a.external_adset_id">
                                            <button
                                                v-if="!plannerFocusAdId"
                                                type="button"
                                                class="ch-btn ch-btn--ghost ch-btn--sm"
                                                @click="togglePlannerAdsPanel(a)"
                                            >
                                                {{ plannerAdsPanelOpen(a) ? 'Hide ads' : 'Ads' }}
                                            </button>
                                            <button
                                                v-if="!adsetIsConfiguredActive(a)"
                                                type="button"
                                                class="ch-btn ch-btn--primary ch-btn--sm"
                                                @click="setAdsetStatus(plannerCampaign, a, 'ACTIVE')"
                                            >
                                                Enable
                                            </button>
                                            <button
                                                v-else
                                                type="button"
                                                class="ch-btn ch-btn--soft ch-btn--sm"
                                                @click="setAdsetStatus(plannerCampaign, a, 'PAUSED')"
                                            >
                                                Pause
                                            </button>
                                        </template>
                                        <button
                                            type="button"
                                            class="ch-btn ch-btn--soft ch-btn--sm"
                                            title="Copy or move this ad set"
                                            @click="openRelocatePicker(a, 'copy')"
                                        >
                                            Copy / Move
                                        </button>
                                        <button
                                            type="button"
                                            class="ch-btn ch-btn--danger ch-btn--sm"
                                            @click="destroyAdset(plannerCampaign, a)"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </div>

                                <div
                                    v-if="a.external_adset_id && plannerAdsPanelOpen(a)"
                                    class="ch-campaign-ads ch-campaign-ads--planner"
                                >
                                    <div
                                        v-for="(ad, adIdx) in plannerVisibleAds(a)"
                                        :key="'pad-' + a.id + '-' + ad.id"
                                        class="ch-campaign-ad"
                                    >
                                        <div class="ch-thumb-stack ch-thumb-stack--sm" aria-hidden="true">
                                            <img
                                                v-if="metaAdThumb(ad, a, adIdx)"
                                                :src="metaAdThumb(ad, a, adIdx)"
                                                alt=""
                                            />
                                            <span v-else class="ch-thumb-stack__empty">
                                                <i class="fa-regular fa-image"></i>
                                            </span>
                                        </div>
                                        <div class="ch-campaign-ad__info min-w-0">
                                            <strong class="truncate">{{ ad.name || ('Ad ' + ad.id) }}</strong>
                                            <span :class="metaAdLiveClass(ad)">
                                                {{ metaAdLiveLabel(ad) }}
                                                <template v-if="ad.id"> · #{{ shortMetaId(ad.id) }}</template>
                                            </span>
                                        </div>
                                        <button
                                            v-if="!plannerFocusAdId"
                                            type="button"
                                            class="ch-btn ch-btn--ghost ch-btn--sm"
                                            @click="focusPlannerAd(a, ad)"
                                        >
                                            Open
                                        </button>
                                        <button
                                            v-if="!metaAdIsActive(ad)"
                                            type="button"
                                            class="ch-btn ch-btn--primary ch-btn--sm"
                                            @click="setMetaAdStatus(plannerCampaign, a, ad, 'ACTIVE')"
                                        >
                                            Enable
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            class="ch-btn ch-btn--soft ch-btn--sm"
                                            @click="setMetaAdStatus(plannerCampaign, a, ad, 'PAUSED')"
                                        >
                                            Pause
                                        </button>
                                    </div>
                                    <p v-if="!plannerVisibleAds(a).length" class="ch-campaign-ads__empty">
                                        No ads on Meta — deleted ads are cleared after Refresh.
                                    </p>
                                </div>

                                <div v-if="plannerEditId === a.id" class="ch-plan-edit">
                                    <div class="ch-form-grid ch-form-grid--3">
                                        <div class="ch-field ch-field--full">
                                            <label>Product landing path</label>
                                            <input
                                                v-model="plannerEditForm.landing_path"
                                                type="text"
                                                placeholder="/product/your-product-slug"
                                            />
                                            <p class="ch-panel__hint">
                                                Ad click URL path (product page). Default uses the product slug.
                                                <a
                                                    v-if="plannerEditForm.landing_path"
                                                    :href="landingPathPreviewUrl(plannerEditForm.landing_path)"
                                                    target="_blank"
                                                    rel="noopener"
                                                >Open preview</a>
                                            </p>
                                        </div>
                                        <div class="ch-field">
                                            <label>Daily budget</label>
                                            <input v-model.number="plannerEditForm.daily_budget" type="number" min="300" step="50" />
                                        </div>
                                        <div class="ch-field">
                                            <label>Bid strategy</label>
                                            <select v-model="plannerEditForm.bid_strategy">
                                                <option value="cost_cap">Cost per result goal</option>
                                                <option value="lowest_cost">Lowest cost (no cap)</option>
                                            </select>
                                        </div>
                                        <div class="ch-field">
                                            <label>Cost per result (PKR)</label>
                                            <input
                                                v-model.number="plannerEditForm.cost_per_result_goal"
                                                type="number"
                                                min="0"
                                                step="50"
                                                :disabled="plannerEditForm.bid_strategy !== 'cost_cap'"
                                                :placeholder="a.max_cpa ? String(Math.round(a.max_cpa)) : 'e.g. 550'"
                                            />
                                            <p class="ch-panel__hint">
                                                Ads Manager “Cost per result goal”. Empty → uses Max CPA {{ formatMoney(a.max_cpa) }}.
                                            </p>
                                        </div>
                                        <div class="ch-field">
                                            <label>Age min</label>
                                            <input v-model.number="plannerEditForm.age_min" type="number" min="13" max="65" />
                                        </div>
                                        <div class="ch-field">
                                            <label>Age max (Advantage+ uses 65)</label>
                                            <input v-model.number="plannerEditForm.age_max" type="number" min="13" max="65" />
                                        </div>
                                        <div class="ch-field">
                                            <label>Gender</label>
                                            <select v-model="plannerEditForm.gender">
                                                <option value="all">All (Advantage)</option>
                                                <option value="1">Male lean</option>
                                                <option value="2">Female lean</option>
                                            </select>
                                        </div>
                                        <div class="ch-field">
                                            <label>Country</label>
                                            <input v-model="plannerEditForm.country" maxlength="2" />
                                        </div>
                                        <div class="ch-field">
                                            <label>Call to action</label>
                                            <select v-model="plannerEditForm.call_to_action">
                                                <option
                                                    v-for="opt in ctaOptions"
                                                    :key="opt.key"
                                                    :value="opt.key"
                                                >
                                                    {{ opt.label }}
                                                </option>
                                            </select>
                                        </div>
                                        <div class="ch-field">
                                            <label>Ad format</label>
                                            <select v-model="plannerEditForm.creative_format">
                                                <option value="multi">Many pictures — many ads</option>
                                                <option value="carousel">Carousel — many pics in 1 ad</option>
                                                <option value="one">One picture — one ad</option>
                                            </select>
                                        </div>
                                        <div class="ch-field ch-field--full">
                                            <label>Ad copy template</label>
                                            <select
                                                v-model="plannerEditForm.copy_template_id"
                                                @change="applyCopyTemplateToForm"
                                            >
                                                <option
                                                    v-for="tpl in adCopyTemplates"
                                                    :key="tpl.id"
                                                    :value="tpl.id"
                                                >
                                                    {{ tpl.label }}
                                                </option>
                                            </select>
                                            <p class="ch-panel__hint" v-pre>
                                                Tokens: {{name}} {{price}} {{old_price}} {{discount}} {{cta}}
                                            </p>
                                            <p class="ch-panel__hint">{{ selectedCopyTemplate?.blurb || '' }}</p>
                                        </div>
                                        <div class="ch-field ch-field--full">
                                            <label>Primary text</label>
                                            <textarea
                                                v-model="plannerEditForm.primary_text"
                                                rows="4"
                                                maxlength="2000"
                                                placeholder="Main ad text shown above the creative"
                                            />
                                        </div>
                                        <div class="ch-field">
                                            <label>Headline</label>
                                            <input
                                                v-model="plannerEditForm.headline"
                                                type="text"
                                                maxlength="40"
                                                placeholder="Short headline under the image"
                                            />
                                        </div>
                                        <div class="ch-field">
                                            <label>Link description</label>
                                            <input
                                                v-model="plannerEditForm.link_description"
                                                type="text"
                                                maxlength="30"
                                                placeholder="Grey line under headline"
                                            />
                                        </div>
                                        <div class="ch-field ch-field--full">
                                            <label>Placements</label>
                                            <label class="ch-placement-auto">
                                                <input
                                                    type="checkbox"
                                                    :checked="plannerEditForm.placement_automatic"
                                                    @change="setPlacementAutomatic($event.target.checked)"
                                                />
                                                Automatic (Advantage+ — Meta chooses · may include Audience Network)
                                            </label>
                                            <div
                                                v-if="!plannerEditForm.placement_automatic"
                                                class="ch-placement-presets"
                                            >
                                                <button
                                                    v-for="preset in placementPresets"
                                                    :key="preset.id"
                                                    type="button"
                                                    class="ch-btn ch-btn--soft ch-btn--sm"
                                                    @click="applyPlacementPreset(preset.id)"
                                                >
                                                    {{ preset.label }}
                                                </button>
                                            </div>
                                            <div
                                                class="ch-placement-grid"
                                                :class="{ 'is-disabled': plannerEditForm.placement_automatic }"
                                            >
                                                <label
                                                    v-for="opt in placementOptions"
                                                    :key="opt.key"
                                                    class="ch-placement-chip"
                                                    :class="{ 'is-avoid': opt.avoid }"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        :value="opt.key"
                                                        v-model="plannerEditForm.placements"
                                                        :disabled="plannerEditForm.placement_automatic"
                                                        @change="plannerEditForm.placements_manual = true"
                                                    />
                                                    <span>{{ opt.label }}</span>
                                                </label>
                                            </div>
                                            <p class="ch-panel__hint">
                                                Recommended: FB + IG only. Avoid Audience Network (low-quality / Eyecon-style apps).
                                            </p>
                                        </div>
                                    </div>
                                    <p class="ch-panel__hint">{{ a.budget_reason || a.targeting?.auto_note || '' }}</p>
                                    <div class="ch-plan-edit__actions">
                                        <button type="button" class="ch-btn ch-btn--primary ch-btn--sm" @click="savePlannerEdit(a)">
                                            Save targeting &amp; budget
                                        </button>
                                        <button
                                            v-if="a.external_adset_id"
                                            type="button"
                                            class="ch-btn ch-btn--meta ch-btn--sm"
                                            @click="savePlannerEdit(a, { syncMeta: true })"
                                        >
                                            Save &amp; apply to Meta
                                        </button>
                                        <button
                                            v-if="a.external_adset_id"
                                            type="button"
                                            class="ch-btn ch-btn--soft ch-btn--sm"
                                            @click="syncAdsetDelivery(a)"
                                        >
                                            Apply delivery to Meta
                                        </button>
                                    </div>
                                </div>

                                <div class="ch-plan-products">
                                    <div
                                        v-for="p in (a.products || [])"
                                        :key="'pp-' + a.id + '-' + p.id"
                                        class="ch-plan-prod"
                                    >
                                        <div class="ch-plan-prod__row">
                                            <img v-if="p.thumb" :src="p.thumb" :alt="p.name" />
                                            <div class="min-w-0">
                                                <strong class="truncate">{{ p.name }}</strong>
                                                <span>
                                                    List {{ formatMoney(p.selling_price) }}
                                                    <template v-if="a.effective_price">
                                                        · offer {{ formatMoney(a.effective_price) }}
                                                    </template>
                                                    · {{ creativeCountHint(a, p.id) }}
                                                </span>
                                                <span class="ch-plan-prod__landing truncate" :title="adsetProductLandingPath(a, p)">
                                                    Landing: {{ adsetProductLandingPath(a, p) }}
                                                </span>
                                            </div>
                                            <div class="ch-plan-prod__ops" v-if="!a.external_adset_id">
                                                <select
                                                    class="ch-plan-move"
                                                    :value="''"
                                                    @change="movePlannerProduct(a, p.id, $event)"
                                                >
                                                    <option value="" disabled>Move to…</option>
                                                    <option
                                                        v-for="other in movableAdsetOptions(a)"
                                                        :key="'mv-' + other.id"
                                                        :value="other.id"
                                                    >
                                                        {{ other.name }}
                                                    </option>
                                                </select>
                                                <button type="button" class="ch-btn ch-btn--ghost ch-btn--sm" @click="removePlannerProduct(a, p.id)">
                                                    Remove
                                                </button>
                                            </div>
                                        </div>

                                        <div
                                            v-if="productImageItems(p).length"
                                            class="ch-plan-prod-images"
                                        >
                                            <p class="ch-plan-prod-images__label">
                                                {{ creativeImagesLabel(a) }}
                                                <template v-if="a.external_adset_id">
                                                    — change images, then Update creatives on Meta
                                                </template>
                                            </p>
                                            <p
                                                v-if="effectiveCreativeCount(a, p.id) > 1"
                                                class="ch-plan-prod-images__hint"
                                            >
                                                Drag selected pics to set Meta order (1 = first ad / first carousel card)
                                            </p>
                                            <div class="ch-plan-prod-images__grid">
                                                <button
                                                    v-for="img in orderedProductImageItems(a, p)"
                                                    :key="'cimg-' + a.id + '-' + p.id + '-' + img.id"
                                                    type="button"
                                                    class="ch-plan-img"
                                                    :class="{
                                                        'is-selected': isCreativeImageSelected(a, p.id, img.id),
                                                        'is-dragging': isCreativeDragSource(a.id, p.id, img.id),
                                                        'is-drop-target': isCreativeDropTarget(a.id, p.id, img.id),
                                                    }"
                                                    :draggable="isCreativeImageSelected(a, p.id, img.id) && !(typeof img.id === 'string' && String(img.id).startsWith('url-'))"
                                                    :title="creativeImageDragTitle(a, p.id, img.id)"
                                                    @click="onCreativeImageClick(a, p.id, img.id)"
                                                    @dragstart="onCreativeDragStart($event, a, p.id, img.id)"
                                                    @dragover.prevent="onCreativeDragOver($event, a, p.id, img.id)"
                                                    @dragenter.prevent="onCreativeDragEnter($event, a, p.id, img.id)"
                                                    @drop.prevent="onCreativeDrop($event, a, p.id, img.id)"
                                                    @dragend="onCreativeDragEnd"
                                                >
                                                    <img :src="img.url" :alt="p.name" draggable="false" />
                                                    <span
                                                        v-if="creativeImageOrder(a, p.id, img.id)"
                                                        class="ch-plan-img__order"
                                                        aria-hidden="true"
                                                    >
                                                        {{ creativeImageOrder(a, p.id, img.id) }}
                                                    </span>
                                                    <span
                                                        v-if="isCreativeImageSelected(a, p.id, img.id)"
                                                        class="ch-plan-img__check"
                                                        aria-hidden="true"
                                                    >
                                                        <i class="fa-solid fa-check"></i>
                                                    </span>
                                                </button>
                                            </div>
                                        </div>
                                        <p v-else class="ch-panel__hint" style="margin:0.35rem 0 0">
                                            No gallery images on this product — cover will be used.
                                        </p>

                                        <div
                                            v-if="productUploadableVideos(p).length"
                                            class="ch-plan-prod-images"
                                        >
                                            <p class="ch-plan-prod-images__label">
                                                Product videos (uploaded) — select for Meta Reels/Feed video ads
                                            </p>
                                            <div class="ch-plan-prod-images__grid">
                                                <button
                                                    v-for="vid in productUploadableVideos(p)"
                                                    :key="'cvid-' + a.id + '-' + p.id + '-' + vid.id"
                                                    type="button"
                                                    class="ch-plan-img ch-plan-img--video"
                                                    :class="{
                                                        'is-selected': isCreativeVideoSelected(a, p.id, vid.id),
                                                    }"
                                                    :title="isCreativeVideoSelected(a, p.id, vid.id) ? 'Video selected' : 'Select video for Meta'"
                                                    @click="toggleCreativeVideo(a, p.id, vid.id)"
                                                >
                                                    <img
                                                        v-if="vid.thumbnail"
                                                        :src="vid.thumbnail"
                                                        :alt="p.name + ' video'"
                                                    />
                                                    <span v-else class="ch-plan-img__video-ph">
                                                        <i class="fa-solid fa-play"></i>
                                                    </span>
                                                    <span class="ch-plan-img__video-badge">Video</span>
                                                    <span
                                                        v-if="isCreativeVideoSelected(a, p.id, vid.id)"
                                                        class="ch-plan-img__check"
                                                        aria-hidden="true"
                                                    >
                                                        <i class="fa-solid fa-check"></i>
                                                    </span>
                                                </button>
                                            </div>
                                        </div>
                                        <p
                                            v-else-if="p.has_video"
                                            class="ch-panel__hint"
                                            style="margin:0.35rem 0 0"
                                        >
                                            Product has YouTube/link video only — upload an MP4 on the product to use in Meta ads.
                                        </p>
                                    </div>
                                    <div v-if="!a.external_adset_id" class="ch-plan-add">
                                        <select :value="''" @change="addPlannerProduct(a, $event)">
                                            <option value="" disabled>+ Add product…</option>
                                            <option
                                                v-for="p in availableProductsForAdset(a)"
                                                :key="'add-' + a.id + '-' + p.id"
                                                :value="p.id"
                                            >
                                                {{ p.name }}
                                            </option>
                                        </select>
                                    </div>
                                    <div v-if="a.external_adset_id" class="ch-plan-refresh">
                                        <div class="ch-plan-refresh__actions">
                                            <button
                                                type="button"
                                                class="ch-btn ch-btn--soft ch-btn--sm"
                                                @click="refreshCreativesOnMeta(a, false)"
                                            >
                                                Update on Meta (Paused)
                                            </button>
                                        <button
                                            type="button"
                                            class="ch-btn ch-btn--primary ch-btn--sm"
                                                @click="refreshCreativesOnMeta(a, true)"
                                        >
                                                Save &amp; Push Live
                                        </button>
                                        </div>
                                        <p class="ch-panel__hint">
                                            Edit copy/images here, then push. Live creates ACTIVE ads and enables the ad set; Paused keeps them Off until you Enable.
                                        </p>
                                    </div>
                                </div>
                            </article>

                            <div v-if="!plannerAdsets.length" class="ch-planner__empty">
                                <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                                <p>No ad sets yet</p>
                                <button type="button" class="ch-btn ch-btn--primary" @click="rebuildPlanner(true)">
                                    Build 1:1 plan
                                </button>
                            </div>
                        </div>

                        <div class="ch-planner__foot">
                            <button type="button" class="ch-btn ch-btn--soft" @click="closePlanner">Back to campaigns</button>
                            <button
                                type="button"
                                class="ch-btn ch-btn--meta"
                                :disabled="!plannerDrafts.length"
                                @click="confirmPushFromPlanner"
                            >
                                <i class="fa-solid fa-paper-plane"></i>
                                <span>Push {{ plannerDrafts.length }} draft set(s) to Meta</span>
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- OVERVIEW -->
            <section v-show="!workspaceOpen && activeTab === 'overview'" class="ch-panel">
                <div class="ch-panel__head">
                    <div>
                        <h2 class="ch-panel__title">Marketing overview</h2>
                        <p class="ch-panel__hint">
                            Real spend + store UTM revenue for {{ from }} → {{ to }}.
                            Store revenue is not Meta Ads Manager attributed revenue.
                            <template v-if="lastLiveSyncLabel"> · {{ lastLiveSyncLabel }}</template>
                        </p>
                    </div>
                    <div class="ch-panel__head-actions">
                        <button type="button" class="ch-btn ch-btn--meta ch-btn--sm" @click="syncMetaSpend">
                            <i class="fa-brands fa-meta"></i>
                            <span>Sync Meta spend</span>
                        </button>
                        <button type="button" class="ch-btn ch-btn--soft ch-btn--sm" @click="switchTab('campaigns')">
                            Open campaigns
                        </button>
                    </div>
                </div>

                <div v-if="!(performance.campaigns || []).length" class="ch-empty ch-empty--compact">
                    <p>No performance data yet. Sync Meta spend and run ads with Hub UTM links.</p>
                </div>
                <template v-else>
                    <div class="ch-kpi-grid ch-kpi-grid--dense">
                        <div v-for="kpi in performanceKpis" :key="'ov-' + kpi.label" class="ch-kpi">
                            <span class="ch-kpi__label">{{ kpi.label }}</span>
                            <strong class="ch-kpi__value">{{ kpi.value }}</strong>
                            <span v-if="kpi.hint" class="ch-kpi__hint" :title="kpi.hint">{{ kpi.hint }}</span>
                        </div>
                    </div>

                    <div class="ch-overview-meta">
                        <div class="ch-overview-stat">
                            <span>Campaigns</span>
                            <strong>{{ campaigns.length }}</strong>
                        </div>
                        <div class="ch-overview-stat">
                            <span>On Meta</span>
                            <strong>{{ campaigns.filter((c) => c.external_campaign_id).length }}</strong>
                        </div>
                        <div class="ch-overview-stat">
                            <span>Meta status</span>
                            <strong>{{ metaStatus.checked ? (metaStatus.ok ? 'Connected' : 'Issue') : 'Not checked' }}</strong>
                        </div>
                        <div class="ch-overview-stat">
                            <span>Ad account</span>
                            <strong class="truncate">{{ metaStatus.adAccountId || '—' }}</strong>
                        </div>
                    </div>

                    <div class="ch-block" style="margin-top:1rem">
                        <div class="ch-panel__head" style="margin-bottom:0.5rem">
                            <h3 class="ch-panel__title" style="font-size:1rem">Top campaigns by spend</h3>
                            <button type="button" class="ch-btn ch-btn--ghost ch-btn--sm" @click="switchTab('performance')">
                                Full analytics
                            </button>
                        </div>
                        <div class="ch-table-wrap">
                            <table class="ch-table ch-table--compact">
                                <thead>
                                    <tr>
                                        <th>Campaign</th>
                                        <th class="text-right">Spend</th>
                                        <th class="text-right hidden sm:table-cell">Orders</th>
                                        <th class="text-right">Store rev.</th>
                                        <th class="text-right">ROAS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="row in (performance.campaigns || []).slice().sort((a, b) => (b.spend || 0) - (a.spend || 0)).slice(0, 8)"
                                        :key="'ovc-' + row.id"
                                    >
                                        <td>
                                            <button type="button" class="ch-linkish" @click="openBrowseAdsetsFromOverview(row)">
                                                {{ row.name }}
                                            </button>
                                        </td>
                                        <td class="text-right tabular-nums">{{ formatMoney(row.spend) }}</td>
                                        <td class="text-right tabular-nums hidden sm:table-cell">{{ row.orders }}</td>
                                        <td class="text-right tabular-nums">{{ formatMoney(row.revenue) }}</td>
                                        <td class="text-right font-bold" :class="row.roas >= 1 ? 'text-emerald-700' : ''">
                                            {{ row.roas != null ? row.roas + 'x' : '—' }}
                                        </td>
                                    </tr>
                                    <tr v-if="!(performance.campaigns || []).length">
                                        <td colspan="5" class="ch-empty-cell">No campaign metrics in this range.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            </section>

            <!-- CAMPAIGNS · Ads Manager drill-down: Campaigns → Ad sets → Ads -->
            <section v-show="!workspaceOpen && activeTab === 'campaigns'" class="ch-panel">
                <div class="ch-panel__head">
                    <div class="min-w-0">
                        <nav v-if="browseLevel !== 'campaigns'" class="ch-browse-crumb" aria-label="Browse">
                            <button type="button" class="ch-browse-crumb__link" @click="browseReset">Campaigns</button>
                            <span class="ch-browse-crumb__sep">/</span>
                            <button
                                v-if="browseCampaign"
                                type="button"
                                class="ch-browse-crumb__link"
                                :class="{ 'is-current': browseLevel === 'adsets' }"
                                @click="openBrowseAdsets(browseCampaign)"
                            >{{ browseCampaign.name }}</button>
                            <template v-if="browseLevel === 'ads' && browseAdset">
                                <span class="ch-browse-crumb__sep">/</span>
                                <span class="ch-browse-crumb__current">{{ browseAdset.name || browseAdset.product_name || 'Ad set' }}</span>
                            </template>
                        </nav>
                        <h2 class="ch-panel__title">
                            <template v-if="browseLevel === 'ads'">Ads</template>
                            <template v-else-if="browseLevel === 'adsets'">Ad sets</template>
                            <template v-else>Campaigns</template>
                        </h2>
                        <p class="ch-panel__hint">
                            <template v-if="browseLevel === 'ads'">
                                {{ browseAdsList.length }} ad{{ browseAdsList.length === 1 ? '' : 's' }}
                                in this ad set · like Ads Manager
                            </template>
                            <template v-else-if="browseLevel === 'adsets'">
                                {{ browseAdsetsList.length }} ad set{{ browseAdsetsList.length === 1 ? '' : 's' }}
                                · open one to see its ads
                            </template>
                            <template v-else>
                                {{ filteredCampaigns.length }} of {{ campaigns.length }} campaign{{ campaigns.length === 1 ? '' : 's' }}
                                · open a campaign to see ad sets
                            </template>
                            <template v-if="lastLiveSyncLabel"> · {{ lastLiveSyncLabel }}</template>
                            <template v-if="liveSyncing"> · syncing…</template>
                        </p>
                    </div>
                    <div class="ch-panel__head-actions">
                        <button
                            v-if="browseLevel !== 'campaigns'"
                            type="button"
                            class="ch-btn ch-btn--soft ch-btn--sm"
                            @click="browseBack"
                        >
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Back</span>
                        </button>
                        <button
                            type="button"
                            class="ch-btn ch-btn--soft ch-btn--sm"
                            :disabled="liveSyncing"
                            @click="syncMetaLive(false)"
                        >
                            <i class="fa-solid fa-rotate" :class="{ 'fa-spin': liveSyncing }"></i>
                            <span>Refresh Meta</span>
                        </button>
                        <button
                            v-if="browseLevel === 'campaigns'"
                            type="button"
                            class="ch-btn ch-btn--ghost sm:hidden"
                            @click="openCreate"
                        >
                            <i class="lab lab-line-plus"></i>
                            <span>New</span>
                        </button>
                    </div>
                </div>

                <!-- Level 1: Campaigns (compact table) -->
                <div v-if="browseLevel === 'campaigns' && campaigns.length" class="ch-campaign-workspace">
                    <div class="ch-list-toolbar">
                        <input
                            v-model="campaignSearch"
                            type="search"
                            class="ch-list-toolbar__search"
                            placeholder="Search name, UTM, Meta ID…"
                            @input="campaignPage = 1"
                        />
                        <select v-model="campaignStatusFilter" class="ch-list-toolbar__select" @change="campaignPage = 1">
                            <option value="all">All statuses</option>
                            <option value="draft">Draft</option>
                            <option value="active">Active</option>
                            <option value="paused">Paused</option>
                            <option value="completed">Completed</option>
                        </select>
                        <select v-model="campaignChannelFilter" class="ch-list-toolbar__select" @change="campaignPage = 1">
                            <option value="all">All channels</option>
                            <option value="meta">Meta</option>
                            <option value="google">Google</option>
                            <option value="tiktok">TikTok</option>
                            <option value="other">Other</option>
                        </select>
                        <select v-model="campaignSort" class="ch-list-toolbar__select">
                            <option value="updated_desc">Recently updated</option>
                            <option value="name_asc">Name A–Z</option>
                            <option value="spend_desc">Spend high→low</option>
                            <option value="roas_desc">ROAS high→low</option>
                            <option value="status">Status</option>
                        </select>
                        <div class="ch-list-toolbar__cols">
                            <button type="button" class="ch-btn ch-btn--ghost ch-btn--sm" @click="campaignColsOpen = !campaignColsOpen">
                                Columns
                            </button>
                            <div v-if="campaignColsOpen" class="ch-cols-pop" @click.stop>
                                <label v-for="(on, key) in campaignCols" :key="key" class="ch-cols-pop__item">
                                    <input v-model="campaignCols[key]" type="checkbox" />
                                    {{ key }}
                                </label>
                            </div>
                        </div>
                        <button type="button" class="ch-btn ch-btn--ghost ch-btn--sm" @click="resetCampaignFilters">Reset</button>
                    </div>

                    <div v-if="selectedCampaignIds.length" class="ch-bulk-bar">
                        <span>{{ selectedCampaignIds.length }} selected</span>
                        <button type="button" class="ch-btn ch-btn--primary ch-btn--sm" @click="bulkSetCampaignStatus('ACTIVE')">Enable</button>
                        <button type="button" class="ch-btn ch-btn--soft ch-btn--sm" @click="bulkSetCampaignStatus('PAUSED')">Pause</button>
                        <button type="button" class="ch-btn ch-btn--ghost ch-btn--sm" @click="selectedCampaignIds = []">Clear</button>
                    </div>

                    <div class="ch-table-wrap">
                        <table class="ch-table ch-table--compact ch-campaign-table">
                            <thead>
                                <tr>
                                    <th class="ch-th-check">
                                        <input
                                            type="checkbox"
                                            :checked="allVisibleCampaignsSelected"
                                            @change="toggleSelectAllCampaigns"
                                            aria-label="Select all visible"
                                        />
                                    </th>
                                    <th>Campaign</th>
                                    <th>Delivery</th>
                                    <th v-if="campaignCols.objective" class="hidden md:table-cell">Objective</th>
                                    <th v-if="campaignCols.spend" class="text-right">Spend</th>
                                    <th v-if="campaignCols.impressions" class="text-right hidden lg:table-cell">Impr.</th>
                                    <th v-if="campaignCols.clicks" class="text-right hidden lg:table-cell">Clicks</th>
                                    <th v-if="campaignCols.ctr" class="text-right hidden xl:table-cell">CTR</th>
                                    <th v-if="campaignCols.cpc" class="text-right hidden xl:table-cell">CPC</th>
                                    <th v-if="campaignCols.orders" class="text-right hidden md:table-cell">Orders</th>
                                    <th v-if="campaignCols.revenue" class="text-right hidden lg:table-cell">Store rev.</th>
                                    <th v-if="campaignCols.roas" class="text-right">ROAS</th>
                                    <th v-if="campaignCols.adsets" class="text-right hidden sm:table-cell">Sets</th>
                                    <th v-if="campaignCols.ads" class="text-right hidden sm:table-cell">Ads</th>
                                    <th class="text-right hidden xl:table-cell">Updated</th>
                                    <th class="ch-th-actions"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="c in pagedCampaigns"
                                    :key="'cg-' + c.id + '-' + liveSyncTick"
                                    class="ch-campaign-tr"
                        :class="{ 'is-linked': !!c.external_campaign_id }"
                    >
                                    <td class="ch-td-check" @click.stop>
                                        <input
                                            type="checkbox"
                                            :checked="selectedCampaignIds.includes(c.id)"
                                            @change="toggleSelectCampaign(c.id)"
                                            :aria-label="'Select ' + c.name"
                                        />
                                    </td>
                                    <td>
                                        <button type="button" class="ch-campaign-namebtn" @click="openBrowseAdsets(c)">
                                            <span class="ch-campaign-namebtn__name">{{ c.name }}</span>
                                            <span class="ch-campaign-namebtn__meta">
                                    <span class="ch-channel" :class="'ch-channel--' + c.channel">{{ channelLabel(c.channel) }}</span>
                                                <template v-if="c.external_campaign_id"> · {{ c.external_campaign_id }}</template>
                                                <template v-else> · Not on Meta</template>
                                            </span>
                                        </button>
                                    </td>
                                    <td>
                                    <span class="ch-status" :class="statusClass(c.status)">{{ campaignStatusLabel(c) }}</span>
                                    </td>
                                    <td v-if="campaignCols.objective" class="hidden md:table-cell text-xs text-slate-600">
                                        {{ c.objective || '—' }}
                                    </td>
                                    <td v-if="campaignCols.spend" class="text-right tabular-nums">
                                        {{ formatMoney(campaignPerf(c).spend ?? c.total_spend) }}
                                    </td>
                                    <td v-if="campaignCols.impressions" class="text-right tabular-nums hidden lg:table-cell">
                                        {{ formatCount(campaignPerf(c).impressions) }}
                                    </td>
                                    <td v-if="campaignCols.clicks" class="text-right tabular-nums hidden lg:table-cell">
                                        {{ formatCount(campaignPerf(c).clicks) }}
                                    </td>
                                    <td v-if="campaignCols.ctr" class="text-right tabular-nums hidden xl:table-cell">
                                        {{ campaignPerf(c).ctr != null ? campaignPerf(c).ctr + '%' : '—' }}
                                    </td>
                                    <td v-if="campaignCols.cpc" class="text-right tabular-nums hidden xl:table-cell">
                                        {{ campaignPerf(c).cpc != null ? formatMoney(campaignPerf(c).cpc) : '—' }}
                                    </td>
                                    <td v-if="campaignCols.orders" class="text-right tabular-nums hidden md:table-cell">
                                        {{ campaignPerf(c).orders ?? '—' }}
                                    </td>
                                    <td v-if="campaignCols.revenue" class="text-right tabular-nums hidden lg:table-cell">
                                        {{ campaignPerf(c).revenue != null ? formatMoney(campaignPerf(c).revenue) : '—' }}
                                    </td>
                                    <td v-if="campaignCols.roas" class="text-right font-semibold tabular-nums" :class="(campaignPerf(c).roas || 0) >= 1 ? 'text-emerald-700' : ''">
                                        {{ campaignPerf(c).roas != null ? campaignPerf(c).roas + 'x' : '—' }}
                                    </td>
                                    <td v-if="campaignCols.adsets" class="text-right tabular-nums hidden sm:table-cell">
                                        {{ (c.adsets || []).length }}
                                        <span class="ch-muted-n">/{{ pushedAdsetCount(c) }}</span>
                                    </td>
                                    <td v-if="campaignCols.ads" class="text-right tabular-nums hidden sm:table-cell">
                                        {{ adsOnMetaCount(c) }}
                                        <span class="ch-muted-n">·{{ adsRunningCount(c) }}</span>
                                    </td>
                                    <td class="text-right text-xs text-slate-500 hidden xl:table-cell">
                                        {{ formatShortDate(c.updated_at || c.created_at) }}
                                    </td>
                                    <td class="ch-td-actions" @click.stop>
                                        <div class="ch-row-actions">
                                            <button type="button" class="ch-btn ch-btn--primary ch-btn--sm" @click="openBrowseAdsets(c)">Open</button>
                                            <details class="ch-more">
                                                <summary class="ch-btn ch-btn--ghost ch-btn--sm" title="More actions">⋯</summary>
                                                <div class="ch-more__menu">
                                                    <button type="button" @click="openEdit(c)">Edit</button>
                                                    <button
                                                        v-if="isMetaChannel(c.channel) && !c.external_campaign_id"
                                                        type="button"
                                                        @click="pushToMeta(c)"
                                                    >Push Meta</button>
                                                    <button
                                                        v-if="isMetaChannel(c.channel) && c.external_campaign_id"
                                                        type="button"
                                                        @click="attachMetaAds(c)"
                                                    >Plan / Push Ads</button>
                                                    <button
                                                        v-if="isMetaChannel(c.channel) && c.external_campaign_id && String(c.status).toLowerCase() !== 'active'"
                                                        type="button"
                                                        @click="setCampaignStatus(c, 'ACTIVE')"
                                                    >Enable</button>
                                                    <button
                                                        v-if="isMetaChannel(c.channel) && c.external_campaign_id && String(c.status).toLowerCase() === 'active'"
                                                        type="button"
                                                        @click="setCampaignStatus(c, 'PAUSED')"
                                                    >Pause</button>
                                                    <button
                                                        v-if="isMetaChannel(c.channel) && c.external_campaign_id"
                                                        type="button"
                                                        @click="openInAdsManager(c)"
                                                    >Ads Manager</button>
                                                    <button type="button" class="is-danger" @click="destroy(c)">Delete</button>
                                </div>
                                            </details>
                            </div>
                                    </td>
                                </tr>
                                <tr v-if="!pagedCampaigns.length">
                                    <td :colspan="16" class="ch-empty-cell">No campaigns match these filters.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="filteredCampaigns.length > campaignPageSize" class="ch-pager">
                        <button
                            type="button"
                            class="ch-btn ch-btn--soft ch-btn--sm"
                            :disabled="campaignPage <= 1"
                            @click="campaignPage = Math.max(1, campaignPage - 1)"
                        >Prev</button>
                        <span>Page {{ Math.min(campaignPage, campaignPageCount) }} / {{ campaignPageCount }}</span>
                        <button
                            type="button"
                            class="ch-btn ch-btn--soft ch-btn--sm"
                            :disabled="campaignPage >= campaignPageCount"
                            @click="campaignPage = Math.min(campaignPageCount, campaignPage + 1)"
                        >Next</button>
                            </div>
                        </div>

                <!-- Level 2: Ad sets -->
                <div v-else-if="browseLevel === 'adsets' && browseCampaign" class="ch-browse-table-wrap">
                    <div class="ch-browse-toolbar">
                        <div class="min-w-0">
                            <p class="ch-browse-toolbar__label">Campaign</p>
                            <strong class="ch-browse-toolbar__name">{{ browseCampaign.name }}</strong>
                        </div>
                        <div class="ch-browse-toolbar__actions">
                            <button
                                v-if="isMetaChannel(browseCampaign.channel) && browseCampaign.external_campaign_id"
                                type="button"
                                class="ch-btn ch-btn--meta ch-btn--sm"
                                @click="attachMetaAds(browseCampaign)"
                            >
                                Plan / Push Ads
                            </button>
                            <button
                                v-if="String(browseCampaign.status).toLowerCase() !== 'active' && browseCampaign.external_campaign_id"
                                type="button"
                                class="ch-btn ch-btn--primary ch-btn--sm"
                                @click="setCampaignStatus(browseCampaign, 'ACTIVE')"
                            >
                                Enable campaign
                            </button>
                            <button
                                v-else-if="browseCampaign.external_campaign_id"
                                type="button"
                                class="ch-btn ch-btn--soft ch-btn--sm"
                                @click="setCampaignStatus(browseCampaign, 'PAUSED')"
                            >
                                Pause campaign
                            </button>
                            </div>
                        </div>

                    <div v-if="browseAdsetsList.length" class="ch-browse-rows">
                        <button
                            v-for="a in browseAdsetsList"
                            :key="'bas-' + browseCampaign.id + '-' + a.id"
                            type="button"
                            class="ch-browse-row"
                            @click="openBrowseAds(browseCampaign, a)"
                        >
                            <div class="ch-thumb-stack" aria-hidden="true">
                                <img
                                    v-for="(src, ti) in adsetThumbList(a).slice(0, 3)"
                                    :key="'asth-' + a.id + '-' + ti"
                                    :src="src"
                                    alt=""
                                />
                                <span v-if="!adsetThumbList(a).length" class="ch-thumb-stack__empty">
                                    <i class="fa-regular fa-image"></i>
                            </span>
                        </div>
                            <div class="ch-browse-row__main min-w-0">
                                <strong class="truncate">{{ a.name || a.product_name || ('Ad set #' + a.id) }}</strong>
                                <span :class="a.external_adset_id ? adsetLiveClass(a) : 'is-draft'">
                                    {{ a.external_adset_id ? adsetLiveLabel(a) : 'Draft' }}
                                            · {{ formatMoney(a.daily_budget) }}/day
                                            · {{ visibleMetaAds(a.meta_ads).length }} ad(s)
                                    · {{ visibleMetaAds(a.meta_ads).filter((ad) => metaAdIsActive(ad)).length }} live
                                        </span>
                                    </div>
                            <div class="ch-browse-row__side" @click.stop>
                                        <button
                                            type="button"
                                    class="ch-btn ch-btn--meta ch-btn--sm"
                                    @click="openAdsetEditor(browseCampaign, a)"
                                        >
                                    Edit
                                        </button>
                                        <button
                                    v-if="a.external_adset_id && !adsetIsConfiguredActive(a)"
                                            type="button"
                                            class="ch-btn ch-btn--primary ch-btn--sm"
                                    @click="setAdsetStatus(browseCampaign, a, 'ACTIVE')"
                                        >
                                            Enable
                                        </button>
                                        <button
                                    v-else-if="a.external_adset_id"
                                            type="button"
                                            class="ch-btn ch-btn--soft ch-btn--sm"
                                    @click="setAdsetStatus(browseCampaign, a, 'PAUSED')"
                                        >
                                            Pause
                                        </button>
                                <span class="ch-browse-row__chevron" aria-hidden="true">
                                    <i class="fa-solid fa-chevron-right"></i>
                                </span>
                                    </div>
                        </button>
                                </div>
                    <div v-else class="ch-empty ch-empty--compact">
                        <p>No ad sets yet. Use Plan / Push Ads to create them.</p>
                        <button
                            v-if="isMetaChannel(browseCampaign.channel)"
                            type="button"
                            class="ch-btn ch-btn--meta"
                            @click="attachMetaAds(browseCampaign)"
                        >
                            Plan / Push Ads
                        </button>
                    </div>
                </div>

                <!-- Level 3: Ads -->
                <div v-else-if="browseLevel === 'ads' && browseCampaign && browseAdset" class="ch-browse-table-wrap">
                    <div class="ch-browse-toolbar">
                        <div class="ch-browse-toolbar__lead min-w-0">
                            <div class="ch-thumb-stack ch-thumb-stack--lg" aria-hidden="true">
                                <img
                                    v-for="(src, ti) in adsetThumbList(browseAdset).slice(0, 3)"
                                    :key="'btas-' + browseAdset.id + '-' + ti"
                                    :src="src"
                                    alt=""
                                />
                                <span v-if="!adsetThumbList(browseAdset).length" class="ch-thumb-stack__empty">
                                    <i class="fa-regular fa-image"></i>
                                            </span>
                                        </div>
                            <div class="min-w-0">
                                <p class="ch-browse-toolbar__label">Ad set</p>
                                <strong class="ch-browse-toolbar__name">{{ browseAdset.name || browseAdset.product_name || ('Ad set #' + browseAdset.id) }}</strong>
                                <p class="ch-panel__hint" style="margin:0.25rem 0 0">
                                    <span :class="browseAdset.external_adset_id ? adsetLiveClass(browseAdset) : 'is-draft'">
                                        {{ browseAdset.external_adset_id ? adsetLiveLabel(browseAdset) : 'Draft' }}
                                    </span>
                                    · {{ formatMoney(browseAdset.daily_budget) }}/day
                                </p>
                            </div>
                        </div>
                        <div class="ch-browse-toolbar__actions">
                                        <button
                                v-if="browseAdset.external_adset_id && !adsetIsConfiguredActive(browseAdset)"
                                            type="button"
                                            class="ch-btn ch-btn--primary ch-btn--sm"
                                @click="setAdsetStatus(browseCampaign, browseAdset, 'ACTIVE')"
                                        >
                                Enable ad set
                                        </button>
                                        <button
                                v-else-if="browseAdset.external_adset_id"
                                            type="button"
                                            class="ch-btn ch-btn--soft ch-btn--sm"
                                @click="setAdsetStatus(browseCampaign, browseAdset, 'PAUSED')"
                            >
                                Pause ad set
                            </button>
                            <button
                                type="button"
                                class="ch-btn ch-btn--meta ch-btn--sm"
                                @click="openAdsetEditor(browseCampaign, browseAdset)"
                            >
                                Edit ad set
                                        </button>
                                    </div>
                                </div>

                    <div v-if="browseAdsList.length" class="ch-browse-rows">
                        <div
                            v-for="(ad, adIdx) in browseAdsList"
                            :key="'bad-' + browseAdset.id + '-' + ad.id"
                            class="ch-browse-row ch-browse-row--static"
                        >
                            <div class="ch-thumb-stack" aria-hidden="true">
                                <img
                                    v-if="metaAdThumb(ad, browseAdset, adIdx)"
                                    :src="metaAdThumb(ad, browseAdset, adIdx)"
                                    alt=""
                                />
                                <span v-else class="ch-thumb-stack__empty">
                                    <i class="fa-regular fa-image"></i>
                                </span>
                            </div>
                            <div class="ch-browse-row__main min-w-0">
                                <strong class="truncate">{{ ad.name || ('Ad ' + ad.id) }}</strong>
                                <span :class="metaAdLiveClass(ad)">
                                    {{ metaAdLiveLabel(ad) }}
                                    <template v-if="ad.id"> · #{{ shortMetaId(ad.id) }}</template>
                                </span>
                        </div>
                            <div class="ch-browse-row__side">
                                <button
                                    type="button"
                                    class="ch-btn ch-btn--meta ch-btn--sm"
                                    @click="openAdEditor(browseCampaign, browseAdset, ad)"
                                >
                                    Edit
                                </button>
                                <button
                                    v-if="!metaAdIsActive(ad)"
                                    type="button"
                                    class="ch-btn ch-btn--primary ch-btn--sm"
                                    @click="setMetaAdStatus(browseCampaign, browseAdset, ad, 'ACTIVE')"
                                >
                                    Enable
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    class="ch-btn ch-btn--soft ch-btn--sm"
                                    @click="setMetaAdStatus(browseCampaign, browseAdset, ad, 'PAUSED')"
                                >
                                    Pause
                                </button>
                            </div>
                        </div>
                    </div>
                    <div v-else class="ch-empty ch-empty--compact">
                        <p>No ads on Meta for this ad set yet.</p>
                        <button type="button" class="ch-btn ch-btn--meta" @click="openAdsetEditor(browseCampaign, browseAdset)">
                            Edit ad set
                        </button>
                    </div>
                </div>

                <div v-if="browseLevel === 'campaigns' && !campaigns.length" class="ch-empty">
                    <div class="ch-empty__icon"><i class="lab lab-line-promotion"></i></div>
                    <h3>No campaigns yet</h3>
                    <p>Create a Meta campaign, push it to Ads Manager, then track spend & ROAS here.</p>
                    <div class="ch-toolbar" style="justify-content:center">
                        <button type="button" class="ch-btn ch-btn--soft" @click="createDummyCampaign">Create dummy campaign</button>
                        <button type="button" class="ch-btn ch-btn--primary" @click="openCreate">Create first campaign</button>
                    </div>
                </div>
            </section>

            <!-- PRODUCT P&L -->
            <section v-show="!workspaceOpen && activeTab === 'product-pnl'" class="ch-panel">
                <div class="ch-panel__head">
                    <div>
                        <h2 class="ch-panel__title">Product profit &amp; loss</h2>
                        <p class="ch-panel__hint">
                            Per product: live ads, allocated spend, store UTM revenue, and Ad P&amp;L for {{ from }} → {{ to }}.
                            Spend is split from campaign totals by Meta ads weight — not Meta product Insights.
                        </p>
                    </div>
                    <div class="ch-panel__head-actions">
                        <button type="button" class="ch-btn ch-btn--soft ch-btn--sm" @click="loadProductPnL()">
                            <i class="fa-solid fa-rotate"></i>
                            <span>Refresh</span>
                        </button>
                    </div>
                </div>

                <div class="ch-kpi-grid ch-kpi-grid--dense">
                    <div
                        v-for="kpi in productPnLKpis"
                        :key="'pp-' + kpi.label"
                        class="ch-kpi"
                        :class="kpi.tone"
                    >
                        <span class="ch-kpi__label">{{ kpi.label }}</span>
                        <strong class="ch-kpi__value">{{ kpi.value }}</strong>
                    </div>
                </div>

                <p class="ch-panel__hint mb-3">
                    <strong>Ad P&amp;L</strong> = store revenue − allocated spend.
                    <strong>Est. net</strong> also subtracts buying price + shipping when available.
                    Revenue only counts Hub UTM traffic where <code>utm_content</code> matches the product slug.
                </p>

                <div class="ch-list-toolbar">
                    <input
                        v-model="productPnLSearch"
                        type="search"
                        class="ch-list-toolbar__search"
                        placeholder="Search product, SKU, slug…"
                    />
                    <select v-model="productPnLFilter" class="ch-list-toolbar__select">
                        <option value="all">All products</option>
                        <option value="loss">In loss</option>
                        <option value="profit">In profit</option>
                        <option value="live">Live ads only</option>
                        <option value="break_even">Break-even</option>
                    </select>
                    <select v-model="productPnLSort" class="ch-list-toolbar__select">
                        <option value="result">Loss → profit</option>
                        <option value="profit_asc">P&amp;L low → high</option>
                        <option value="profit_desc">P&amp;L high → low</option>
                        <option value="spend">Spend high → low</option>
                        <option value="revenue">Revenue high → low</option>
                        <option value="ads">Live ads</option>
                        <option value="name">Name A–Z</option>
                    </select>
                </div>

                <div v-if="productPnL.message && !(productPnL.products || []).length" class="ch-empty ch-empty--compact">
                    <p>{{ productPnL.message }}</p>
                </div>

                <div v-else class="ch-table-wrap ch-pnl-table-wrap">
                    <table class="ch-table ch-table--compact ch-pnl-table">
                        <thead>
                            <tr>
                                <th></th>
                                <th>Product</th>
                                <th class="text-right">Live ads</th>
                                <th class="text-right hidden sm:table-cell">Sets</th>
                                <th class="text-right">Spend</th>
                                <th class="text-right hidden md:table-cell">Orders</th>
                                <th class="text-right">Store rev.</th>
                                <th class="text-right hidden lg:table-cell">ROAS</th>
                                <th class="text-right">Ad P&amp;L</th>
                                <th class="text-right hidden xl:table-cell">Est. net</th>
                                <th>Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="row in filteredProductPnL" :key="'pnl-' + row.id">
                                <tr
                                    class="ch-pnl-row"
                                    :class="'is-' + row.result"
                                    @click="toggleProductPnLRow(row.id)"
                                >
                                    <td class="ch-pnl-expand">
                                        <i
                                            class="fa-solid"
                                            :class="productPnLExpanded[row.id] ? 'fa-chevron-down' : 'fa-chevron-right'"
                                        ></i>
                                    </td>
                                    <td>
                                        <div class="ch-pnl-product">
                                            <img
                                                v-if="row.thumb"
                                                :src="row.thumb"
                                                alt=""
                                                class="ch-pnl-product__thumb"
                                            />
                                            <div class="min-w-0">
                                                <strong class="ch-pnl-product__name">{{ row.name }}</strong>
                                                <span class="ch-pnl-product__meta">
                                                    <template v-if="row.sku">{{ row.sku }} · </template>
                                                    {{ row.ads_on_meta }} on Meta
                                                    · {{ (row.campaigns || []).length }} campaign(s)
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-right tabular-nums">
                                        <strong>{{ row.ads_running }}</strong>
                                        <span class="ch-muted-n">/{{ row.ads_on_meta }}</span>
                                    </td>
                                    <td class="text-right tabular-nums hidden sm:table-cell">
                                        {{ row.adsets_active }}/{{ row.adsets_total }}
                                    </td>
                                    <td class="text-right tabular-nums">{{ formatMoney(row.spend) }}</td>
                                    <td class="text-right tabular-nums hidden md:table-cell">{{ row.orders }}</td>
                                    <td class="text-right tabular-nums">{{ formatMoney(row.revenue) }}</td>
                                    <td class="text-right tabular-nums hidden lg:table-cell">
                                        {{ row.roas != null ? row.roas + 'x' : '—' }}
                                    </td>
                                    <td
                                        class="text-right tabular-nums font-bold"
                                        :class="pnlTone(row.result)"
                                    >
                                        {{ formatSignedMoney(row.profit) }}
                                    </td>
                                    <td class="text-right tabular-nums hidden xl:table-cell">
                                        {{ row.net_est != null ? formatSignedMoney(row.net_est) : '—' }}
                                    </td>
                                    <td>
                                        <span class="ch-pnl-badge" :class="'is-' + row.result">
                                            {{ productPnLBadge(row.result) }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="productPnLExpanded[row.id]" class="ch-pnl-detail-row">
                                    <td colspan="11">
                                        <div class="ch-pnl-detail">
                                            <div class="ch-pnl-detail__stats">
                                                <div>
                                                    <span>Sessions</span>
                                                    <strong>{{ row.sessions }}</strong>
                                                </div>
                                                <div>
                                                    <span>CPA</span>
                                                    <strong>{{ row.cpa != null ? formatMoney(row.cpa) : '—' }}</strong>
                                                </div>
                                                <div>
                                                    <span>Unit COGS est.</span>
                                                    <strong>{{ row.unit_cogs_est != null ? formatMoney(row.unit_cogs_est) : '—' }}</strong>
                                                </div>
                                                <div>
                                                    <span>Daily budget</span>
                                                    <strong>{{ formatMoney(row.daily_budget) }}</strong>
                                                </div>
                                                <div>
                                                    <span>UTM content</span>
                                                    <strong class="truncate">{{ row.utm_content || '—' }}</strong>
                                                </div>
                                            </div>

                                            <h4 class="ch-pnl-detail__title">Ads on this product</h4>
                                            <div v-if="(row.ads || []).length" class="ch-pnl-ads">
                                                <div
                                                    v-for="ad in row.ads"
                                                    :key="'pnlad-' + row.id + '-' + ad.id + '-' + ad.adset_id"
                                                    class="ch-pnl-ad"
                                                    :class="{ 'is-live': ad.is_active }"
                                                >
                                                    <img
                                                        v-if="ad.thumbnail"
                                                        :src="ad.thumbnail"
                                                        alt=""
                                                        class="ch-pnl-ad__thumb"
                                                    />
                                                    <div class="ch-pnl-ad__main min-w-0">
                                                        <strong class="truncate">{{ ad.name }}</strong>
                                                        <span>
                                                            {{ ad.effective_status || ad.status }}
                                                            · {{ ad.campaign_name }}
                                                            · {{ ad.adset_name || ('Ad set #' + ad.adset_id) }}
                                                        </span>
                                                    </div>
                                                    <div class="ch-pnl-ad__nums">
                                                        <span>Spend share {{ formatMoney(ad.spend_share) }}</span>
                                                        <span>Rev share {{ formatMoney(ad.revenue_share) }}</span>
                                                        <strong :class="(ad.profit_share || 0) >= 0 ? 'is-profit' : 'is-loss'">
                                                            {{ formatSignedMoney(ad.profit_share) }}
                                                        </strong>
                                                    </div>
                                                </div>
                                            </div>
                                            <p v-else class="ch-panel__hint">No Meta ads linked yet for this product.</p>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                            <tr v-if="!filteredProductPnL.length">
                                <td colspan="11" class="ch-empty-cell">No products match these filters.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- PERFORMANCE -->
            <section v-show="!workspaceOpen && activeTab === 'performance'" class="ch-panel">
                <div class="ch-kpi-grid">
                    <div v-for="kpi in performanceKpis" :key="kpi.label" class="ch-kpi">
                        <span class="ch-kpi__label">{{ kpi.label }}</span>
                        <strong class="ch-kpi__value">{{ kpi.value }}</strong>
                        <span v-if="kpi.hint" class="ch-kpi__hint">{{ kpi.hint }}</span>
                    </div>
                </div>
                <p v-if="performance.labels" class="ch-panel__hint mb-3">
                    Spend = Meta Insights when synced (manual only if no sync day). Revenue = store UTM attribution, not Meta Ads Manager ROAS.
                </p>

                <div class="ch-split">
                    <div class="ch-block">
                        <h2 class="ch-panel__title">Campaign performance</h2>
                        <div class="ch-table-wrap">
                            <table class="ch-table">
                                <thead>
                                    <tr>
                                        <th>Campaign</th>
                                        <th class="text-right">Spend</th>
                                        <th class="text-right hidden sm:table-cell">Impr.</th>
                                        <th class="text-right hidden md:table-cell">Clicks</th>
                                        <th class="text-right hidden lg:table-cell">CTR</th>
                                        <th class="text-right hidden lg:table-cell">CPC</th>
                                        <th class="text-right hidden xl:table-cell">CPM</th>
                                        <th class="text-right hidden sm:table-cell">Sessions</th>
                                        <th class="text-right">Orders</th>
                                        <th class="text-right hidden md:table-cell">Store rev.</th>
                                        <th class="text-right">ROAS</th>
                                        <th class="text-right hidden lg:table-cell">CPA</th>
                                    </tr>
                                </thead>
                                <tbody v-if="performance.campaigns?.length">
                                    <tr v-for="row in performance.campaigns" :key="row.id">
                                        <td class="font-semibold">
                                            {{ row.name }}
                                            <span v-if="row.metric_source && row.metric_source !== 'none'" class="ch-metric-src">{{ row.metric_source }}</span>
                                        </td>
                                        <td class="text-right tabular-nums">{{ formatMoney(row.spend) }}</td>
                                        <td class="text-right tabular-nums hidden sm:table-cell">{{ formatCount(row.impressions) }}</td>
                                        <td class="text-right tabular-nums hidden md:table-cell">{{ formatCount(row.clicks) }}</td>
                                        <td class="text-right tabular-nums hidden lg:table-cell">{{ row.ctr != null ? row.ctr + '%' : '—' }}</td>
                                        <td class="text-right tabular-nums hidden lg:table-cell">{{ row.cpc != null ? formatMoney(row.cpc) : '—' }}</td>
                                        <td class="text-right tabular-nums hidden xl:table-cell">{{ row.cpm != null ? formatMoney(row.cpm) : '—' }}</td>
                                        <td class="text-right tabular-nums hidden sm:table-cell">{{ row.sessions }}</td>
                                        <td class="text-right tabular-nums">{{ row.orders }}</td>
                                        <td class="text-right tabular-nums hidden md:table-cell">{{ formatMoney(row.revenue) }}</td>
                                        <td class="text-right font-bold" :class="row.roas >= 1 ? 'text-emerald-700' : ''">
                                            {{ row.roas != null ? row.roas + 'x' : '—' }}
                                        </td>
                                        <td class="text-right tabular-nums hidden lg:table-cell">
                                            {{ row.cpa != null ? formatMoney(row.cpa) : '—' }}
                                        </td>
                                    </tr>
                                </tbody>
                                <tbody v-else>
                                    <tr>
                                        <td colspan="12" class="ch-empty-cell">
                                            Sync Meta spend or add manual spend, and run ads with campaign UTM links to see ROAS.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="ch-block">
                        <h2 class="ch-panel__title">Channel attribution</h2>
                        <div class="ch-table-wrap">
                            <table class="ch-table">
                                <thead>
                                    <tr>
                                        <th>Source</th>
                                        <th class="text-right">Orders</th>
                                        <th class="text-right">Revenue</th>
                                        <th class="text-right hidden sm:table-cell">Spend</th>
                                        <th class="text-right">ROAS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(ch, i) in attribution.channels || []" :key="i">
                                        <td class="capitalize font-semibold">{{ ch.source }}</td>
                                        <td class="text-right tabular-nums">{{ ch.orders }}</td>
                                        <td class="text-right tabular-nums">{{ formatMoney(ch.revenue) }}</td>
                                        <td class="text-right tabular-nums hidden sm:table-cell">{{ formatMoney(ch.spend) }}</td>
                                        <td class="text-right font-bold">{{ ch.roas != null ? ch.roas + 'x' : '—' }}</td>
                                    </tr>
                                    <tr v-if="!(attribution.channels || []).length">
                                        <td colspan="5" class="ch-empty-cell">No attribution data in this range.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- WINNING ADS: live Meta Insights → detect -->
            <section v-show="!workspaceOpen && activeTab === 'winners'" class="ch-panel">
                <WinningAdsBoard
                    :board="winningBoard"
                    :window="winningWindow"
                    :refreshing="winningRefreshing"
                    :format-money="formatMoney"
                    @refresh="refreshWinningAds"
                    @approve="approveWinningRecommendation"
                    @dismiss="dismissWinningRecommendation"
                    @approve-pauses="approveAllPauseRecommendations"
                    @change-window="onWinningWindowChange"
                />
            </section>

            <!-- FUNNEL: Ad → Landing → Cart → Abandon → Order (Hub ads only) -->
            <section v-show="!workspaceOpen && activeTab === 'funnel'" class="ch-panel">
                <div class="ch-panel__head">
                    <div>
                        <h2 class="ch-panel__title">Ad journey funnel</h2>
                        <p class="ch-panel__hint">
                            Hub Meta ads only — campaign UTM + ad/content (product creative).
                            Organic site / Facebook referrer traffic is excluded.
                        </p>
                    </div>
                </div>

                <div class="ch-funnel-filters">
                    <label class="ch-funnel-filters__field">
                        <span>Campaign</span>
                        <select v-model="funnelCampaignFilter" @change="onFunnelCampaignChange">
                            <option value="">All Hub campaigns</option>
                            <option
                                v-for="opt in funnelCampaignOptions"
                                :key="'fc-' + opt.value"
                                :value="opt.value"
                            >
                                {{ opt.label }}
                            </option>
                        </select>
                    </label>
                    <label class="ch-funnel-filters__field">
                        <span>Ad / creative</span>
                        <select v-model="funnelContentFilter" @change="loadFunnel">
                            <option value="">All ads</option>
                            <option
                                v-for="opt in funnelContentOptions"
                                :key="'fad-' + opt"
                                :value="opt"
                            >
                                {{ opt }}
                            </option>
                        </select>
                    </label>
                    <label class="ch-funnel-filters__field">
                        <span>Journey stage</span>
                        <select v-model="funnelStageFilter">
                            <option value="all">All stages</option>
                            <option value="ordered">Ordered</option>
                            <option value="abandoned">Abandoned</option>
                            <option value="checkout">Checkout</option>
                            <option value="carted">Cart</option>
                            <option value="viewed">Viewed</option>
                            <option value="landed">Landed only</option>
                        </select>
                    </label>
                    <button type="button" class="ch-btn ch-btn--soft ch-btn--sm" @click="loadFunnel">
                        <i class="fa-solid fa-rotate"></i>
                        <span>Refresh</span>
                    </button>
                    <button type="button" class="ch-btn ch-btn--ghost ch-btn--sm" @click="resetFunnelAll">
                        <i class="fa-solid fa-rotate-left"></i>
                        <span>All Reset</span>
                    </button>
                </div>

                <div class="ch-kpi-grid">
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Landed</span>
                        <strong class="ch-kpi__value">{{ funnel.kpis?.landed ?? 0 }}</strong>
                    </div>
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Add to cart</span>
                        <strong class="ch-kpi__value">{{ funnel.kpis?.carted ?? 0 }}</strong>
                    </div>
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Abandoned</span>
                        <strong class="ch-kpi__value">{{ funnel.kpis?.abandoned ?? 0 }}</strong>
                    </div>
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Ordered</span>
                        <strong class="ch-kpi__value">{{ funnel.kpis?.ordered ?? 0 }}</strong>
                    </div>
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Land → Order</span>
                        <strong class="ch-kpi__value">{{ (funnel.kpis?.conv_land_to_order ?? 0) }}%</strong>
                    </div>
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Revenue</span>
                        <strong class="ch-kpi__value">{{ formatMoney(funnel.kpis?.revenue) }}</strong>
                    </div>
                </div>

                <div class="ch-funnel-steps" v-if="(funnel.steps || []).length">
                    <div
                        v-for="step in funnel.steps"
                        :key="'fstep-' + step.key"
                        class="ch-funnel-step"
                        :class="'is-' + step.key"
                    >
                        <span class="ch-funnel-step__label">{{ step.label }}</span>
                        <strong class="ch-funnel-step__count">{{ step.count }}</strong>
                        <div class="ch-funnel-step__bar" aria-hidden="true">
                            <span :style="{ width: Math.max(4, Math.min(100, step.pct_of_landed || 0)) + '%' }"></span>
                        </div>
                        <span class="ch-funnel-step__pct">{{ step.pct_of_landed || 0 }}% of landed</span>
                    </div>
                </div>

                <p v-if="funnel.message" class="ch-panel__hint" style="margin-top:0.75rem">{{ funnel.message }}</p>

                <div class="ch-funnel-report" style="margin-top:1rem">
                    <div class="ch-block">
                        <h2 class="ch-panel__title">By campaign</h2>
                        <p class="ch-panel__hint">Hub campaigns only · click a row to drill into its ads.</p>
                        <div class="ch-table-wrap">
                            <table class="ch-table">
                                <thead>
                                    <tr>
                                        <th>Campaign</th>
                                        <th class="text-right">Ads</th>
                                        <th class="text-right">Land</th>
                                        <th class="text-right hidden sm:table-cell">Cart</th>
                                        <th class="text-right">Abandon</th>
                                        <th class="text-right">Order</th>
                                        <th class="text-right hidden md:table-cell">Conv</th>
                                        <th class="text-right hidden lg:table-cell">Revenue</th>
                                    </tr>
                                </thead>
                                <tbody v-if="(funnel.campaigns || []).length">
                                    <tr
                                        v-for="(row, i) in funnel.campaigns"
                                        :key="'fcamp-' + i"
                                        class="ch-funnel-ad-row"
                                        @click="filterFunnelToCampaign(row)"
                                        :title="'Filter to ' + (row.label || row.campaign)"
                                    >
                                        <td>
                                            <div class="ch-funnel-ad-name">{{ row.label || row.campaign }}</div>
                                            <div class="ch-funnel-ad-meta">{{ row.campaign }}</div>
                                        </td>
                                        <td class="text-right tabular-nums">{{ row.ad_count ?? (row.ads || []).length }}</td>
                                        <td class="text-right tabular-nums">{{ row.landed }}</td>
                                        <td class="text-right tabular-nums hidden sm:table-cell">{{ row.carted }}</td>
                                        <td class="text-right tabular-nums">{{ row.abandoned }}</td>
                                        <td class="text-right tabular-nums font-semibold">{{ row.ordered }}</td>
                                        <td class="text-right tabular-nums hidden md:table-cell">{{ row.conv_land_to_order }}%</td>
                                        <td class="text-right tabular-nums hidden lg:table-cell">{{ formatMoney(row.revenue) }}</td>
                                    </tr>
                                </tbody>
                                <tbody v-else>
                                    <tr>
                                        <td colspan="8" class="ch-empty-cell">
                                            No Hub campaign sessions in this range.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="ch-block" style="margin-top:1rem">
                        <h2 class="ch-panel__title">By ad / creative</h2>
                        <p class="ch-panel__hint">utm_campaign + utm_content (product creative on the ad).</p>
                        <div class="ch-table-wrap">
                            <table class="ch-table">
                                <thead>
                                    <tr>
                                        <th>Ad</th>
                                        <th class="text-right">Land</th>
                                        <th class="text-right hidden sm:table-cell">Cart</th>
                                        <th class="text-right">Abandon</th>
                                        <th class="text-right">Order</th>
                                        <th class="text-right hidden md:table-cell">Conv</th>
                                        <th class="text-right hidden lg:table-cell">Revenue</th>
                                    </tr>
                                </thead>
                                <tbody v-if="(funnel.ads || []).length">
                                    <tr
                                        v-for="(row, i) in funnel.ads"
                                        :key="'fadrow-' + i"
                                        class="ch-funnel-ad-row"
                                        @click="filterFunnelToAd(row)"
                                        :title="'Filter journeys to ' + row.ad_label"
                                    >
                                        <td>
                                            <div class="ch-funnel-ad-name">{{ row.ad_label }}</div>
                                            <div class="ch-funnel-ad-meta">
                                                {{ row.campaign_name || row.campaign }} · {{ row.content }}
                                            </div>
                                        </td>
                                        <td class="text-right tabular-nums">{{ row.landed }}</td>
                                        <td class="text-right tabular-nums hidden sm:table-cell">{{ row.carted }}</td>
                                        <td class="text-right tabular-nums">{{ row.abandoned }}</td>
                                        <td class="text-right tabular-nums font-semibold">{{ row.ordered }}</td>
                                        <td class="text-right tabular-nums hidden md:table-cell">{{ row.conv_land_to_order }}%</td>
                                        <td class="text-right tabular-nums hidden lg:table-cell">{{ formatMoney(row.revenue) }}</td>
                                    </tr>
                                </tbody>
                                <tbody v-else>
                                    <tr>
                                        <td colspan="7" class="ch-empty-cell">
                                            No Hub ad creatives in this range. Push ads with UTM links, then refresh.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="ch-block" style="margin-top:1rem">
                        <h2 class="ch-panel__title">Recent visitor journeys</h2>
                        <p class="ch-panel__hint">
                            Hub ad sessions only · IDs masked
                            <template v-if="funnelStageFilter !== 'all'"> · stage: {{ funnelStageFilter }}</template>
                        </p>
                        <div class="ch-table-wrap">
                            <table class="ch-table">
                                <thead>
                                    <tr>
                                        <th>Visitor</th>
                                        <th class="hidden sm:table-cell">Ad</th>
                                        <th>Path</th>
                                        <th>Stage</th>
                                        <th class="text-right hidden md:table-cell">When</th>
                                    </tr>
                                </thead>
                                <tbody v-if="filteredFunnelJourneys.length">
                                    <tr v-for="(j, i) in filteredFunnelJourneys" :key="'fj-' + i">
                                        <td>
                                            <code class="ch-funnel-id">{{ j.visitor }}</code>
                                            <div class="ch-funnel-ad-meta truncate max-w-[10rem]">{{ j.landing_path }}</div>
                                        </td>
                                        <td class="hidden sm:table-cell">
                                            <div class="ch-funnel-ad-name truncate max-w-[12rem]">{{ j.ad_label }}</div>
                                        </td>
                                        <td>
                                            <div class="ch-funnel-path" aria-label="Journey path">
                                                <span :class="{ on: j.path?.landed }" title="Landed">L</span>
                                                <span :class="{ on: j.path?.viewed }" title="Viewed">V</span>
                                                <span :class="{ on: j.path?.carted }" title="Cart">C</span>
                                                <span :class="{ on: j.path?.checkout }" title="Checkout">K</span>
                                                <span :class="{ on: j.path?.abandoned && !j.path?.ordered }" title="Abandoned">A</span>
                                                <span :class="{ on: j.path?.ordered }" title="Ordered">O</span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="ch-funnel-stage" :class="'is-' + j.stage">{{ j.stage_label }}</span>
                                            <span v-if="j.revenue" class="ch-funnel-ad-meta">{{ formatMoney(j.revenue) }}</span>
                                        </td>
                                        <td class="text-right text-xs text-[var(--ch-muted)] hidden md:table-cell">
                                            {{ j.started_at || '—' }}
                                        </td>
                                    </tr>
                                </tbody>
                                <tbody v-else>
                                    <tr>
                                        <td colspan="5" class="ch-empty-cell">No Hub ad journeys match this filter.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- RECOVERY -->
            <section v-show="!workspaceOpen && activeTab === 'recovery'" class="ch-panel">
                <div class="ch-kpi-grid">
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Cart abandon rate</span>
                        <strong class="ch-kpi__value">{{ recovery.kpis?.cart_abandonment_rate ?? 0 }}%</strong>
                    </div>
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Queue pending</span>
                        <strong class="ch-kpi__value">{{ recovery.queue?.pending ?? 0 }}</strong>
                    </div>
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Sent</span>
                        <strong class="ch-kpi__value">{{ recovery.queue?.sent ?? 0 }}</strong>
                    </div>
                    <div class="ch-kpi">
                        <span class="ch-kpi__label">Recoverable est.</span>
                        <strong class="ch-kpi__value">{{ formatMoney(recovery.kpis?.recoverable_value_estimate) }}</strong>
                    </div>
                </div>

                <div class="ch-toolbar">
                    <button type="button" class="ch-btn ch-btn--primary" @click="enqueueRecovery">Enqueue abandons</button>
                    <button type="button" class="ch-btn ch-btn--dark" @click="processRecovery">Send due emails now</button>
                </div>

                <div class="ch-table-wrap">
                    <table class="ch-table">
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>When</th>
                                <th class="text-right">Value</th>
                                <th class="hidden sm:table-cell">Email</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(a, i) in recovery.recent_abandons || []" :key="i">
                                <td class="font-semibold">{{ a.event }}</td>
                                <td class="text-xs text-[var(--ch-muted)]">{{ a.occurred_at }}</td>
                                <td class="text-right tabular-nums">{{ formatMoney(a.value) }}</td>
                                <td class="hidden sm:table-cell truncate max-w-[12rem]">{{ a.email || '—' }}</td>
                            </tr>
                            <tr v-if="!(recovery.recent_abandons || []).length">
                                <td colspan="4" class="ch-empty-cell">No recent abandons in this range.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- AUDIENCES -->
            <section v-show="!workspaceOpen && activeTab === 'audiences'" class="ch-panel">
                <div class="ch-feature">
                    <div class="ch-feature__copy">
                        <h2 class="ch-panel__title">Customer audiences</h2>
                        <p class="ch-panel__hint">
                            Export hashed customer lists or sync a Custom Audience straight to Meta.
                        </p>
                    </div>
                    <div class="ch-feature__controls">
                        <div class="ch-field">
                            <label>Segment</label>
                            <select v-model="audienceSegment" class="ch-select" @change="loadAudiences">
                                <option value="all">All customers</option>
                                <option value="vip">VIP</option>
                                <option value="loyal">Loyal</option>
                                <option value="at_risk">At risk</option>
                                <option value="hibernating">Hibernating</option>
                                <option value="new">New</option>
                            </select>
                        </div>
                        <button type="button" class="ch-btn ch-btn--primary" @click="exportAudience">Download CSV</button>
                        <button type="button" class="ch-btn ch-btn--dark" @click="syncAudience">Sync to Meta</button>
                        <button type="button" class="ch-btn ch-btn--meta" @click="createLookalike">Create lookalike</button>
                    </div>
                </div>

                <div class="ch-stat-banner">
                    <strong>{{ audience.count || 0 }}</strong>
                    <span>contacts ready for “{{ audienceSegment }}”</span>
                </div>
                <p class="ch-panel__hint mt-3">
                    {{ audience.note || 'CSV works without Marketing API. Sync needs Meta token + ad account.' }}
                    Lookalike creates a 1% PK similarity audience from a fresh Custom Audience sync (live Meta API).
                </p>
            </section>

            <!-- CATALOG -->
            <section v-show="!workspaceOpen && activeTab === 'catalog'" class="ch-panel">
                <div class="ch-panel__head">
                    <div>
                        <h2 class="ch-panel__title">Meta catalog sync</h2>
                        <p class="ch-panel__hint">
                            Products sync from your database into the connected Meta Catalog — no manual re-entry.
                            <span v-if="!catalogSync.configured" class="ch-warn-inline"> Set Catalog ID in Facebook CAPI settings.</span>
                        </p>
                    </div>
                    <div class="ch-toolbar">
                        <button type="button" class="ch-btn ch-btn--soft" @click="loadCatalogSync">Refresh</button>
                        <button type="button" class="ch-btn ch-btn--primary" @click="syncSelectedToMeta" :disabled="!selectedProducts.length">
                            Sync selected ({{ selectedProducts.length || 0 }})
                        </button>
                        <button type="button" class="ch-btn ch-btn--dark" @click="retryFailedCatalog">Retry failed</button>
                    </div>
                </div>

                <div class="ch-kpi-grid">
                    <div class="ch-kpi"><span class="ch-kpi__label">Tracked</span><strong class="ch-kpi__value">{{ catalogTotals.tracked || 0 }}</strong></div>
                    <div class="ch-kpi"><span class="ch-kpi__label">Synced</span><strong class="ch-kpi__value">{{ catalogTotals.synced || 0 }}</strong></div>
                    <div class="ch-kpi"><span class="ch-kpi__label">Pending</span><strong class="ch-kpi__value">{{ catalogTotals.pending || 0 }}</strong></div>
                    <div class="ch-kpi"><span class="ch-kpi__label">Failed</span><strong class="ch-kpi__value">{{ catalogTotals.failed || 0 }}</strong></div>
                    <div class="ch-kpi"><span class="ch-kpi__label">Needs attention</span><strong class="ch-kpi__value">{{ catalogTotals.needs_attention || 0 }}</strong></div>
                    <div class="ch-kpi"><span class="ch-kpi__label">Missing images</span><strong class="ch-kpi__value">{{ catalogTotals.missing_images || 0 }}</strong></div>
                </div>

                <div class="ch-feature ch-feature--catalog mt-4">
                    <div class="ch-feature__copy">
                        <h3 class="ch-panel__title" style="font-size:1rem">CSV feed (fallback)</h3>
                        <p class="ch-panel__hint">
                            {{ catalog.count || 0 }} active products. Optional: paste feed URL into Commerce Manager → Data Sources.
                        </p>
                        <code class="ch-feed-url">{{ catalogSync.csv_url || catalog.csv_url || feedUrl }}</code>
                        <div class="ch-toolbar mt-3">
                            <button type="button" class="ch-btn ch-btn--soft" @click="copyUrl(catalogSync.csv_url || catalog.csv_url || feedUrl)">Copy feed URL</button>
                            <a :href="catalogSync.csv_url || catalog.csv_url || feedUrl" target="_blank" class="ch-btn ch-btn--soft">Open CSV</a>
                        </div>
                    </div>
                </div>

                <div class="ch-table-wrap mt-4">
                    <table class="ch-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Status</th>
                                <th class="hidden sm:table-cell">Last sync</th>
                                <th>Issues</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in (catalogSync.recent || [])" :key="'cs-' + row.product_id">
                                <td>
                                    <div class="ch-td-title">{{ row.name || ('#' + row.product_id) }}</div>
                                    <div class="ch-td-sub">Retailer · {{ row.retailer_id }}</div>
                                </td>
                                <td><span class="ch-sync-badge" :class="'is-' + row.sync_status">{{ row.sync_status }}</span></td>
                                <td class="hidden sm:table-cell text-xs text-[var(--ch-muted)]">{{ row.last_synced_at || '—' }}</td>
                                <td class="text-xs text-[var(--ch-muted)]">
                                    <span v-if="row.last_error">{{ row.last_error }}</span>
                                    <span v-else-if="(row.errors || []).length">{{ row.errors[0].message }}</span>
                                    <span v-else>—</span>
                                </td>
                                <td>
                                    <div class="ch-row-actions justify-end">
                                        <button type="button" class="ch-btn ch-btn--soft ch-btn--sm" @click="prepareProductById(row.product_id)">Preview</button>
                                        <button type="button" class="ch-btn ch-btn--primary ch-btn--sm" @click="syncProductById(row.product_id)">Sync</button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!(catalogSync.recent || []).length">
                                <td colspan="5" class="ch-empty-cell">No synced products yet. Select products in a campaign and click Sync to Meta.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>

    <!-- Spend modal -->
    <div v-if="spendOpen" class="ch-overlay ch-overlay--center" @click.self="spendOpen = false">
        <div class="ch-modal">
            <div class="ch-drawer__head">
                <div>
                    <p class="ch-kicker">Spend</p>
                    <h3 class="ch-drawer__title">{{ spendCampaign?.name }}</h3>
                </div>
                <button type="button" class="ch-icon-btn" aria-label="Close" @click="spendOpen = false">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <form class="ch-drawer__body" @submit.prevent="saveSpend">
                <div class="ch-form-grid">
                    <div class="ch-field ch-field--full">
                        <label for="spend_date">Date</label>
                        <input id="spend_date" v-model="spendForm.spend_date" type="date" required />
                    </div>
                    <div class="ch-field ch-field--full">
                        <label for="spend_amount">Spend amount</label>
                        <input id="spend_amount" v-model="spendForm.spend" type="number" min="0" step="0.01" required />
                    </div>
                    <div class="ch-field">
                        <label for="spend_impressions">Impressions</label>
                        <input id="spend_impressions" v-model="spendForm.impressions" type="number" min="0" />
                    </div>
                    <div class="ch-field">
                        <label for="spend_clicks">Clicks</label>
                        <input id="spend_clicks" v-model="spendForm.clicks" type="number" min="0" />
                    </div>
                </div>
                <div class="ch-drawer__foot">
                    <button type="button" class="ch-btn ch-btn--soft" @click="spendOpen = false">Cancel</button>
                    <button type="submit" class="ch-btn ch-btn--primary">Save spend</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Push progress -->
    <div
        v-if="pushProgress.open"
        class="ch-overlay ch-overlay--center ch-overlay--notice"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ch-push-progress-title"
    >
        <div class="ch-dialog ch-push-progress" :class="'is-' + (pushProgress.phase === 'done' ? (pushProgress.failed ? 'error' : 'success') : 'info')">
            <div class="ch-dialog__accent" aria-hidden="true"></div>
            <div class="ch-dialog__top">
                <div class="ch-dialog__icon" aria-hidden="true">
                    <i v-if="pushProgress.phase === 'done' && !pushProgress.failed" class="fa-solid fa-check"></i>
                    <i v-else-if="pushProgress.phase === 'done'" class="fa-solid fa-triangle-exclamation"></i>
                    <i v-else class="fa-brands fa-meta"></i>
                </div>
                <div class="min-w-0">
                    <p class="ch-dialog__eyebrow">Meta · Push Ads</p>
                    <h3 id="ch-push-progress-title" class="ch-dialog__title">
                        <template v-if="pushProgress.phase !== 'done'">{{ pushProgress.title || 'Pushing to Meta…' }}</template>
                        <template v-else-if="pushProgress.failed && pushProgress.ok">Partially pushed</template>
                        <template v-else-if="pushProgress.failed">Push incomplete</template>
                        <template v-else-if="pushProgress._openPlannerCampaign">Campaign ready</template>
                        <template v-else>Push complete</template>
                    </h3>
                </div>
            </div>

            <div class="ch-dialog__body">
                <div class="ch-push-progress__meter" aria-hidden="true">
                    <div class="ch-push-progress__bar" :style="{ width: pushProgressPct + '%' }"></div>
                </div>
                <div class="ch-push-progress__meta">
                    <span>{{ pushProgress.done }} / {{ pushProgress.total }}</span>
                    <strong>{{ pushProgressPct }}%</strong>
                </div>
                <p class="ch-push-progress__current">
                    <template v-if="pushProgress.phase !== 'done'">
                        <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                        {{ pushProgress.current || 'Preparing…' }}
                    </template>
                    <template v-else-if="pushProgress._openPlannerCampaign">
                        Campaign on Meta · drafts ready — push ad sets from planner
                    </template>
                    <template v-else>
                        {{ pushProgress.ok }} pushed · {{ pushProgress.failed }} failed
                    </template>
                </p>
                <ul v-if="pushProgress.errors.length" class="ch-dialog__points">
                    <li v-for="(err, i) in pushProgress.errors.slice(0, 6)" :key="'pe-' + i">{{ err }}</li>
                </ul>
            </div>

            <div v-if="pushProgress.phase === 'done'" class="ch-dialog__actions">
                <button
                    v-if="pushProgress.adsManagerUrl"
                    type="button"
                    class="ch-btn ch-btn--soft"
                    @click="openPushAdsManager"
                >
                    <i class="fa-brands fa-meta"></i>
                    <span>Ads Manager</span>
                </button>
                <button
                    v-if="pushProgress._openPlannerCampaign"
                    type="button"
                    class="ch-btn ch-btn--meta"
                    @click="finishCampaignPushAndOpenPlanner"
                >
                    <i class="fa-solid fa-layer-group"></i>
                    <span>Plan / Push Ads</span>
                </button>
                <button type="button" class="ch-btn ch-btn--soft" @click="closePushProgress">
                    {{ pushProgress._openPlannerCampaign ? 'Later' : 'Done' }}
                </button>
            </div>
        </div>
    </div>

    <!-- Copy / Move picker: Campaign → Ad set -->
    <div
        v-if="relocate.open"
        class="ch-overlay ch-overlay--center ch-overlay--notice"
        @click.self="closeRelocatePicker"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ch-relocate-title"
    >
        <div class="ch-dialog ch-relocate-dialog">
            <div class="ch-dialog__accent" aria-hidden="true"></div>
            <button type="button" class="ch-dialog__close" aria-label="Close" @click="closeRelocatePicker">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <div class="ch-dialog__top">
                <div class="ch-dialog__icon" aria-hidden="true">
                    <i class="fa-solid fa-copy"></i>
                </div>
                <div class="min-w-0">
                    <p class="ch-dialog__eyebrow">Meta · {{ relocate.mode === 'move' ? 'Move' : 'Copy' }}</p>
                    <h3 id="ch-relocate-title" class="ch-dialog__title">
                        {{ relocate.mode === 'move' ? 'Move ad set' : 'Copy ad set' }}
                    </h3>
                    <p class="ch-panel__hint" style="margin:0.25rem 0 0">
                        {{ relocate.adset?.name || 'Ad set' }}
                    </p>
                </div>
            </div>

            <div class="ch-dialog__body">
                <div class="ch-relocate-modes">
                    <button
                        type="button"
                        class="ch-btn ch-btn--sm"
                        :class="relocate.mode === 'copy' ? 'ch-btn--meta' : 'ch-btn--soft'"
                        @click="relocate.mode = 'copy'"
                    >
                        Copy
                    </button>
                    <button
                        type="button"
                        class="ch-btn ch-btn--sm"
                        :class="relocate.mode === 'move' ? 'ch-btn--meta' : 'ch-btn--soft'"
                        @click="relocate.mode = 'move'"
                    >
                        Move
                    </button>
                </div>

                <nav class="ch-browse-crumb" style="margin:0.75rem 0 0.5rem" aria-label="Copy destination">
                    <button
                        type="button"
                        class="ch-browse-crumb__link"
                        :class="{ 'is-current': relocate.step === 'campaign' }"
                        @click="relocateStepCampaign"
                    >
                        Campaigns
                    </button>
                    <template v-if="relocate.step === 'adset' && relocateTargetCampaign">
                        <span class="ch-browse-crumb__sep">/</span>
                        <span class="ch-browse-crumb__current">{{ relocateTargetCampaign.name }}</span>
                    </template>
                </nav>

                <div v-if="relocate.step === 'campaign'" class="ch-relocate-list">
                    <p class="ch-panel__hint" style="margin:0 0 0.5rem">1 · Choose campaign</p>
                    <button
                        v-for="c in relocateMetaCampaigns"
                        :key="'rel-c-' + c.id"
                        type="button"
                        class="ch-browse-row"
                        @click="pickRelocateCampaign(c)"
                    >
                        <div class="ch-thumb-stack" aria-hidden="true">
                            <img
                                v-for="(src, ti) in campaignThumbList(c).slice(0, 3)"
                                :key="'rel-cth-' + c.id + '-' + ti"
                                :src="src"
                                alt=""
                            />
                            <span v-if="!campaignThumbList(c).length" class="ch-thumb-stack__empty">
                                <i class="fa-regular fa-folder"></i>
                            </span>
                        </div>
                        <div class="ch-browse-row__main min-w-0">
                            <strong class="truncate">
                                {{ c.name }}
                                <span v-if="plannerCampaign && c.id === plannerCampaign.id" class="ch-relocate-badge">This</span>
                            </strong>
                            <span>
                                {{ (c.adsets || []).length }} ad set{{ (c.adsets || []).length === 1 ? '' : 's' }}
                                · {{ channelLabel(c.channel) }}
                            </span>
                        </div>
                        <span class="ch-browse-row__chevron" aria-hidden="true">
                            <i class="fa-solid fa-chevron-right"></i>
                        </span>
                    </button>
                    <p v-if="!relocateMetaCampaigns.length" class="ch-panel__hint">No Meta campaigns found.</p>
                </div>

                <div v-else class="ch-relocate-list">
                    <p class="ch-panel__hint" style="margin:0 0 0.5rem">2 · Choose where to {{ relocate.mode }}</p>
                    <button
                        type="button"
                        class="ch-browse-row ch-relocate-new"
                        @click="confirmRelocate(null)"
                    >
                        <div class="ch-thumb-stack" aria-hidden="true">
                            <span class="ch-thumb-stack__empty">
                                <i class="fa-solid fa-plus"></i>
                            </span>
                        </div>
                        <div class="ch-browse-row__main min-w-0">
                            <strong>New ad set in this campaign</strong>
                            <span>
                                {{ relocate.mode === 'move' ? 'Move here as a new ad set' : 'Create a draft copy here' }}
                            </span>
                        </div>
                    </button>
                    <button
                        v-for="a in relocateTargetAdsets"
                        :key="'rel-a-' + a.id"
                        type="button"
                        class="ch-browse-row"
                        @click="confirmRelocate(a)"
                    >
                        <div class="ch-thumb-stack" aria-hidden="true">
                            <img
                                v-for="(src, ti) in adsetThumbList(a).slice(0, 3)"
                                :key="'rel-ath-' + a.id + '-' + ti"
                                :src="src"
                                alt=""
                            />
                            <span v-if="!adsetThumbList(a).length" class="ch-thumb-stack__empty">
                                <i class="fa-regular fa-image"></i>
                            </span>
                        </div>
                        <div class="ch-browse-row__main min-w-0">
                            <strong class="truncate">{{ a.name || a.product_name || ('Ad set #' + a.id) }}</strong>
                            <span :class="a.external_adset_id ? adsetLiveClass(a) : 'is-draft'">
                                {{ a.external_adset_id ? adsetLiveLabel(a) : 'Draft' }}
                                · {{ (a.products || []).length || 0 }} product(s)
                                · merge into this
                                <template v-if="a.external_adset_id"> · new ads PAUSED · old ads untouched</template>
                            </span>
                        </div>
                    </button>
                    <p v-if="!relocateTargetAdsets.length" class="ch-panel__hint" style="margin-top:0.5rem">
                        No other ad sets here — use New ad set above.
                    </p>
                </div>
            </div>

            <div class="ch-dialog__actions">
                <button
                    v-if="relocate.step === 'adset'"
                    type="button"
                    class="ch-btn ch-btn--soft"
                    @click="relocateStepCampaign"
                >
                    Back
                </button>
                <button type="button" class="ch-btn ch-btn--soft" @click="closeRelocatePicker">
                    Cancel
                </button>
            </div>
        </div>
    </div>

    <!-- Notice / confirm modal -->
    <div
        v-if="notice.open"
        class="ch-overlay ch-overlay--center ch-overlay--notice"
        @click.self="closeNotice(false)"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ch-notice-title"
    >
        <div class="ch-dialog" :class="'is-' + notice.type">
            <div class="ch-dialog__accent" aria-hidden="true"></div>

            <button type="button" class="ch-dialog__close" aria-label="Close" @click="closeNotice(false)">
                <i class="fa-solid fa-xmark"></i>
            </button>

            <div class="ch-dialog__top">
                <div class="ch-dialog__icon" aria-hidden="true">
                    <i v-if="notice.type === 'success'" class="fa-solid fa-check"></i>
                    <i v-else-if="notice.type === 'error'" class="fa-solid fa-triangle-exclamation"></i>
                    <i v-else-if="notice.variant === 'meta'" class="fa-brands fa-meta"></i>
                    <i v-else class="fa-solid fa-circle-question"></i>
                </div>
                <div class="min-w-0">
                    <p class="ch-dialog__eyebrow">{{ noticeKicker }}</p>
                    <h3 id="ch-notice-title" class="ch-dialog__title">{{ notice.title }}</h3>
                </div>
            </div>

            <div class="ch-dialog__body">
                <p v-if="noticeLead" class="ch-dialog__lead">{{ noticeLead }}</p>

                <ul v-if="noticePoints.length" class="ch-dialog__points">
                    <li v-for="(point, i) in noticePoints" :key="'np-' + i">{{ point }}</li>
                </ul>

                <div v-if="notice.detail" class="ch-dialog__detail">
                    <p class="ch-dialog__detail-label">Details</p>
                    <pre>{{ notice.detail }}</pre>
                </div>
            </div>

            <div class="ch-dialog__actions">
                <button
                    v-if="notice.type === 'confirm' || notice.cancelLabel"
                    type="button"
                    class="ch-btn ch-btn--soft"
                    @click="closeNotice(false)"
                >
                    {{ notice.cancelLabel || 'Cancel' }}
                </button>
                <button
                    v-if="notice.primaryUrl"
                    type="button"
                    class="ch-btn ch-btn--soft"
                    @click="openNoticeUrl"
                >
                    <i class="fa-brands fa-meta"></i>
                    <span>{{ notice.primaryLabel || 'Ads Manager' }}</span>
                </button>
                <button
                    type="button"
                    class="ch-btn"
                    :class="noticeConfirmClass"
                    @click="closeNotice(true)"
                >
                    <i v-if="notice.variant === 'meta' && notice.type === 'confirm'" class="fa-solid fa-paper-plane"></i>
                    <span>{{ notice.confirmLabel || (notice.type === 'confirm' ? 'Confirm' : 'OK') }}</span>
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';
import LoadingComponent from '../components/LoadingComponent.vue';
import WinningAdsBoard from './WinningAdsBoard.vue';
import alertService from '../../../services/alertService';

const OBJECTIVE_OPTIONS = [
    { value: 'sales', label: 'Sales' },
    { value: 'traffic', label: 'Traffic' },
    { value: 'awareness', label: 'Awareness' },
    { value: 'engagement', label: 'Engagement' },
    { value: 'leads', label: 'Leads' },
    { value: 'app_promotion', label: 'App promotion' },
];

const emptyForm = () => ({
    id: null,
    name: '',
    channel: 'meta',
    objective: 'sales',
    status: 'draft',
    utm_source: 'facebook',
    utm_medium: 'cpc',
    utm_campaign: '',
    utm_content: '',
    utm_term: '',
    landing_path: '/',
    daily_budget: null,
    total_budget: null,
    starts_at: '',
    ends_at: '',
    notes: '',
    product_ids: [],
});

const normalizeObjective = (value) => {
    const raw = String(value || '').toLowerCase();
    if (raw === 'conversions' || raw === 'catalog') return 'sales';
    if (OBJECTIVE_OPTIONS.some((o) => o.value === raw)) return raw;
    return 'sales';
};

const IMAGE_PLACEMENTS = [
    'facebook_feed',
    'instagram_feed',
];

const VIDEO_PLACEMENTS = [
    'facebook_feed',
    'facebook_reels',
    'instagram_feed',
    'instagram_reels',
];

const DEFAULT_PLACEMENTS = [...IMAGE_PLACEMENTS];

const PLACEMENT_OPTIONS = [
    { key: 'facebook_feed', label: 'Facebook Feed' },
    { key: 'facebook_story', label: 'Facebook Stories' },
    { key: 'facebook_reels', label: 'Facebook Reels' },
    { key: 'instagram_feed', label: 'Instagram Feed' },
    { key: 'instagram_story', label: 'Instagram Stories' },
    { key: 'instagram_reels', label: 'Instagram Reels' },
    { key: 'instagram_explore', label: 'Instagram Explore' },
    { key: 'messenger', label: 'Messenger' },
    { key: 'audience_network', label: 'Audience Network (avoid)', avoid: true },
    { key: 'whatsapp', label: 'WhatsApp' },
];

const PLACEMENT_PRESETS = [
    { id: 'fb_ig', label: 'FB + IG only', keys: ['facebook_feed', 'facebook_story', 'facebook_reels', 'instagram_feed', 'instagram_story', 'instagram_reels', 'instagram_explore'] },
    { id: 'feed', label: 'Feed only', keys: ['facebook_feed', 'instagram_feed'] },
    { id: 'feed_reels', label: 'Feed + Reels', keys: ['facebook_feed', 'facebook_reels', 'instagram_feed', 'instagram_reels'] },
];

const PLACEMENT_SHORT = {
    facebook_feed: 'FB Feed',
    facebook_story: 'FB Stories',
    facebook_reels: 'FB Reels',
    instagram_feed: 'IG Feed',
    instagram_story: 'IG Stories',
    instagram_reels: 'IG Reels',
    instagram_explore: 'IG Explore',
    messenger: 'Messenger',
    audience_network: 'Audience Network',
    whatsapp: 'WhatsApp',
};

const AD_COPY_TEMPLATES = [
    {
        id: 'cod_order',
        label: 'COD · Order Now',
        blurb: 'Cash on delivery + clear Order Now CTA (best default for PK).',
        primary_text: '{{name}}\n\nCash on delivery available across Pakistan.\nTap Order Now — confirm size/color on the product page.',
        headline: '{{name}}',
        link_description: 'Order now · COD available',
    },
    {
        id: 'sale_urgency',
        label: 'Sale · Limited offer',
        blurb: 'Discount / flash-sale pressure when product has a live offer.',
        primary_text: '{{discount}} OFF on {{name}}\n\nLimited-time offer — order today before the deal ends.\nSecure checkout · fast dispatch.',
        headline: '{{discount}} OFF · {{name}}',
        link_description: 'Was {{old_price}} · now {{price}}',
    },
    {
        id: 'social_proof',
        label: 'Social proof · Trending',
        blurb: 'Trust / trending angle without fake numbers.',
        primary_text: 'Trending now: {{name}}\n\nLoved by shoppers for everyday wear.\nOrder Now — easy returns & COD.',
        headline: 'Trending · {{name}}',
        link_description: 'Shop the look · {{price}}',
    },
    {
        id: 'quality_style',
        label: 'Quality · Style',
        blurb: 'Premium / finish focused for jewellery & accessories.',
        primary_text: '{{name}}\n\nPremium finish · everyday comfort · gift-ready packing.\nOrder Now — see full details & photos on site.',
        headline: '{{name}}',
        link_description: 'Premium style · {{price}}',
    },
    {
        id: 'short_clean',
        label: 'Short · Clean',
        blurb: 'Minimal primary text for feed/Reels.',
        primary_text: '{{name}} — {{price}}\nOrder Now.',
        headline: '{{name}}',
        link_description: '{{price}} · Order now',
    },
    {
        id: 'pair_deal_en',
        label: 'Pair deal · EN (2 pairs)',
        blurb: 'Gold+Silver / 2-pair climber offer — English. Point ads at the Duo product.',
        primary_text: 'Gold + Silver star ear climbers — 2 pairs for {{price}}\n\nSingle pair was {{old_price}} for two. This duo deal saves you money.\nNo extra piercing · climbs the ear · COD across Pakistan.\n\nTap Order Now — confirm on the product page.',
        headline: '2 pairs · {{price}}',
        link_description: 'Gold + Silver duo · COD',
    },
    {
        id: 'pair_deal_ur',
        label: 'Pair deal · Roman Urdu',
        blurb: '2-pair climber offer — Roman Urdu for PK feed/Reels.',
        primary_text: 'Gold + Silver star ear climbers — 2 pairs sirf {{price}}\n\nAlag alag lo to zyada; is duo deal mein dono pairs ek price pe.\nExtra piercing nahi · ear pe climb karta hai · poore Pakistan COD.\n\nOrder Now dabao — page pe confirm karo.',
        headline: '2 pairs · {{price}}',
        link_description: 'Duo deal · COD Pakistan',
    },
    {
        id: 'custom',
        label: 'Custom copy',
        blurb: 'Write your own primary text, headline, and description.',
        primary_text: '',
        headline: '',
        link_description: '',
    },
];

const CTA_OPTIONS = [
    { key: 'ORDER_NOW', label: 'Order Now' },
    { key: 'SHOP_NOW', label: 'Shop Now' },
    { key: 'BUY_NOW', label: 'Buy Now' },
    { key: 'LEARN_MORE', label: 'Learn More' },
    { key: 'GET_OFFER', label: 'Get Offer' },
    { key: 'ADD_TO_CART', label: 'Add to Cart' },
    { key: 'SIGN_UP', label: 'Sign Up' },
    { key: 'SUBSCRIBE', label: 'Subscribe' },
    { key: 'CONTACT_US', label: 'Contact Us' },
    { key: 'GET_QUOTE', label: 'Get Quote' },
    { key: 'APPLY_NOW', label: 'Apply Now' },
    { key: 'BOOK_NOW', label: 'Book Now' },
    { key: 'DOWNLOAD', label: 'Download' },
    { key: 'WATCH_MORE', label: 'Watch More' },
    { key: 'SEE_MORE', label: 'See More' },
    { key: 'VISIT_WEBSITE', label: 'Visit Website' },
    { key: 'BROWSE_SHOP', label: 'Browse Shop' },
    { key: 'VIEW_PRODUCT', label: 'View Product' },
    { key: 'SELL_NOW', label: 'Sell Now' },
    { key: 'BUY', label: 'Buy' },
    { key: 'GET_STARTED', label: 'Get Started' },
    { key: 'MESSAGE_PAGE', label: 'Send Message' },
    { key: 'WHATSAPP_MESSAGE', label: 'WhatsApp Message' },
    { key: 'DONATE_NOW', label: 'Donate Now' },
    { key: 'GET_DIRECTIONS', label: 'Get Directions' },
    { key: 'CALL_NOW', label: 'Call Now' },
    { key: 'OPEN_LINK', label: 'Open Link' },
    { key: 'NO_BUTTON', label: 'No Button' },
    { key: 'SEND_A_GIFT', label: 'Send a Gift' },
    { key: 'PURCHASE_GIFT_CARDS', label: 'Purchase Gift Cards' },
    { key: 'SEE_SHOP', label: 'See Shop' },
    { key: 'FIND_OUT_MORE', label: 'Find Out More' },
    { key: 'GET_DETAILS', label: 'Get Details' },
    { key: 'INQUIRE_NOW', label: 'Inquire Now' },
    { key: 'REQUEST_TIME', label: 'Request Time' },
    { key: 'BOOK_TRAVEL', label: 'Book Travel' },
    { key: 'LISTEN_NOW', label: 'Listen Now' },
    { key: 'WATCH_VIDEO', label: 'Watch Video' },
    { key: 'EVENT_RSVP', label: 'Event RSVP' },
    { key: 'GET_SHOWTIMES', label: 'Get Showtimes' },
    { key: 'START_ORDER', label: 'Start Order' },
    { key: 'VIEW_CART', label: 'View Cart' },
    { key: 'BUY_TICKETS', label: 'Buy Tickets' },
    { key: 'FOLLOW_PAGE', label: 'Follow Page' },
    { key: 'LIKE_PAGE', label: 'Like Page' },
    { key: 'SHARE', label: 'Share' },
];

export default {
    name: 'CampaignHubComponent',
    components: { LoadingComponent, WinningAdsBoard },
    data() {
        const to = new Date();
        const from = new Date();
        from.setDate(from.getDate() - 29);
        return {
            loading: { isActive: false },
            activeTab: 'campaigns',
            tabs: [
                { id: 'overview', label: 'Overview', icon: 'fa-solid fa-gauge-high' },
                { id: 'campaigns', label: 'Campaigns', icon: 'lab lab-line-promotion' },
                { id: 'product-pnl', label: 'Product P&L', icon: 'fa-solid fa-scale-balanced' },
                { id: 'performance', label: 'Performance', icon: 'fa-solid fa-chart-line' },
                { id: 'winners', label: 'Winning Ads', icon: 'fa-solid fa-trophy' },
                { id: 'funnel', label: 'Funnel', icon: 'fa-solid fa-filter' },
                { id: 'recovery', label: 'Recovery', icon: 'lab lab-line-refresh' },
                { id: 'audiences', label: 'Audiences', icon: 'fa-solid fa-users' },
                { id: 'catalog', label: 'Catalog', icon: 'lab lab-line-box' },
            ],
            winningBoard: {
                ads: [],
                recommendations: [],
                summary: {},
                stale: true,
                synced_at: null,
                window: '7d',
            },
            winningWindow: '7d',
            winningRefreshing: false,
            productPnL: { products: [], totals: {}, labels: {}, message: null },
            productPnLSearch: '',
            productPnLFilter: 'all',
            productPnLSort: 'result',
            productPnLExpanded: {},
            campaignSearch: '',
            campaignStatusFilter: 'all',
            campaignChannelFilter: 'all',
            campaignSort: 'updated_desc',
            campaignPage: 1,
            campaignPageSize: 25,
            selectedCampaignIds: [],
            campaignCols: {
                objective: true,
                spend: true,
                impressions: true,
                clicks: true,
                ctr: true,
                cpc: false,
                orders: true,
                revenue: true,
                roas: true,
                adsets: true,
                ads: true,
            },
            campaignColsOpen: false,
            from: from.toISOString().slice(0, 10),
            to: to.toISOString().slice(0, 10),
            campaigns: [],
            performance: { campaigns: [], totals: {} },
            attribution: { channels: [], totals: {} },
            funnel: {
                kpis: {},
                steps: [],
                campaigns: [],
                ads: [],
                journeys: [],
                hub_campaigns: [],
                message: null,
                filters: { campaign: null, content: null },
            },
            funnelCampaignFilter: '',
            funnelContentFilter: '',
            funnelStageFilter: 'all',
            recovery: { kpis: {}, queue: {}, recent_abandons: [] },
            audience: {},
            audienceSegment: 'all',
            catalog: {},
            catalogSync: { totals: {}, recent: [], configured: false },
            feedUrl: `${window.location.origin}/feeds/meta-catalog.csv`,
            editorOpen: false,
            form: emptyForm(),
            selectedProducts: [],
            productResults: [],
            productSearch: '',
            productSearchLoading: false,
            productSearchTimer: null,
            productPreview: null,
            spendOpen: false,
            spendCampaign: null,
            spendForm: { spend_date: to.toISOString().slice(0, 10), spend: '', impressions: '', clicks: '' },
            plannerOpen: false,
            plannerCampaign: null,
            plannerEditId: null,
            plannerFocusAdsetId: null,
            plannerFocusAdId: null,
            plannerAdsForceHidden: {},
            relocate: {
                open: false,
                mode: 'copy', // copy | move
                step: 'campaign', // campaign | adset
                adset: null,
                targetCampaignId: null,
            },
            creativeDrag: null,
            creativeDragMoved: false,
            plannerEditForm: {
                name: '',
                landing_path: '',
                daily_budget: 300,
                bid_strategy: 'cost_cap',
                cost_per_result_goal: null,
                age_min: 18,
                age_max: 65,
                gender: 'all',
                country: 'PK',
                placement_automatic: false,
                placements: [...DEFAULT_PLACEMENTS],
                placements_manual: false,
                call_to_action: 'ORDER_NOW',
                creative_format: 'multi',
                copy_template_id: 'cod_order',
                primary_text: '',
                headline: '',
                link_description: '',
            },
            objectiveOptions: OBJECTIVE_OPTIONS,
            placementOptions: PLACEMENT_OPTIONS,
            placementPresets: PLACEMENT_PRESETS,
            ctaOptions: CTA_OPTIONS,
            adCopyTemplates: AD_COPY_TEMPLATES,
            pushProgress: {
                open: false,
                phase: 'idle',
                title: 'Pushing to Meta…',
                total: 0,
                done: 0,
                ok: 0,
                failed: 0,
                current: '',
                errors: [],
                adsManagerUrl: '',
                closePlannerOnDone: false,
                _openPlannerCampaign: null,
            },
            metaStatus: {
                checked: false,
                ok: false,
                message: '',
                adAccountId: '',
                recentCampaigns: [],
                adsManagerUrl: '',
                billingReady: false,
                billingState: 'idle',
                billingMessage: '',
                billingUrl: '',
                statusLabel: '',
                currency: '',
                accountName: '',
                tokenName: '',
                tokenId: '',
                tokenSource: '',
                tokenPermissions: [],
                tokenMissing: [],
            },
            notice: {
                open: false,
                type: 'info',
                variant: '',
                title: '',
                message: '',
                detail: '',
                confirmLabel: 'OK',
                cancelLabel: '',
                primaryUrl: '',
                primaryLabel: 'Ads Manager',
                _resolver: null,
            },
            liveSyncTimer: null,
            liveSyncing: false,
            lastLiveSyncAt: null,
            liveSyncTick: 0,
            expandedAdsetAds: {},
            // Ads Manager-style drill-down: campaigns → ad sets → ads
            browseLevel: 'campaigns', // campaigns | adsets | ads
            browseCampaignId: null,
            browseAdsetId: null,
        };
    },
    computed: {
        selectedCopyTemplate() {
            const id = this.plannerEditForm?.copy_template_id || 'cod_order';
            return (this.adCopyTemplates || []).find((t) => t.id === id) || this.adCopyTemplates?.[0] || null;
        },
        browseCampaign() {
            if (!this.browseCampaignId) return null;
            return (this.campaigns || []).find((c) => c.id === this.browseCampaignId) || null;
        },
        browseAdset() {
            const c = this.browseCampaign;
            if (!c || !this.browseAdsetId) return null;
            return (c.adsets || []).find((a) => a.id === this.browseAdsetId) || null;
        },
        browseAdsetsList() {
            const c = this.browseCampaign;
            if (!c) return [];
            return c.adsets || [];
        },
        browseAdsList() {
            const a = this.browseAdset;
            if (!a) return [];
            return this.visibleMetaAds(a.meta_ads);
        },
        otherMetaCampaigns() {
            const currentId = this.plannerCampaign?.id;
            return (this.campaigns || []).filter((c) => {
                if (!c || c.id === currentId) return false;
                const ch = String(c.channel || 'meta').toLowerCase();
                return ch === 'meta' || ch === 'facebook' || ch === 'instagram';
            });
        },
        relocateMetaCampaigns() {
            return (this.campaigns || []).filter((c) => {
                if (!c) return false;
                const ch = String(c.channel || 'meta').toLowerCase();
                return ch === 'meta' || ch === 'facebook' || ch === 'instagram';
            });
        },
        relocateTargetCampaign() {
            if (!this.relocate.targetCampaignId) return null;
            return (this.campaigns || []).find((c) => c.id === this.relocate.targetCampaignId) || null;
        },
        relocateTargetAdsets() {
            const c = this.relocateTargetCampaign;
            if (!c) return [];
            const sourceId = this.relocate.adset?.id;
            return (c.adsets || []).filter((a) => !sourceId || Number(a.id) !== Number(sourceId));
        },
        lastLiveSyncLabel() {
            void this.liveSyncTick;
            if (!this.lastLiveSyncAt) return '';
            const sec = Math.max(0, Math.round((Date.now() - this.lastLiveSyncAt) / 1000));
            if (sec < 5) return 'just now';
            if (sec < 60) return `${sec}s ago`;
            const min = Math.round(sec / 60);
            return `${min}m ago`;
        },
        noticeKicker() {
            if (this.notice.variant === 'meta') {
                return {
                    success: 'Meta',
                    error: 'Meta error',
                    confirm: 'Meta campaigns',
                    info: 'Meta',
                }[this.notice.type] || 'Meta';
            }
            return {
                success: 'Success',
                error: 'Something went wrong',
                confirm: 'Please confirm',
                info: 'Notice',
            }[this.notice.type] || 'Notice';
        },
        noticeLead() {
            const lines = String(this.notice.message || '')
                .split(/\n+/)
                .map((l) => l.trim())
                .filter(Boolean);
            return lines[0] || '';
        },
        noticePoints() {
            const lines = String(this.notice.message || '')
                .split(/\n+/)
                .map((l) => l.trim())
                .filter(Boolean);
            return lines.slice(1);
        },
        noticeConfirmClass() {
            if (this.notice.type === 'error') return 'ch-btn--danger';
            if (this.notice.variant === 'meta') return 'ch-btn--meta';
            return 'ch-btn--primary';
        },
        workspaceOpen() {
            return this.editorOpen || this.plannerOpen;
        },
        pushProgressPct() {
            if (!this.pushProgress.total) return 0;
            return Math.min(100, Math.round((this.pushProgress.done / this.pushProgress.total) * 100));
        },
        billingTitle() {
            const state = this.metaStatus.billingState;
            if (state === 'ready') return 'Payment method on file';
            if (state === 'payment_required') return 'Payment method required';
            if (state === 'unsettled') return 'Account unsettled';
            if (state === 'account_blocked') return 'Ad account blocked';
            if (state === 'access_blocked') return 'API access blocked';
            if (state === 'not_configured') return 'Meta not configured';
            if (state === 'error') return 'Could not check billing';
            if (state === 'unknown') return 'Billing not verified';
            return this.metaStatus.ok ? 'Meta connected' : 'Meta status';
        },
        metaPillClass() {
            if (!this.metaStatus.checked) return 'is-idle';
            if (!this.metaStatus.ok) return 'is-bad';
            if (this.metaStatus.billingReady) return 'is-ok';
            return 'is-warn';
        },
        plannerAllAdsets() {
            return this.plannerCampaign?.adsets || [];
        },
        plannerAdsets() {
            const all = this.plannerAllAdsets;
            if (!this.plannerFocusAdsetId) return all;
            return all.filter((a) => Number(a.id) === Number(this.plannerFocusAdsetId));
        },
        plannerFocusAdset() {
            if (!this.plannerFocusAdsetId) return null;
            return this.plannerAllAdsets.find((a) => Number(a.id) === Number(this.plannerFocusAdsetId)) || null;
        },
        plannerFocusedAd() {
            if (!this.plannerFocusAdId || !this.plannerFocusAdset) return null;
            return this.visibleMetaAds(this.plannerFocusAdset.meta_ads).find(
                (ad) => String(ad.id) === String(this.plannerFocusAdId)
            ) || null;
        },
        plannerDrafts() {
            return this.plannerAdsets.filter((a) => a.is_draft || !a.external_adset_id);
        },
        plannerPushed() {
            return this.plannerAdsets.filter((a) => !!a.external_adset_id);
        },
        funnelCampaignOptions() {
            const map = new Map();
            (this.funnel.hub_campaigns || []).forEach((c) => {
                if (c.utm_campaign) map.set(c.utm_campaign, c.name || c.utm_campaign);
            });
            (this.funnel.campaigns || []).forEach((r) => {
                if (r.campaign && r.campaign !== '(none)' && !map.has(r.campaign)) {
                    map.set(r.campaign, r.campaign_name || r.label || r.campaign);
                }
            });
            (this.campaigns || []).forEach((c) => {
                if (c.utm_campaign && !map.has(c.utm_campaign)) {
                    map.set(c.utm_campaign, c.name || c.utm_campaign);
                }
            });
            return [...map.entries()]
                .map(([value, label]) => ({ value, label: label === value ? value : `${label} (${value})` }))
                .sort((a, b) => a.label.localeCompare(b.label));
        },
        funnelContentOptions() {
            const set = new Set();
            (this.funnel.ads || []).forEach((r) => {
                if (r.content) set.add(r.content);
            });
            return [...set].sort();
        },
        filteredFunnelJourneys() {
            const rows = this.funnel.journeys || [];
            if (this.funnelStageFilter === 'all') return rows;
            return rows.filter((j) => j.stage === this.funnelStageFilter);
        },
        performanceKpis() {
            const t = this.performance.totals || {};
            const labels = this.performance.labels || {};
            return [
                { label: 'Ad spend', value: this.formatMoney(t.spend), hint: labels.spend || null },
                { label: 'Store revenue', value: this.formatMoney(t.revenue), hint: labels.revenue || null },
                { label: 'Purchases', value: t.orders ?? 0, hint: labels.orders || null },
                { label: 'ROAS', value: t.roas != null ? `${t.roas}x` : '—' },
                { label: 'CPA', value: t.cpa != null ? this.formatMoney(t.cpa) : '—' },
                { label: 'CPC', value: t.cpc != null ? this.formatMoney(t.cpc) : '—' },
                { label: 'CPM', value: t.cpm != null ? this.formatMoney(t.cpm) : '—' },
                { label: 'CTR', value: t.ctr != null ? `${t.ctr}%` : '—' },
                { label: 'Impressions', value: this.formatCount(t.impressions) },
                { label: 'Link clicks', value: this.formatCount(t.clicks) },
            ];
        },
        performanceById() {
            const map = {};
            for (const row of this.performance.campaigns || []) {
                map[row.id] = row;
            }
            return map;
        },
        filteredCampaigns() {
            const q = (this.campaignSearch || '').trim().toLowerCase();
            let rows = [...(this.campaigns || [])];
            if (this.campaignStatusFilter !== 'all') {
                rows = rows.filter((c) => String(c.status || '').toLowerCase() === this.campaignStatusFilter);
            }
            if (this.campaignChannelFilter !== 'all') {
                rows = rows.filter((c) => String(c.channel || '') === this.campaignChannelFilter);
            }
            if (q) {
                rows = rows.filter((c) => {
                    const hay = [
                        c.name,
                        c.utm_campaign,
                        c.external_campaign_id,
                        c.objective,
                    ].map((v) => String(v || '').toLowerCase()).join(' ');
                    return hay.includes(q);
                });
            }
            const sort = this.campaignSort;
            const perf = this.performanceById;
            rows.sort((a, b) => {
                const pa = perf[a.id] || {};
                const pb = perf[b.id] || {};
                if (sort === 'name_asc') return String(a.name || '').localeCompare(String(b.name || ''));
                if (sort === 'spend_desc') return (Number(pb.spend) || Number(b.total_spend) || 0) - (Number(pa.spend) || Number(a.total_spend) || 0);
                if (sort === 'roas_desc') return (Number(pb.roas) || -1) - (Number(pa.roas) || -1);
                if (sort === 'status') return String(a.status || '').localeCompare(String(b.status || ''));
                // updated_desc default
                const ta = new Date(a.updated_at || a.created_at || 0).getTime();
                const tb = new Date(b.updated_at || b.created_at || 0).getTime();
                return tb - ta || (b.id - a.id);
            });
            return rows;
        },
        campaignPageCount() {
            return Math.max(1, Math.ceil(this.filteredCampaigns.length / this.campaignPageSize));
        },
        pagedCampaigns() {
            const page = Math.min(this.campaignPage, this.campaignPageCount);
            const start = (page - 1) * this.campaignPageSize;
            return this.filteredCampaigns.slice(start, start + this.campaignPageSize);
        },
        allVisibleCampaignsSelected() {
            const ids = this.pagedCampaigns.map((c) => c.id);
            return ids.length > 0 && ids.every((id) => this.selectedCampaignIds.includes(id));
        },
        catalogTotals() {
            return this.catalogSync.totals || {};
        },
        productPnLKpis() {
            const t = this.productPnL.totals || {};
            return [
                { label: 'Ad spend', value: this.formatMoney(t.spend), tone: '' },
                { label: 'Store revenue', value: this.formatMoney(t.revenue), tone: '' },
                { label: 'Ad P&L', value: this.formatSignedMoney(t.profit), tone: this.pnlTone(t.result) },
                { label: 'Est. net', value: t.net_est != null ? this.formatSignedMoney(t.net_est) : '—', tone: t.net_est != null ? (t.net_est >= 0 ? 'is-profit' : 'is-loss') : '' },
                { label: 'In profit', value: t.products_profit ?? 0, tone: 'is-profit' },
                { label: 'In loss', value: t.products_loss ?? 0, tone: 'is-loss' },
                { label: 'Live ads', value: t.ads_running ?? 0, tone: '' },
                { label: 'ROAS', value: t.roas != null ? `${t.roas}x` : '—', tone: '' },
            ];
        },
        filteredProductPnL() {
            const q = (this.productPnLSearch || '').trim().toLowerCase();
            let rows = [...(this.productPnL.products || [])];
            if (this.productPnLFilter === 'profit') rows = rows.filter((r) => r.result === 'profit');
            else if (this.productPnLFilter === 'loss') rows = rows.filter((r) => r.result === 'loss');
            else if (this.productPnLFilter === 'live') rows = rows.filter((r) => (r.ads_running || 0) > 0);
            else if (this.productPnLFilter === 'break_even') rows = rows.filter((r) => r.result === 'break_even');
            if (q) {
                rows = rows.filter((r) => {
                    const hay = [r.name, r.sku, r.slug, r.utm_content].map((v) => String(v || '').toLowerCase()).join(' ');
                    return hay.includes(q);
                });
            }
            const sort = this.productPnLSort;
            rows.sort((a, b) => {
                if (sort === 'spend') return (b.spend || 0) - (a.spend || 0);
                if (sort === 'revenue') return (b.revenue || 0) - (a.revenue || 0);
                if (sort === 'profit_desc') return (b.profit || 0) - (a.profit || 0);
                if (sort === 'profit_asc') return (a.profit || 0) - (b.profit || 0);
                if (sort === 'ads') return (b.ads_running || 0) - (a.ads_running || 0);
                if (sort === 'name') return String(a.name || '').localeCompare(String(b.name || ''));
                // result: keep API order (loss first)
                return 0;
            });
            return rows;
        },
    },
    async mounted() {
        await this.loadCampaigns();
        this.checkMetaStatus(true);
        this.startLiveSync();
        document.addEventListener('visibilitychange', this.onVisibilityChange);
    },
    beforeUnmount() {
        this.stopLiveSync();
        document.removeEventListener('visibilitychange', this.onVisibilityChange);
    },
    watch: {
        activeTab(id) {
            if (id === 'campaigns' && !this.workspaceOpen) this.startLiveSync();
            else this.stopLiveSync();
        },
        workspaceOpen(open) {
            if (open) this.stopLiveSync();
            else if (this.activeTab === 'campaigns') this.startLiveSync();
        },
    },
    methods: {
        switchTab(id) {
            this.editorOpen = false;
            this.activeTab = id;
            this.refreshActive();
        },
        refreshActive() {
            if (this.activeTab === 'campaigns') {
                this.loadCampaigns();
                this.syncMetaLive(true);
                if (!(this.performance.campaigns || []).length) this.loadPerformance(true);
            }
            if (this.activeTab === 'overview') {
                this.loadPerformance();
                if (!(this.campaigns || []).length) this.loadCampaigns(true);
            }
            if (this.activeTab === 'product-pnl') this.loadProductPnL();
            if (this.activeTab === 'performance') this.loadPerformance();
            if (this.activeTab === 'winners') this.loadWinningAds();
            if (this.activeTab === 'funnel') this.loadFunnel();
            if (this.activeTab === 'recovery') this.loadRecovery();
            if (this.activeTab === 'audiences') this.loadAudiences();
            if (this.activeTab === 'catalog') {
                this.loadCatalog();
                this.loadCatalogSync();
            }
        },
        onVisibilityChange() {
            if (document.hidden) return;
            if (this.activeTab === 'campaigns' && !this.workspaceOpen) {
                this.syncMetaLive(true);
            }
        },
        startLiveSync() {
            this.stopLiveSync();
            if (this.activeTab !== 'campaigns' || this.workspaceOpen) return;
            this.syncMetaLive(true);
            this.liveSyncTimer = setInterval(() => {
                this.liveSyncTick += 1;
                if (!document.hidden && this.activeTab === 'campaigns' && !this.workspaceOpen) {
                    this.syncMetaLive(true);
                }
            }, 20000);
        },
        stopLiveSync() {
            if (this.liveSyncTimer) {
                clearInterval(this.liveSyncTimer);
                this.liveSyncTimer = null;
            }
        },
        /** Merge Meta live summary into campaign cards (Products / Ad sets / On Meta / Drafts / Running). */
        applyCampaignLiveSummaries(summaries) {
            if (!Array.isArray(summaries) || !summaries.length) return;
            const byId = new Map(summaries.map((s) => [Number(s.id), s]));
            this.campaigns = (this.campaigns || []).map((c) => {
                const patch = byId.get(Number(c.id));
                if (!patch) return { ...c };
                const adsetById = new Map((patch.adsets || []).map((a) => [Number(a.id), a]));
                const adsets = (c.adsets || []).map((a) => {
                    const p = adsetById.get(Number(a.id));
                    return p
                        ? {
                            ...a,
                            status: p.status ?? a.status,
                            meta_effective_status: p.meta_effective_status ?? a.meta_effective_status,
                            external_adset_id: p.external_adset_id ?? a.external_adset_id,
                            is_draft: p.is_draft ?? a.is_draft,
                            daily_budget: p.daily_budget ?? a.daily_budget,
                            name: p.name || a.name,
                            product_name: p.product_name || a.product_name,
                            thumb: p.thumb || a.thumb || null,
                            thumbs: Array.isArray(p.thumbs) && p.thumbs.length ? p.thumbs : (a.thumbs || []),
                            meta_ads: Array.isArray(p.meta_ads) ? p.meta_ads.map((ad) => ({ ...ad })) : (a.meta_ads || []),
                            ads_on_meta: p.ads_on_meta ?? a.ads_on_meta,
                            ads_running: p.ads_running ?? a.ads_running,
                        }
                        : { ...a };
                });
                // Include any adsets returned by sync that local list was missing.
                for (const p of (patch.adsets || [])) {
                    if (!adsets.some((a) => Number(a.id) === Number(p.id))) {
                        adsets.push({ ...p });
                    }
                }
                return {
                    ...c,
                    status: patch.status || c.status,
                    adsets,
                    products: Array.isArray(c.products) ? [...c.products] : c.products,
                };
            });
            this.liveSyncTick += 1;
        },
        async syncMetaLive(silent = true) {
            if (this.liveSyncing) return;
            // Skip only when list is loaded and nothing is Meta-linked
            if ((this.campaigns || []).length > 0
                && !(this.campaigns || []).some((c) => c.external_campaign_id)) {
                return;
            }
            this.liveSyncing = true;
            try {
                const res = await axios.post('admin/campaigns/sync-meta-live', null, { timeout: 90000 });
                const d = res.data?.data || {};
                if (d.ok || res.data?.status) {
                    // Immediate card-stat patch from sync payload, then full reload.
                    this.applyCampaignLiveSummaries(d.campaigns || []);
                    await this.loadCampaigns(true);
                    this.applyCampaignLiveSummaries(d.campaigns || []);
                    if (this.plannerOpen && this.plannerCampaign?.id) {
                        const fresh = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
                        if (fresh) this.plannerCampaign = fresh;
                    }
                    this.lastLiveSyncAt = Date.now();
                    this.liveSyncTick += 1;
                    if (!silent) {
                        alertService.success(d.message || 'Synced live status from Meta');
                    }
                } else if (!silent) {
                    alertService.error(d.message || res.data?.message || 'Live sync failed');
                }
            } catch (e) {
                if (!silent) {
                    alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
                }
            } finally {
                this.liveSyncing = false;
            }
        },
        campaignStatusLabel(c) {
            const s = String(c?.status || 'draft').toLowerCase();
            if (s === 'active') return 'Active';
            if (s === 'paused') return 'Paused';
            if (s === 'completed') return 'Completed';
            return s || 'Draft';
        },
        adsetIsConfiguredActive(a) {
            return String(a?.status || '').toUpperCase() === 'ACTIVE';
        },
        adsetLiveLabel(a) {
            if (!a?.external_adset_id) return 'Draft';
            const eff = String(a.meta_effective_status || a.status || '').toUpperCase();
            return ({
                ACTIVE: 'Running',
                PAUSED: 'Paused',
                CAMPAIGN_PAUSED: 'Campaign paused',
                WITH_ISSUES: 'With issues',
                PENDING_REVIEW: 'Pending review',
                DISAPPROVED: 'Disapproved',
                PREAPPROVED: 'Preapproved',
                PENDING_BILLING_INFO: 'Billing needed',
                ADSET_PAUSED: 'Ad set paused',
                IN_PROCESS: 'Processing',
                WITH_ISSUES_AND_PENDING_REVIEW: 'Issues / review',
            })[eff] || (eff ? eff.replace(/_/g, ' ').toLowerCase() : 'Paused');
        },
        adsetLiveClass(a) {
            const eff = String(a?.meta_effective_status || a?.status || '').toUpperCase();
            if (eff === 'ACTIVE') return 'is-on';
            if (['WITH_ISSUES', 'DISAPPROVED', 'PENDING_BILLING_INFO'].includes(eff)) return 'is-warn';
            return 'is-off';
        },
        formatMoney(v) {
            const n = Number(v || 0);
            return n.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 });
        },
        formatCount(v) {
            const n = Number(v || 0);
            if (!Number.isFinite(n)) return '0';
            return Math.round(n).toLocaleString();
        },
        formatPct(v) {
            const n = Number(v || 0);
            return n.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 1 });
        },
        formatShortDate(v) {
            if (!v) return '—';
            const d = new Date(v);
            if (Number.isNaN(d.getTime())) return '—';
            return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
        },
        adsetTitle(a) {
            if ((a.products || []).length === 1) return a.products[0].name || a.product_name || a.name;
            if ((a.products || []).length > 1) return `${a.products.length} products · ${a.name || 'Ad set'}`;
            return a.product_name || a.name || 'Ad set';
        },
        adsetStatusLabel(a) {
            if (!a.external_adset_id) return 'Draft';
            return a.meta_effective_status || a.status || 'PAUSED';
        },
        adsetCardClass(a) {
            if (!a.external_adset_id) return 'is-draft';
            return a.status === 'ACTIVE' ? 'is-on' : 'is-off';
        },
        isMetaChannel(channel) {
            return ['meta', 'facebook', 'instagram'].includes(channel);
        },
        channelLabel(channel) {
            return {
                meta: 'Meta',
                facebook: 'Facebook',
                instagram: 'Instagram',
                google: 'Google',
                tiktok: 'TikTok',
                other: 'Other',
            }[channel] || channel;
        },
        statusClass(status) {
            return {
                draft: 'is-draft',
                active: 'is-active',
                paused: 'is-paused',
                completed: 'is-done',
            }[status] || 'is-draft';
        },
        async checkMetaStatus(silent = false) {
            try {
                const res = await axios.get('admin/campaigns/meta/status');
                const data = res.data?.data || {};
                const billing = data.billing || {};
                this.metaStatus = {
                    checked: true,
                    ok: !!data.ok,
                    message: data.message || '',
                    adAccountId: data.ad_account_id || billing.ad_account_id || '',
                    recentCampaigns: data.recent_campaigns || [],
                    adsManagerUrl: data.ads_manager_url || '',
                    billingReady: !!(data.billing_ready ?? billing.ready),
                    billingState: billing.state || (data.ok ? 'unknown' : 'error'),
                    billingMessage: billing.message || data.message || '',
                    billingUrl: data.billing_url || billing.billing_url || '',
                    statusLabel: billing.status_label || '',
                    currency: data.currency || billing.currency || '',
                    accountName: data.name || billing.name || '',
                    tokenName: data.token?.name || '',
                    tokenId: data.token?.id || '',
                    tokenSource: data.token_source || '',
                    tokenPermissions: data.token?.permissions || [],
                    tokenMissing: data.token?.missing_recommended || [],
                };
                if (!silent) {
                    if (data.ok && this.metaStatus.billingReady) {
                        alertService.success(data.message || 'Meta connected — billing ready');
                    } else if (data.ok) {
                        alertService.error(this.metaStatus.billingMessage || 'Add a Meta payment method before Push Ads');
                    } else {
                        alertService.error(data.message || 'Meta not connected');
                    }
                }
            } catch (e) {
                const d = e.response?.data?.data || {};
                this.metaStatus = {
                    checked: true,
                    ok: false,
                    message: d.message || e.response?.data?.message || e.message,
                    adAccountId: d.ad_account_id || '',
                    recentCampaigns: [],
                    adsManagerUrl: '',
                    billingReady: false,
                    billingState: 'error',
                    billingMessage: d.message || e.response?.data?.message || e.message,
                    billingUrl: 'https://business.facebook.com/billing_hub',
                    statusLabel: '',
                    currency: '',
                    accountName: '',
                    tokenName: d.token?.name || '',
                    tokenId: d.token?.id || '',
                    tokenSource: d.token_source || '',
                    tokenPermissions: d.token?.permissions || [],
                    tokenMissing: d.token?.missing_recommended || [],
                };
                if (!silent) alertService.error(this.metaStatus.message);
            }
        },
        async ensureMetaBillingReady() {
            if (!this.metaStatus.checked) {
                await this.checkMetaStatus(true);
            }
            const blockStates = ['payment_required', 'unsettled', 'account_blocked', 'not_configured', 'error'];
            if (this.metaStatus.ok && this.metaStatus.billingReady) return true;
            if (!blockStates.includes(this.metaStatus.billingState) && this.metaStatus.ok) return true;

            if (this.metaStatus.billingState === 'access_blocked') {
                const go = await this.showNotice({
                    type: 'confirm',
                    variant: 'meta',
                    title: this.billingTitle,
                    message: (this.metaStatus.billingMessage || 'Meta blocked billing/status API access for this ad account.')
                        + '\nPayment method may already be added in Billing & payments.'
                        + '\nYou can continue, but some Meta checks may stay limited until token/account access is fixed.',
                    detail: [
                        this.metaStatus.accountName ? `Account: ${this.metaStatus.accountName}` : '',
                        this.metaStatus.adAccountId ? `Ad account: ${this.metaStatus.adAccountId}` : '',
                        this.metaStatus.tokenName || this.metaStatus.tokenId
                            ? `Token user: ${this.metaStatus.tokenName || 'unknown'} (${this.metaStatus.tokenId || 'no-id'})`
                            : '',
                        (this.metaStatus.tokenPermissions || []).length
                            ? `Scopes: ${this.metaStatus.tokenPermissions.join(', ')}`
                            : '',
                        (this.metaStatus.tokenMissing || []).length
                            ? `Missing: ${this.metaStatus.tokenMissing.join(', ')}`
                            : '',
                    ].filter(Boolean).join('\n'),
                    primaryUrl: this.metaStatus.billingUrl || 'https://business.facebook.com/billing_hub',
                    primaryLabel: 'Open Billing',
                    confirmLabel: 'Continue anyway',
                    cancelLabel: 'Cancel',
                });
                return !!go;
            }

            const openBilling = await this.showNotice({
                type: 'error',
                variant: 'meta',
                title: this.billingTitle,
                message: (this.metaStatus.billingMessage || 'Fix Meta billing before Push Ads.')
                    + '\nOpen Billing & payments, add a valid card for this ad account.'
                    + '\nCome back and refresh — then Push Ads again.',
                detail: [
                    this.metaStatus.accountName ? `Account: ${this.metaStatus.accountName}` : '',
                    this.metaStatus.adAccountId ? `Ad account: ${this.metaStatus.adAccountId}` : '',
                    this.metaStatus.statusLabel ? `Status: ${this.metaStatus.statusLabel}` : '',
                    this.metaStatus.currency ? `Currency: ${this.metaStatus.currency}` : '',
                    this.metaStatus.tokenName || this.metaStatus.tokenId
                        ? `Token user: ${this.metaStatus.tokenName || 'unknown'} (${this.metaStatus.tokenId || 'no-id'})`
                        : '',
                    (this.metaStatus.tokenPermissions || []).length
                        ? `Scopes: ${this.metaStatus.tokenPermissions.join(', ')}`
                        : '',
                    (this.metaStatus.tokenMissing || []).length
                        ? `Missing: ${this.metaStatus.tokenMissing.join(', ')}`
                        : '',
                ].filter(Boolean).join('\n'),
                primaryUrl: this.metaStatus.billingUrl || 'https://business.facebook.com/billing_hub',
                primaryLabel: 'Open Billing',
                confirmLabel: 'Close',
            });
            if (openBilling && this.metaStatus.billingUrl) {
                // primary button already opens URL via openNoticeUrl; confirm just closes
            }
            return false;
        },
        adsManagerUrlFor(c) {
            const act = String(this.metaStatus.adAccountId || '').replace(/^act_/, '');
            const id = c?.external_campaign_id;
            if (!act) {
                return id
                    ? `https://adsmanager.facebook.com/adsmanager/manage/campaigns?selected_campaign_ids=${encodeURIComponent(id)}`
                    : 'https://adsmanager.facebook.com/adsmanager/manage/campaigns';
            }
            let url = `https://adsmanager.facebook.com/adsmanager/manage/campaigns?act=${encodeURIComponent(act)}`;
            if (id) url += `&selected_campaign_ids=${encodeURIComponent(id)}`;
            return url;
        },
        async openInAdsManager(c) {
            if (!this.metaStatus.adAccountId) {
                await this.checkMetaStatus(true);
            }
            // Prefer server-verified deep link when available
            this.loading.isActive = true;
            try {
                if (c?.external_campaign_id) {
                    const res = await axios.get(`admin/campaigns/${c.id}/verify-meta`);
                    const d = res.data?.data || {};
                    if (d.ads_manager_url) {
                        window.open(d.ads_manager_url, '_blank', 'noopener');
                        if (d.ok) {
                            alertService.success(d.message || 'Opening Ads Manager — clear Delivery filters to see Off campaigns.');
                        } else {
                            alertService.error(d.message || 'Meta verify failed — still opening Ads Manager.');
                        }
                        return;
                    }
                }
            } catch (e) {
                // fall through to local URL
            } finally {
                this.loading.isActive = false;
            }
            window.open(this.adsManagerUrlFor(c), '_blank', 'noopener');
        },
        showNotice(opts = {}) {
            // Full-screen loader sits above dialogs — always clear before opening a notice.
            this.loading.isActive = false;
            if (this.notice._resolver) {
                this.notice._resolver(false);
                this.notice._resolver = null;
            }
            this.notice = {
                open: true,
                type: opts.type || 'info',
                variant: opts.variant || '',
                title: opts.title || 'Notice',
                message: opts.message || '',
                detail: opts.detail || '',
                confirmLabel: opts.confirmLabel || (opts.type === 'confirm' ? 'Confirm' : 'OK'),
                cancelLabel: opts.cancelLabel || (opts.type === 'confirm' ? 'Cancel' : ''),
                primaryUrl: opts.primaryUrl || '',
                primaryLabel: opts.primaryLabel || 'Ads Manager',
                _resolver: null,
            };
            return new Promise((resolve) => {
                this.notice._resolver = resolve;
            });
        },
        async showConfirm(message, title = 'Confirm', opts = {}) {
            return this.showNotice({
                type: 'confirm',
                variant: opts.variant || '',
                title,
                message,
                confirmLabel: opts.confirmLabel || 'Yes, continue',
                cancelLabel: opts.cancelLabel || 'Cancel',
            });
        },
        closeNotice(confirmed) {
            const resolver = this.notice._resolver;
            this.notice.open = false;
            this.notice._resolver = null;
            if (resolver) resolver(Boolean(confirmed));
        },
        openNoticeUrl() {
            if (this.notice.primaryUrl) {
                window.open(this.notice.primaryUrl, '_blank', 'noopener');
            }
        },
        async verifyOnMeta(c) {
            this.loading.isActive = true;
            try {
                const res = await axios.get(`admin/campaigns/${c.id}/verify-meta`);
                const d = res.data?.data || {};
                if (d.ok) {
                    const open = await this.showNotice({
                        type: 'success',
                        title: 'Verified on Meta',
                        message: d.message || 'Found on Meta',
                        detail: d.hint || '',
                        primaryUrl: d.ads_manager_url || '',
                        confirmLabel: 'Close',
                    });
                    if (open && d.ads_manager_url) {
                        // primary button already opens; OK just closes
                    }
                } else {
                    await this.showNotice({
                        type: 'error',
                        title: 'Meta verify failed',
                        message: d.message || res.data?.message || 'Not found on Meta',
                    });
                }
            } catch (e) {
                const d = e.response?.data?.data || {};
                await this.showNotice({
                    type: 'error',
                    title: 'Meta verify failed',
                    message: d.message || e.response?.data?.message || e.message,
                });
            } finally {
                this.loading.isActive = false;
            }
        },
        async loadCampaigns(silent = false) {
            if (!silent) this.loading.isActive = true;
            try {
                const res = await axios.get('admin/campaigns', {
                    params: { paginate: 0, order_column: 'id', order_type: 'desc' },
                    headers: { 'Cache-Control': 'no-cache' },
                });
                const rows = res.data?.data || res.data || [];
                // New array + shallow clones so card stats (On Meta / Running) always re-render.
                this.campaigns = (Array.isArray(rows) ? rows : []).map((c) => ({
                    ...c,
                    products: Array.isArray(c.products) ? [...c.products] : c.products,
                    adsets: Array.isArray(c.adsets) ? c.adsets.map((a) => ({ ...a })) : [],
                }));
                this.liveSyncTick += 1;
            } catch (e) {
                if (!silent) alertService.error(e.response?.data?.message || e.message);
            } finally {
                if (!silent) this.loading.isActive = false;
            }
        },
        async loadPerformance(silent = false) {
            if (!silent) this.loading.isActive = true;
            try {
                const [perf, attr] = await Promise.all([
                    axios.get('admin/campaigns/performance', { params: { from: this.from, to: this.to } }),
                    axios.get('admin/campaigns/attribution', { params: { from: this.from, to: this.to } }),
                ]);
                this.performance = perf.data?.data || {};
                this.attribution = attr.data?.data || {};
            } catch (e) {
                if (!silent) alertService.error(e.response?.data?.message || e.message);
            } finally {
                if (!silent) this.loading.isActive = false;
            }
        },
        async loadProductPnL(silent = false) {
            if (!silent) this.loading.isActive = true;
            try {
                const res = await axios.get('admin/campaigns/product-profit-loss', {
                    params: { from: this.from, to: this.to },
                });
                this.productPnL = res.data?.data || { products: [], totals: {}, labels: {} };
            } catch (e) {
                if (!silent) alertService.error(e.response?.data?.message || e.message);
            } finally {
                if (!silent) this.loading.isActive = false;
            }
        },
        async syncMetaSpendThenPnL() {
            await this.syncMetaSpend();
            if (this.activeTab === 'product-pnl') await this.loadProductPnL(true);
        },
        toggleProductPnLRow(id) {
            this.productPnLExpanded = {
                ...this.productPnLExpanded,
                [id]: !this.productPnLExpanded[id],
            };
        },
        pnlTone(result) {
            if (result === 'profit') return 'is-profit';
            if (result === 'loss') return 'is-loss';
            return '';
        },
        formatSignedMoney(v) {
            const n = Number(v || 0);
            const abs = Math.abs(n).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 });
            if (n > 0) return `+${abs}`;
            if (n < 0) return `−${abs}`;
            return abs;
        },
        productPnLBadge(result) {
            return {
                profit: 'Profit',
                loss: 'Loss',
                break_even: 'Break-even',
                no_data: 'No data',
            }[result] || result;
        },
        campaignPerf(c) {
            return this.performanceById[c.id] || {};
        },
        toggleSelectAllCampaigns() {
            const ids = this.pagedCampaigns.map((c) => c.id);
            if (this.allVisibleCampaignsSelected) {
                this.selectedCampaignIds = this.selectedCampaignIds.filter((id) => !ids.includes(id));
            } else {
                const set = new Set([...this.selectedCampaignIds, ...ids]);
                this.selectedCampaignIds = [...set];
            }
        },
        toggleSelectCampaign(id) {
            if (this.selectedCampaignIds.includes(id)) {
                this.selectedCampaignIds = this.selectedCampaignIds.filter((x) => x !== id);
            } else {
                this.selectedCampaignIds = [...this.selectedCampaignIds, id];
            }
        },
        async bulkSetCampaignStatus(status) {
            const selected = (this.campaigns || []).filter(
                (c) => this.selectedCampaignIds.includes(c.id) && c.external_campaign_id && this.isMetaChannel(c.channel)
            );
            if (!selected.length) {
                alertService.error('Select Meta-linked campaigns to enable or pause.');
                return;
            }
            const ok = await this.showNotice({
                type: 'confirm',
                title: status === 'ACTIVE' ? 'Enable campaigns?' : 'Pause campaigns?',
                message: `${selected.length} campaign(s) will be set to ${status} on Meta.`,
                confirmLabel: status === 'ACTIVE' ? 'Enable' : 'Pause',
                cancelLabel: 'Cancel',
            });
            if (!ok) return;
            for (const c of selected) {
                await this.setCampaignStatus(c, status);
            }
            this.selectedCampaignIds = [];
        },
        resetCampaignFilters() {
            this.campaignSearch = '';
            this.campaignStatusFilter = 'all';
            this.campaignChannelFilter = 'all';
            this.campaignSort = 'updated_desc';
            this.campaignPage = 1;
        },
        async syncMetaSpend() {
            this.loading.isActive = true;
            try {
                const res = await axios.post('admin/campaigns/sync-meta-spend', {
                    from: this.from,
                    to: this.to,
                });
                const d = res.data?.data || {};
                if (res.data?.status || d.ok) {
                    alertService.success(d.message || res.data?.message || 'Meta spend synced');
                    await this.loadPerformance();
                } else {
                    alertService.error(d.message || res.data?.message || 'Sync failed');
                }
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async loadWinningAds(silent = false) {
            if (!silent) this.loading.isActive = true;
            try {
                const res = await axios.get('admin/campaigns/winning-ads', {
                    params: { window: this.winningWindow },
                });
                this.winningBoard = res.data?.data || {
                    ads: [],
                    recommendations: [],
                    summary: {},
                    stale: true,
                };
            } catch (e) {
                if (!silent) alertService.error(e.response?.data?.message || e.message);
            } finally {
                if (!silent) this.loading.isActive = false;
            }
        },
        async refreshWinningAds() {
            this.winningRefreshing = true;
            this.loading.isActive = true;
            try {
                const res = await axios.post('admin/campaigns/winning-ads/refresh', {
                    from: this.from,
                    to: this.to,
                    window: this.winningWindow,
                });
                const d = res.data?.data || {};
                if (res.data?.status || d.ok) {
                    this.winningBoard = d.board || d;
                    alertService.success(d.message || res.data?.message || 'Live Insights synced & detected');
                } else {
                    if (d.board) this.winningBoard = { ...d.board, stale: true };
                    alertService.error(d.message || res.data?.message || 'Refresh failed');
                }
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.winningRefreshing = false;
                this.loading.isActive = false;
            }
        },
        async onWinningWindowChange(window) {
            this.winningWindow = window || '7d';
            await this.loadWinningAds();
        },
        async approveWinningRecommendation(rec) {
            if (!rec?.id) return;
            this.loading.isActive = true;
            try {
                const res = await axios.post(`admin/campaigns/winning-ads/recommendations/${rec.id}/approve`);
                if (res.data?.status) {
                    alertService.success(res.data?.message || 'Approved');
                    await this.loadWinningAds(true);
                    await this.loadCampaigns(true);
                } else {
                    alertService.error(res.data?.message || 'Approve failed');
                }
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async approveAllPauseRecommendations() {
            const n = (this.winningBoard?.recommendations || []).filter((r) => r.recommendation === 'pause').length;
            if (!n) {
                alertService.error('No open pause suggestions.');
                return;
            }
            if (!window.confirm(`Pause ${n} weak ad(s) on Meta now?`)) return;
            this.winningRefreshing = true;
            try {
                const res = await axios.post('admin/campaigns/winning-ads/recommendations/approve-pauses');
                if (res.data?.status) {
                    alertService.success(res.data?.message || 'Paused weak ads');
                    await this.loadWinningAds(true);
                    await this.loadCampaigns(true);
                } else {
                    alertService.error(res.data?.message || 'Bulk pause failed');
                }
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.winningRefreshing = false;
            }
        },
        async dismissWinningRecommendation(rec) {
            if (!rec?.id) return;
            try {
                const res = await axios.post(`admin/campaigns/winning-ads/recommendations/${rec.id}/dismiss`);
                if (res.data?.status) {
                    alertService.success(res.data?.message || 'Dismissed');
                    await this.loadWinningAds(true);
                } else {
                    alertService.error(res.data?.message || 'Dismiss failed');
                }
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            }
        },
        async loadFunnel() {
            this.loading.isActive = true;
            try {
                const params = {
                    from: this.from,
                    to: this.to,
                    limit: 50,
                };
                if (this.funnelCampaignFilter) params.campaign = this.funnelCampaignFilter;
                if (this.funnelContentFilter) params.content = this.funnelContentFilter;
                const res = await axios.get('admin/campaigns/funnel', { params });
                this.funnel = res.data?.data || {
                    kpis: {},
                    steps: [],
                    campaigns: [],
                    ads: [],
                    journeys: [],
                    hub_campaigns: [],
                    message: null,
                };
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        onFunnelCampaignChange() {
            this.funnelContentFilter = '';
            this.loadFunnel();
        },
        resetFunnelAll() {
            const to = new Date();
            const from = new Date();
            from.setDate(from.getDate() - 29);
            this.from = from.toISOString().slice(0, 10);
            this.to = to.toISOString().slice(0, 10);
            this.funnelCampaignFilter = '';
            this.funnelContentFilter = '';
            this.funnelStageFilter = 'all';
            this.loadFunnel();
        },
        filterFunnelToCampaign(row) {
            if (!row) return;
            this.funnelCampaignFilter = row.campaign && row.campaign !== '(none)' ? row.campaign : '';
            this.funnelContentFilter = '';
            this.funnelStageFilter = 'all';
            this.loadFunnel();
        },
        filterFunnelToAd(row) {
            if (!row) return;
            this.funnelCampaignFilter = row.campaign && row.campaign !== '(none)' ? row.campaign : '';
            this.funnelContentFilter = row.content || '';
            this.funnelStageFilter = 'all';
            this.loadFunnel();
        },
        async loadRecovery() {
            this.loading.isActive = true;
            try {
                const res = await axios.get('admin/campaigns/recovery', { params: { from: this.from, to: this.to } });
                this.recovery = res.data?.data || {};
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async loadAudiences() {
            this.loading.isActive = true;
            try {
                const res = await axios.get('admin/campaigns/audiences', { params: { segment: this.audienceSegment } });
                this.audience = res.data?.data || {};
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async loadCatalog() {
            this.loading.isActive = true;
            try {
                const res = await axios.get('admin/campaigns/catalog');
                this.catalog = res.data?.data || {};
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async loadCatalogSync() {
            try {
                const res = await axios.get('admin/campaigns/catalog/sync-status');
                this.catalogSync = res.data?.data || { totals: {}, recent: [] };
            } catch (e) {
                this.catalogSync = { totals: {}, recent: [], configured: false };
            }
        },
        openCreate() {
            this.closePlanner();
            this.form = emptyForm();
            this.selectedProducts = [];
            this.productPreview = null;
            this.productSearch = '';
            this.activeTab = 'campaigns';
            this.editorOpen = true;
            this.loadProductPicker();
            this.scheduleScrollWorkspaceToTop();
        },
        dummyCampaignPayload(products = []) {
            const stamp = Date.now().toString().slice(-6);

            return {
                name: `Dummy Test Campaign ${stamp}`,
                channel: 'meta',
                objective: 'sales',
                status: 'draft',
                utm_source: 'facebook',
                utm_medium: 'cpc',
                utm_campaign: `dummy-test-${stamp}`,
                utm_content: 'dummy_ad',
                utm_term: 'jewellery',
                landing_path: '/',
                daily_budget: null,
                total_budget: null,
                starts_at: '',
                ends_at: '',
                notes: 'Auto-generated dummy campaign for testing. Safe to delete.',
                product_ids: products.slice(0, 2).map((p) => p.id),
            };
        },
        async fillDummyForm() {
            this.loading.isActive = true;
            try {
                if (!this.productResults.length) {
                    await this.loadProductPicker();
                }
                const products = this.productResults.slice(0, 2);
                const dummy = this.dummyCampaignPayload(products);
                this.form = {
                    ...emptyForm(),
                    ...dummy,
                    id: this.form.id,
                };
                this.selectedProducts = [...products];
                this.productPreview = null;
                alertService.success('Dummy data filled — review and Save');
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async createDummyCampaign() {
            this.loading.isActive = true;
            try {
                const res = await axios.get('admin/campaigns/products', { params: { limit: 3 } });
                const products = res.data?.data || [];
                const payload = this.dummyCampaignPayload(products);
                await axios.post('admin/campaigns', payload);
                alertService.successFlip(1, 'Dummy campaign');
                this.editorOpen = false;
                this.activeTab = 'campaigns';
                await this.loadCampaigns();
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        openEdit(c) {
            const products = c.products || [];
            this.form = {
                ...emptyForm(),
                ...c,
                objective: normalizeObjective(c.objective),
                starts_at: c.starts_at || '',
                ends_at: c.ends_at || '',
                product_ids: products.map((p) => p.id),
            };
            this.selectedProducts = [...products];
            this.productPreview = null;
            this.productSearch = '';
            this.activeTab = 'campaigns';
            this.closePlanner();
            this.editorOpen = true;
            this.loadProductPicker();
            this.scheduleScrollWorkspaceToTop();
        },
        closeDrawer() {
            this.editorOpen = false;
            this.productPreview = null;
            this.scheduleScrollWorkspaceToTop();
        },
        isProductSelected(id) {
            return this.form.product_ids.includes(id);
        },
        toggleProduct(product) {
            if (this.isProductSelected(product.id)) {
                this.removeSelectedProduct(product.id);
                return;
            }
            this.selectedProducts = [...this.selectedProducts, product];
            this.form.product_ids = this.selectedProducts.map((p) => p.id);
        },
        removeSelectedProduct(id) {
            this.selectedProducts = this.selectedProducts.filter((p) => p.id !== id);
            this.form.product_ids = this.selectedProducts.map((p) => p.id);
            if (this.productPreview?.product_id === id) this.productPreview = null;
        },
        onProductSearch() {
            clearTimeout(this.productSearchTimer);
            this.productSearchTimer = setTimeout(() => this.loadProductPicker(), 280);
        },
        async loadProductPicker() {
            this.productSearchLoading = true;
            try {
                const res = await axios.get('admin/campaigns/products', {
                    params: { search: this.productSearch || undefined, limit: 40 },
                });
                this.productResults = res.data?.data || [];
            } catch (e) {
                this.productResults = [];
            } finally {
                this.productSearchLoading = false;
            }
        },
        async prepareProductById(productId) {
            if (!productId) return;
            try {
                const res = await axios.get(`admin/campaigns/products/${productId}/prepare`);
                this.productPreview = res.data?.data || null;
                this.applyMetaSyncToSelected(productId, this.productPreview?.meta);
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            }
        },
        async validateProductById(productId) {
            try {
                const res = await axios.post(`admin/campaigns/products/${productId}/validate`);
                this.productPreview = res.data?.data || null;
                if (res.data?.status) alertService.success('Product validated for Meta');
                else alertService.error('Validation issues found — check preview');
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            }
        },
        async syncProductById(productId) {
            this.loading.isActive = true;
            try {
                const res = await axios.post(`admin/campaigns/products/${productId}/sync-meta`, { force: true });
                const d = res.data?.data || {};
                if (res.data?.status || d.ok) {
                    alertService.success(res.data?.message || d.message || 'Synced to Meta Catalog');
                    this.productPreview = d.data || d;
                    this.applyMetaSyncToSelected(productId, this.productPreview?.meta || this.productPreview);
                    this.loadCatalogSync();
                    this.loadProductPicker();
                } else {
                    alertService.error(res.data?.message || d.message || 'Sync failed');
                    if (d.data) this.productPreview = d.data;
                }
            } catch (e) {
                const d = e.response?.data?.data;
                if (d?.data) this.productPreview = d.data;
                else if (d) this.productPreview = d;
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async syncSelectedToMeta() {
            const ids = this.selectedProducts.map((p) => p.id);
            if (!ids.length) {
                alertService.error('Select products first');
                return;
            }
            if (!confirm(`Sync ${ids.length} product(s) to Meta Catalog?`)) return;
            this.loading.isActive = true;
            try {
                const res = await axios.post('admin/campaigns/products/sync-meta-bulk', {
                    product_ids: ids,
                    force: true,
                });
                const d = res.data?.data || {};
                alertService.success(`Synced ok:${d.ok || 0} failed:${d.failed || 0} skipped:${d.skipped || 0}`);
                this.loadCatalogSync();
                this.loadProductPicker();
                if (this.productPreview?.product_id) this.prepareProductById(this.productPreview.product_id);
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async retryFailedCatalog() {
            this.loading.isActive = true;
            try {
                const res = await axios.post('admin/campaigns/catalog/retry-failed');
                const d = res.data?.data || {};
                alertService.success(`Retry ok:${d.ok || 0} failed:${d.failed || 0}`);
                this.loadCatalogSync();
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        applyMetaSyncToSelected(productId, meta) {
            if (!meta) return;
            this.selectedProducts = this.selectedProducts.map((p) => (
                p.id === productId ? { ...p, meta_sync: meta } : p
            ));
            this.productResults = this.productResults.map((p) => (
                p.id === productId ? { ...p, meta_sync: meta } : p
            ));
        },
        async saveCampaign() {
            this.loading.isActive = true;
            try {
                const payload = {
                    ...this.form,
                    objective: normalizeObjective(this.form.objective),
                    product_ids: this.selectedProducts.map((p) => p.id),
                };
                if (this.form.id) {
                    await axios.post(`admin/campaigns/${this.form.id}`, payload);
                } else {
                    await axios.post('admin/campaigns', payload);
                }
                alertService.successFlip(1, 'Campaign');
                this.closeDrawer();
                this.loadCampaigns();
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async askDeleteFromMeta(label) {
            return this.showConfirm(
                `Also permanently delete this ${label} from Meta Ads Manager?\nYes = remove from Ads Manager too.\nNo = delete from admin only (Meta keeps it).`,
                'Delete from Ads Manager too?',
                { variant: 'meta', confirmLabel: 'Yes, delete on Meta', cancelLabel: 'Admin only' }
            );
        },
        async confirmAdminOnlyDelete(kind, message) {
            return this.showConfirm(
                `${message}\n\nDelete the ${kind} from admin only and keep the Meta copy?`,
                'Delete from admin only?',
                { variant: 'meta', confirmLabel: 'Delete admin only', cancelLabel: 'Keep both' }
            );
        },
        async handleDeleteFailure(kind, message) {
            const text = message || `Could not delete ${kind}`;
            const canFallback = /delete without meta|admin record was not deleted|local record kept/i.test(text);
            if (!canFallback) {
                await this.showNotice({
                    type: 'error',
                    variant: 'meta',
                    title: 'Delete failed',
                    message: text,
                });
                return false;
            }
            return this.confirmAdminOnlyDelete(kind, text);
        },
        async destroy(c) {
            const ok = await this.showConfirm(
                `Delete campaign “${c.name}” from admin?\nThis cannot be undone.`,
                'Delete campaign',
                { confirmLabel: 'Delete', cancelLabel: 'Cancel' }
            );
            if (!ok) return;

            let deleteFromMeta = false;
            if (c.external_campaign_id || (c.adsets || []).length) {
                deleteFromMeta = await this.askDeleteFromMeta('campaign');
            }

            this.loading.isActive = true;
            try {
                let res = await axios.delete(`admin/campaigns/${c.id}`, {
                    params: { delete_from_meta: deleteFromMeta ? 1 : 0 },
                });
                let d = res.data?.data || {};
                if (res.data?.status === false || d.ok === false) {
                    const goAdminOnly = deleteFromMeta
                        ? await this.handleDeleteFailure('campaign', d.message || res.data?.message || 'Could not delete campaign')
                        : false;
                    if (!goAdminOnly) return;
                    res = await axios.delete(`admin/campaigns/${c.id}`, {
                        params: { delete_from_meta: 0 },
                    });
                    d = res.data?.data || {};
                    if (res.data?.status === false || d.ok === false) {
                        await this.showNotice({
                            type: 'error',
                            variant: 'meta',
                            title: 'Delete failed',
                            message: d.message || res.data?.message || 'Could not delete campaign',
                        });
                        return;
                    }
                }
                await this.loadCampaigns();
                alertService.success(d.message || res.data?.message || 'Deleted');
            } catch (e) {
                const d = e.response?.data?.data || {};
                const text = d.message || e.response?.data?.message || e.message;
                const goAdminOnly = deleteFromMeta
                    ? await this.handleDeleteFailure('campaign', text)
                    : false;
                if (!goAdminOnly) return;
                try {
                    const res = await axios.delete(`admin/campaigns/${c.id}`, {
                        params: { delete_from_meta: 0 },
                    });
                    const data = res.data?.data || {};
                    if (res.data?.status === false || data.ok === false) {
                        await this.showNotice({
                            type: 'error',
                            variant: 'meta',
                            title: 'Delete failed',
                            message: data.message || res.data?.message || 'Could not delete campaign',
                        });
                        return;
                    }
                    await this.loadCampaigns();
                    alertService.success(data.message || res.data?.message || 'Deleted');
                } catch (fallbackError) {
                    const fd = fallbackError.response?.data?.data || {};
                    await this.showNotice({
                        type: 'error',
                        variant: 'meta',
                        title: 'Delete failed',
                        message: fd.message || fallbackError.response?.data?.message || fallbackError.message,
                    });
                }
            } finally {
                this.loading.isActive = false;
            }
        },
        async destroyAdset(c, a) {
            const ok = await this.showConfirm(
                `Delete ad set “${a.product_name || a.name}” from admin?`,
                'Delete ad set',
                { confirmLabel: 'Delete', cancelLabel: 'Cancel' }
            );
            if (!ok) return;

            let deleteFromMeta = false;
            if (a.external_adset_id || a.external_ad_id) {
                deleteFromMeta = await this.askDeleteFromMeta('ad set');
            }

            this.loading.isActive = true;
            try {
                let res = await axios.delete(`admin/campaigns/${c.id}/adsets/${a.id}`, {
                    params: { delete_from_meta: deleteFromMeta ? 1 : 0 },
                });
                let d = res.data?.data || {};
                if (res.data?.status === false || d.ok === false) {
                    const goAdminOnly = deleteFromMeta
                        ? await this.handleDeleteFailure('ad set', d.message || res.data?.message || 'Could not delete ad set')
                        : false;
                    if (!goAdminOnly) return;
                    res = await axios.delete(`admin/campaigns/${c.id}/adsets/${a.id}`, {
                        params: { delete_from_meta: 0 },
                    });
                    d = res.data?.data || {};
                    if (res.data?.status === false || d.ok === false) {
                        await this.showNotice({
                            type: 'error',
                            variant: 'meta',
                            title: 'Delete failed',
                            message: d.message || res.data?.message || 'Could not delete ad set',
                        });
                        return;
                    }
                }
                await this.loadCampaigns();
                if (this.plannerOpen && this.plannerCampaign?.id === c.id) {
                    this.plannerCampaign = (this.campaigns || []).find((x) => x.id === c.id) || null;
                }
                alertService.success(d.message || res.data?.message || 'Ad set deleted');
            } catch (e) {
                const d = e.response?.data?.data || {};
                const text = d.message || e.response?.data?.message || e.message;
                const goAdminOnly = deleteFromMeta
                    ? await this.handleDeleteFailure('ad set', text)
                    : false;
                if (!goAdminOnly) return;
                try {
                    const res = await axios.delete(`admin/campaigns/${c.id}/adsets/${a.id}`, {
                        params: { delete_from_meta: 0 },
                    });
                    const data = res.data?.data || {};
                    if (res.data?.status === false || data.ok === false) {
                        await this.showNotice({
                            type: 'error',
                            variant: 'meta',
                            title: 'Delete failed',
                            message: data.message || res.data?.message || 'Could not delete ad set',
                        });
                        return;
                    }
                    await this.loadCampaigns();
                    if (this.plannerOpen && this.plannerCampaign?.id === c.id) {
                        this.plannerCampaign = (this.campaigns || []).find((x) => x.id === c.id) || null;
                    }
                    alertService.success(data.message || res.data?.message || 'Ad set deleted');
                } catch (fallbackError) {
                    const fd = fallbackError.response?.data?.data || {};
                    await this.showNotice({
                        type: 'error',
                        variant: 'meta',
                        title: 'Delete failed',
                        message: fd.message || fallbackError.response?.data?.message || fallbackError.message,
                    });
                }
            } finally {
                this.loading.isActive = false;
            }
        },
        openSpend(c) {
            this.spendCampaign = c;
            this.spendForm = {
                spend_date: new Date().toISOString().slice(0, 10),
                spend: '',
                impressions: '',
                clicks: '',
            };
            this.spendOpen = true;
        },
        async saveSpend() {
            try {
                await axios.post(`admin/campaigns/${this.spendCampaign.id}/spends`, this.spendForm);
                this.spendOpen = false;
                alertService.successFlip(1, 'Spend');
                this.loadCampaigns();
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            }
        },
        async enqueueRecovery() {
            try {
                const res = await axios.post('admin/campaigns/recovery/enqueue');
                alertService.success(res.data?.data?.message || 'Enqueued');
                this.loadRecovery();
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            }
        },
        async processRecovery() {
            try {
                const res = await axios.post('admin/campaigns/recovery/process');
                const d = res.data?.data || {};
                alertService.success(`Sent ${d.sent || 0}, failed ${d.failed || 0}`);
                this.loadRecovery();
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            }
        },
        async exportAudience() {
            try {
                const res = await axios.get('admin/campaigns/audiences/export', {
                    params: { segment: this.audienceSegment },
                    responseType: 'blob',
                });
                const blob = new Blob([res.data], { type: 'text/csv' });
                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = `meta-audience-${this.audienceSegment}.csv`;
                link.click();
                URL.revokeObjectURL(link.href);
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            }
        },
        async syncAudience() {
            try {
                const res = await axios.post('admin/campaigns/audiences/sync', { segment: this.audienceSegment });
                const d = res.data?.data || {};
                if (d.synced) alertService.success(d.message);
                else alertService.error(d.message || 'Sync failed');
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            }
        },
        async createLookalike() {
            const ok = await this.showConfirm(
                `Create a 1% Pakistan lookalike from segment “${this.audienceSegment}”?\nThis first syncs a Custom Audience, then calls Meta Lookalike API.`,
                'Create lookalike',
                { variant: 'meta', confirmLabel: 'Create on Meta' }
            );
            if (!ok) return;
            this.loading.isActive = true;
            try {
                const res = await axios.post('admin/campaigns/audiences/lookalike', {
                    segment: this.audienceSegment,
                    ratio: 0.01,
                    country: 'PK',
                });
                const d = res.data?.data || {};
                if (res.data?.status || d.ok) {
                    alertService.success(d.message || 'Lookalike created');
                } else {
                    alertService.error(d.message || res.data?.message || 'Lookalike failed');
                }
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async pushToMeta(c) {
            if (c.external_campaign_id) {
                const go = await this.showConfirm(
                    'This campaign is already linked on Meta.\nOpen Plan / Push Ads to review draft ad sets and push them when ready.',
                    'Already linked',
                    { variant: 'meta', confirmLabel: 'Plan / Push Ads' }
                );
                if (go) await this.attachMetaAds(c);
                return;
            }
            if (!(await this.ensureMetaBillingReady())) return;
            const productCount = (c.products || []).length;
            const msg = productCount
                ? `Create a PAUSED Meta campaign for “${c.name}”.\n${productCount} draft ad set(s) will be prepared locally — they are NOT pushed yet.\nOpen Plan / Push Ads afterwards to review images/budget and push.`
                : `Create a PAUSED Meta campaign for “${c.name}”.\nLink products, then open Plan / Push Ads to build and push ad sets.`;
            if (!(await this.showConfirm(msg, 'Push campaign only', { variant: 'meta', confirmLabel: 'Create on Meta' }))) return;

            this.pushProgress = {
                open: true,
                phase: 'pushing',
                title: 'Creating Meta campaign…',
                total: 1,
                done: 0,
                ok: 0,
                failed: 0,
                current: 'Creating campaign shell + draft ad sets…',
                errors: [],
                adsManagerUrl: '',
                closePlannerOnDone: false,
            };

            try {
                const res = await axios.post(
                    `admin/campaigns/${c.id}/push-meta`,
                    { shell_only: 1 },
                    { timeout: 120000 }
                );
                const d = res.data?.data || {};
                await this.loadCampaigns();
                const fresh = (this.campaigns || []).find((x) => x.id === c.id) || c;

                if (!d.ok) {
                    this.pushProgress.failed = 1;
                    this.pushProgress.done = 1;
                    this.pushProgress.errors.push(d.message || res.data?.message || 'Campaign create failed');
                    this.pushProgress.phase = 'done';
                    this.pushProgress.current = '';
                    return;
                }

                if (d.ads_manager_url) this.pushProgress.adsManagerUrl = d.ads_manager_url;
                this.pushProgress.ok = 1;
                this.pushProgress.done = 1;
                this.pushProgress.phase = 'done';
                this.pushProgress.title = 'Campaign created';
                this.pushProgress.current = '';
                const drafts = Number(d.draft_adsets || this.draftAdsetCount(fresh) || 0);
                this.pushProgress.errors = drafts > 0
                    ? [`${drafts} draft ad set(s) ready — open Plan / Push Ads to review and push.`]
                    : ['No draft ad sets yet — link products, then Plan / Push Ads.'];

                // Offer planner after Done is closed via a follow-up confirm
                this.pushProgress._openPlannerCampaign = fresh;
            } catch (e) {
                const d = e.response?.data?.data || {};
                this.pushProgress.failed = 1;
                this.pushProgress.done = 1;
                this.pushProgress.errors.push(d.message || e.response?.data?.message || e.message || 'Push failed');
                this.pushProgress.phase = 'done';
                this.pushProgress.current = '';
            }
        },
        activeAdsetCount(c) {
            return (c.adsets || []).filter((a) => {
                if (!a.external_adset_id) return false;
                const eff = String(a.meta_effective_status || a.status || '').toUpperCase();
                return eff === 'ACTIVE';
            }).length;
        },
        draftAdsetCount(c) {
            return (c.adsets || []).filter((a) => a.is_draft || !a.external_adset_id).length;
        },
        pushedAdsetCount(c) {
            return (c.adsets || []).filter((a) => !!a.external_adset_id).length;
        },
        pushedAdsets(c) {
            return (c.adsets || []).filter((a) => !!a.external_adset_id);
        },
        visibleMetaAds(ads) {
            const dead = ['DELETED', 'ARCHIVED'];
            return (ads || []).filter((ad) => {
                if (!ad || ad.on_meta === false) return false;
                const status = String(ad.status || '').toUpperCase();
                const eff = String(ad.effective_status || status).toUpperCase();
                return !dead.includes(status) && !dead.includes(eff);
            });
        },
        adsOnMetaCount(c) {
            return (c.adsets || []).reduce((sum, a) => {
                // Prefer live filtered list so stale deleted snapshots don't inflate the count.
                return sum + this.visibleMetaAds(a.meta_ads).length;
            }, 0);
        },
        adsRunningCount(c) {
            return (c.adsets || []).reduce((sum, a) => {
                return sum + this.visibleMetaAds(a.meta_ads).filter((ad) => {
                    const eff = String(ad.effective_status || ad.status || '').toUpperCase();
                    return eff === 'ACTIVE';
                }).length;
            }, 0);
        },
        shortMetaId(id) {
            const s = String(id || '');
            return s.length > 8 ? s.slice(-8) : s;
        },
        metaAdIsActive(ad) {
            const configured = String(ad?.status || '').toUpperCase();
            if (configured === 'ACTIVE') return true;
            if (configured === 'PAUSED') return false;
            return String(ad?.effective_status || '').toUpperCase() === 'ACTIVE';
        },
        metaAdLiveLabel(ad) {
            if (ad?.on_meta === false) return 'Missing on Meta';
            const eff = String(ad?.effective_status || ad?.status || '').toUpperCase();
            if (eff === 'DELETED' || eff === 'ARCHIVED') return 'Deleted on Meta';
            if (eff === 'ACTIVE') return 'Live';
            if (eff === 'PAUSED') return 'Paused';
            if (eff === 'CAMPAIGN_PAUSED' || eff === 'ADSET_PAUSED') return 'Paused by parent';
            if (eff === 'PENDING_REVIEW' || eff === 'IN_PROCESS') return 'In review';
            if (eff === 'DISAPPROVED') return 'Disapproved';
            if (eff === 'WITH_ISSUES') return 'With issues';
            return eff || 'Unknown';
        },
        metaAdLiveClass(ad) {
            const label = this.metaAdLiveLabel(ad).toLowerCase();
            if (label.includes('live')) return 'is-live';
            if (label.includes('missing') || label.includes('disapproved') || label.includes('issues')) return 'is-bad';
            if (label.includes('review')) return 'is-warn';
            return 'is-paused';
        },
        adsetAdsKey(campaignId, adsetId) {
            return String(campaignId) + ':' + String(adsetId);
        },
        isAdsetAdsExpanded(campaignId, adsetId) {
            return !!this.expandedAdsetAds[this.adsetAdsKey(campaignId, adsetId)];
        },
        toggleAdsetAdsExpand(campaignId, adsetId) {
            const key = this.adsetAdsKey(campaignId, adsetId);
            this.expandedAdsetAds = {
                ...this.expandedAdsetAds,
                [key]: !this.expandedAdsetAds[key],
            };
        },
        browseReset() {
            this.browseLevel = 'campaigns';
            this.browseCampaignId = null;
            this.browseAdsetId = null;
        },
        browseBack() {
            if (this.browseLevel === 'ads') {
                this.browseLevel = 'adsets';
                this.browseAdsetId = null;
                return;
            }
            this.browseReset();
        },
        openBrowseAdsets(c) {
            if (!c || !c.id) return;
            this.browseCampaignId = c.id;
            this.browseAdsetId = null;
            this.browseLevel = 'adsets';
        },
        openBrowseAdsetsFromOverview(row) {
            const c = (this.campaigns || []).find((x) => Number(x.id) === Number(row?.id));
            this.activeTab = 'campaigns';
            if (c) this.openBrowseAdsets(c);
            else this.browseReset();
        },
        openBrowseAds(c, a) {
            if (!c || !a) return;
            this.browseCampaignId = c.id;
            this.browseAdsetId = a.id;
            this.browseLevel = 'ads';
        },
        async setMetaAdStatus(c, adset, ad, status) {
            const next = String(status).toUpperCase() === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';
            if (next === 'ACTIVE') {
                const ok = await this.showConfirm(
                    `Enable Meta ad “${ad.name || ad.id}”?\nIt will deliver only if the campaign + ad set are also Active.`,
                    'Enable ad',
                    { variant: 'meta', confirmLabel: 'Enable' }
                );
                if (!ok) return;
                if (!(await this.ensureMetaBillingReady())) return;
            }
            this.loading.isActive = true;
            try {
                const res = await axios.post(
                    `admin/campaigns/${c.id}/adsets/${adset.id}/ads/${ad.id}/status`,
                    { status: next },
                    { timeout: 60000 }
                );
                const d = res.data?.data || {};
                if (d.ok) {
                    if (d.summary) this.applyCampaignLiveSummaries([d.summary]);
                    await this.loadCampaigns(true);
                    if (d.summary) this.applyCampaignLiveSummaries([d.summary]);
                    if (this.plannerOpen && this.plannerCampaign?.id === c.id) {
                        this.plannerCampaign = (this.campaigns || []).find((x) => x.id === c.id) || this.plannerCampaign;
                    }
                    alertService.success(d.message || (next === 'ACTIVE' ? 'Ad enabled' : 'Ad paused'));
                } else {
                    await this.showNotice({
                        type: 'error',
                        variant: 'meta',
                        title: d.billing_required ? 'Payment method required' : 'Ad update failed',
                        message: d.message || res.data?.message || 'Could not update ad',
                        primaryUrl: d.billing_required ? (d.billing_url || this.metaStatus.billingUrl || '') : '',
                        primaryLabel: 'Open Billing',
                    });
                }
            } catch (e) {
                const d = e.response?.data?.data || {};
                await this.showNotice({
                    type: 'error',
                    variant: 'meta',
                    title: d.billing_required ? 'Payment method required' : 'Ad update failed',
                    message: d.message || e.response?.data?.message || e.message,
                    primaryUrl: d.billing_required ? (d.billing_url || this.metaStatus.billingUrl || '') : '',
                    primaryLabel: 'Open Billing',
                });
            } finally {
                this.loading.isActive = false;
            }
        },
        async setCampaignStatus(c, status) {
            const next = String(status).toUpperCase() === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';
            if (next === 'ACTIVE') {
                const ok = await this.showConfirm(
                    `Enable campaign “${c.name}” on Meta?\nThis turns On the campaign, all ad sets, and all ads under it.`,
                    'Enable campaign',
                    { variant: 'meta', confirmLabel: 'Enable all' }
                );
                if (!ok) return;
                if (!(await this.ensureMetaBillingReady())) return;
            } else {
                const ok = await this.showConfirm(
                    `Pause campaign “${c.name}” on Meta?\nThis turns Off the campaign, all ad sets, and all ads under it.`,
                    'Pause campaign',
                    { variant: 'meta', confirmLabel: 'Pause all' }
                );
                if (!ok) return;
            }
            this.loading.isActive = true;
            try {
                const res = await axios.post(
                    `admin/campaigns/${c.id}/status`,
                    { status: next },
                    { timeout: 180000 }
                );
                const d = res.data?.data || {};
                if (d.ok) {
                    await this.loadCampaigns();
                    alertService.success(d.message || (next === 'ACTIVE' ? 'Campaign enabled' : 'Campaign paused'));
                } else {
                    await this.showNotice({
                        type: 'error',
                        variant: 'meta',
                        title: d.billing_required ? 'Payment method required' : 'Campaign update failed',
                        message: d.message || res.data?.message || 'Could not update campaign',
                        primaryUrl: d.billing_required ? (d.billing_url || this.metaStatus.billingUrl || '') : '',
                        primaryLabel: 'Open Billing',
                    });
                }
            } catch (e) {
                const d = e.response?.data?.data || {};
                await this.showNotice({
                    type: 'error',
                    variant: 'meta',
                    title: d.billing_required ? 'Payment method required' : 'Campaign update failed',
                    message: d.message || e.response?.data?.message || e.message,
                    primaryUrl: d.billing_required ? (d.billing_url || this.metaStatus.billingUrl || '') : '',
                    primaryLabel: 'Open Billing',
                });
            } finally {
                this.loading.isActive = false;
            }
        },
        async setAdsetStatus(c, adset, status) {
            const next = String(status).toUpperCase() === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';
            if (next === 'ACTIVE') {
                const ok = await this.showConfirm(
                    `Enable “${adset.product_name || adset.name}”.\nDaily budget ${this.formatMoney(adset.daily_budget)} (margin-safe).\nOther ACTIVE versions of this product will be paused automatically.`,
                    'Enable ad set',
                    { variant: 'meta', confirmLabel: 'Enable' }
                );
                if (!ok) return;
                if (!(await this.ensureMetaBillingReady())) return;
            }
            this.loading.isActive = true;
            try {
                const res = await axios.post(
                    `admin/campaigns/${c.id}/adsets/${adset.id}/status`,
                    { status: next },
                    { timeout: 60000 }
                );
                const d = res.data?.data || {};
                if (d.ok) {
                    await this.loadCampaigns();
                    if (this.plannerOpen && this.plannerCampaign?.id === c.id) {
                        this.plannerCampaign = (this.campaigns || []).find((x) => x.id === c.id) || this.plannerCampaign;
                    }
                    alertService.success(d.message || (next === 'ACTIVE' ? 'Ad set enabled' : 'Ad set paused'));
                } else {
                    await this.showNotice({
                        type: 'error',
                        variant: 'meta',
                        title: d.billing_required ? 'Payment method required' : 'Ad set update failed',
                        message: d.message || res.data?.message || 'Could not update ad set',
                        primaryUrl: d.billing_required ? (d.billing_url || this.metaStatus.billingUrl || '') : '',
                        primaryLabel: 'Open Billing',
                    });
                }
            } catch (e) {
                const d = e.response?.data?.data || {};
                await this.showNotice({
                    type: 'error',
                    variant: 'meta',
                    title: d.billing_required ? 'Payment method required' : 'Ad set update failed',
                    message: d.message || e.response?.data?.message || e.message,
                    primaryUrl: d.billing_required ? (d.billing_url || this.metaStatus.billingUrl || '') : '',
                    primaryLabel: 'Open Billing',
                });
            } finally {
                this.loading.isActive = false;
            }
        },
        async syncAdsets(c) {
            this.loading.isActive = true;
            try {
                const res = await axios.post(`admin/campaigns/${c.id}/sync-adsets`, null, { timeout: 60000 });
                const d = res.data?.data || {};
                if (d.ok) {
                    if (d.summary) {
                        this.applyCampaignLiveSummaries([d.summary]);
                    }
                    await this.loadCampaigns(true);
                    if (d.summary) {
                        this.applyCampaignLiveSummaries([d.summary]);
                    }
                    if (this.plannerOpen && this.plannerCampaign?.id === c.id) {
                        this.plannerCampaign = (this.campaigns || []).find((x) => x.id === c.id) || this.plannerCampaign;
                    }
                    alertService.success(d.message || 'Ad sets synced');
                } else {
                    alertService.error(d.message || res.data?.message || 'Sync failed');
                }
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async attachMetaAds(c, options = {}) {
            const productCount = (c.products || []).length;
            if (!productCount) {
                await this.showNotice({
                    type: 'error',
                    variant: 'meta',
                    title: 'Products required',
                    message: 'Link products on this campaign first, then Save, then Push Ads.',
                });
                return;
            }
            await this.openPlanner(c, options);
        },
        async openAdsetEditor(c, a) {
            if (!c || !a) return;
            await this.attachMetaAds(c, { adsetId: a.id, autoEdit: true });
        },
        async openAdEditor(c, a, ad) {
            if (!c || !a || !ad) return;
            await this.attachMetaAds(c, { adsetId: a.id, adId: ad.id, autoEdit: false });
        },
        clearPlannerFocus() {
            this.plannerFocusAdsetId = null;
            this.plannerFocusAdId = null;
            this.plannerEditId = null;
            this.plannerAdsForceHidden = {};
        },
        plannerBack() {
            if (this.plannerFocusAdId) {
                this.plannerFocusAdId = null;
                return;
            }
            if (this.plannerFocusAdsetId) {
                this.clearPlannerFocus();
                this.closePlanner();
                return;
            }
            this.closePlanner();
        },
        focusPlannerAd(a, ad) {
            if (!a || !ad) return;
            this.plannerFocusAdsetId = a.id;
            this.plannerFocusAdId = ad.id;
            this.plannerAdsForceHidden = {};
        },
        plannerVisibleAds(a) {
            const ads = this.visibleMetaAds(a?.meta_ads);
            if (!this.plannerFocusAdId) return ads;
            return ads.filter((ad) => String(ad.id) === String(this.plannerFocusAdId));
        },
        plannerAdsPanelOpen(a) {
            if (!a) return false;
            if (this.plannerFocusAdId && Number(a.id) === Number(this.plannerFocusAdsetId)) return true;
            if (this.plannerAdsForceHidden[a.id]) return false;
            if (this.plannerFocusAdsetId && Number(a.id) === Number(this.plannerFocusAdsetId)) return true;
            return this.isAdsetAdsExpanded(this.plannerCampaign?.id, a.id);
        },
        togglePlannerAdsPanel(a) {
            if (!a || !this.plannerCampaign) return;
            if (this.plannerFocusAdsetId && Number(a.id) === Number(this.plannerFocusAdsetId) && !this.plannerFocusAdId) {
                const hidden = !!this.plannerAdsForceHidden[a.id];
                this.plannerAdsForceHidden = {
                    ...this.plannerAdsForceHidden,
                    [a.id]: !hidden,
                };
                return;
            }
            this.toggleAdsetAdsExpand(this.plannerCampaign.id, a.id);
        },
        closePlanner() {
            this.plannerOpen = false;
            this.plannerCampaign = null;
            this.plannerEditId = null;
            this.plannerFocusAdsetId = null;
            this.plannerFocusAdId = null;
            this.plannerAdsForceHidden = {};
            this.$nextTick(() => this.scrollWorkspaceToTop());
        },
        /** Jump viewport to hub/planner top (window + common admin scroll parents). */
        scrollWorkspaceToTop() {
            const jump = (el) => {
                if (!el) return;
                try {
                    if (typeof el.scrollTo === 'function') {
                        el.scrollTo({ top: 0, left: 0, behavior: 'auto' });
                    } else {
                        el.scrollTop = 0;
                    }
                } catch (_) { /* ignore */ }
            };
            jump(window);
            jump(document.documentElement);
            jump(document.body);
            // Admin layouts often scroll an inner main pane, not the window.
            const selectors = [
                '.db-main',
                '.db-content',
                '.main-content',
                '#main-content',
                '.content-wrapper',
                '.app-content',
                'main',
                '[data-scroll-container]',
            ];
            for (const sel of selectors) {
                document.querySelectorAll(sel).forEach((node) => {
                    const style = window.getComputedStyle(node);
                    const oy = style.overflowY;
                    if (oy === 'auto' || oy === 'scroll' || node.scrollTop > 0) {
                        jump(node);
                    }
                });
            }
            const anchor = this.$refs.plannerSection
                || this.$refs.campaignHubHero
                || this.$refs.campaignHubRoot;
            if (anchor && typeof anchor.scrollIntoView === 'function') {
                try {
                    anchor.scrollIntoView({ block: 'start', inline: 'nearest', behavior: 'auto' });
                } catch (_) { /* ignore */ }
            }
        },
        scheduleScrollWorkspaceToTop() {
            this.scrollWorkspaceToTop();
            this.$nextTick(() => {
                this.scrollWorkspaceToTop();
                requestAnimationFrame(() => {
                    this.scrollWorkspaceToTop();
                    setTimeout(() => this.scrollWorkspaceToTop(), 50);
                    setTimeout(() => this.scrollWorkspaceToTop(), 200);
                });
            });
        },
        async openPlanner(c, options = {}) {
            const focusAdsetId = options.adsetId || null;
            const focusAdId = options.adId || null;
            const autoEdit = options.autoEdit !== false && !!focusAdsetId && !focusAdId
                ? true
                : !!options.autoEdit;
            this.editorOpen = false;
            this.plannerFocusAdsetId = focusAdsetId;
            this.plannerFocusAdId = focusAdId;
            this.plannerAdsForceHidden = {};
            // Leave list scroll behind immediately so planner never opens mid-page.
            this.scrollWorkspaceToTop();
            this.loading.isActive = true;
            try {
                const res = await axios.post(`admin/campaigns/${c.id}/plan-adsets`, { reset: false });
                const d = res.data?.data || {};
                if (!d.ok && !res.data?.status) {
                    alertService.error(d.message || res.data?.message || 'Could not plan ad sets');
                    return;
                }
                await this.loadCampaigns(true);
                const fresh = (this.campaigns || []).find((x) => x.id === c.id) || c;
                this.plannerCampaign = fresh;
                this.plannerOpen = true;
                this.loading.isActive = false;
                this.scheduleScrollWorkspaceToTop();
                if (focusAdsetId) {
                    const focused = (fresh.adsets || []).find((x) => Number(x.id) === Number(focusAdsetId));
                    if (focused) {
                        if (autoEdit) {
                            this.$nextTick(() => this.togglePlannerEdit(focused, { keepFocus: true }));
                        }
                        if (focusAdId || focused.external_adset_id) {
                            const key = this.adsetAdsKey(fresh.id, focused.id);
                            this.expandedAdsetAds = { ...this.expandedAdsetAds, [key]: true };
                        }
                    }
                }
                if (d.message && !focusAdsetId) alertService.success(d.message);
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
                if (this.plannerOpen) {
                    this.scheduleScrollWorkspaceToTop();
                }
            }
        },
        async rebuildPlanner(reset) {
            if (!this.plannerCampaign) return;
            if (reset) {
                const ok = await this.showConfirm(
                    'Rebuild draft ad sets as 1 product = 1 ad set?\nUnpushed drafts will be replaced. Ad sets already on Meta stay.',
                    'Reset plan',
                    { variant: 'meta', confirmLabel: 'Reset 1:1' }
                );
                if (!ok) return;
            }
            this.loading.isActive = true;
            try {
                const res = await axios.post(`admin/campaigns/${this.plannerCampaign.id}/plan-adsets`, { reset: !!reset });
                const d = res.data?.data || {};
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id) || this.plannerCampaign;
                alertService.success(d.message || 'Plan updated');
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        adsetHasVideo(a) {
            return (a?.products || []).some((p) => p.has_video || (Array.isArray(p.videos) && p.videos.length));
        },
        suggestedPlacementsForAdset(a) {
            return this.adsetHasVideo(a) ? [...VIDEO_PLACEMENTS] : [...IMAGE_PLACEMENTS];
        },
        normalizeFormat(value) {
            const f = String(value || 'multi').toLowerCase();
            if (f === 'carousel') return 'carousel';
            if (f === 'one') return 'one';
            // legacy "single" = many pics many ads
            return 'multi';
        },
        placementSummary(a) {
            const raw = Array.isArray(a?.targeting?.placements) && a.targeting.placements.length
                ? a.targeting.placements
                : this.suggestedPlacementsForAdset(a);
            if (raw.includes('automatic')) {
                return 'Placements: Automatic';
            }
            const labels = raw.map((k) => PLACEMENT_SHORT[k] || k);
            return `Placements: ${labels.join(', ')}`;
        },
        ctaSummary(a) {
            const key = String(a?.targeting?.call_to_action || 'ORDER_NOW').toUpperCase();
            const opt = CTA_OPTIONS.find((x) => x.key === key);
            return opt ? opt.label : key.replace(/_/g, ' ');
        },
        isCarouselFormat(a) {
            return this.normalizeFormat(a?.targeting?.creative_format) === 'carousel';
        },
        formatSummary(a) {
            const f = this.normalizeFormat(a?.targeting?.creative_format);
            if (f === 'carousel') return 'Format: Carousel';
            if (f === 'one') return 'Format: One picture';
            return 'Format: Many ads';
        },
        creativeImagesLabel(a) {
            const f = this.normalizeFormat(a?.targeting?.creative_format);
            if (f === 'carousel') {
                return 'Ad images — select 2+ (drag to order carousel cards)';
            }
            if (f === 'one') {
                return 'Ad images — select 1 (one picture → one ad per product)';
            }
            return 'Ad images — select 1+ (drag selected to set ad order)';
        },
        /** Gallery items with selected creatives first, in saved Meta order. */
        orderedProductImageItems(adset, product) {
            const items = this.productImageItems(product);
            const order = this.effectiveImageIds(adset, product.id);
            if (!order.length) return items;
            const byId = new Map(
                items
                    .filter((img) => Number(img.id) > 0)
                    .map((img) => [Number(img.id), img])
            );
            const selected = [];
            const used = new Set();
            for (const id of order) {
                const img = byId.get(Number(id));
                if (img && !used.has(Number(id))) {
                    selected.push(img);
                    used.add(Number(id));
                }
            }
            const rest = items.filter((img) => !used.has(Number(img.id)));
            return [...selected, ...rest];
        },
        creativeImageOrder(adset, productId, mediaId) {
            if (typeof mediaId === 'string' && String(mediaId).startsWith('url-')) return 0;
            const idx = this.effectiveImageIds(adset, productId).indexOf(Number(mediaId));
            return idx >= 0 ? idx + 1 : 0;
        },
        creativeImageDragTitle(adset, productId, mediaId) {
            const ord = this.creativeImageOrder(adset, productId, mediaId);
            if (ord) {
                return `Selected #${ord} — drag to change Meta order`;
            }
            return 'Select for Meta';
        },
        isCreativeDragSource(adsetId, productId, mediaId) {
            const d = this.creativeDrag;
            return !!(
                d
                && Number(d.adsetId) === Number(adsetId)
                && Number(d.productId) === Number(productId)
                && Number(d.mediaId) === Number(mediaId)
            );
        },
        isCreativeDropTarget(adsetId, productId, mediaId) {
            const d = this.creativeDrag;
            return !!(
                d
                && d.overMediaId != null
                && Number(d.adsetId) === Number(adsetId)
                && Number(d.productId) === Number(productId)
                && Number(d.overMediaId) === Number(mediaId)
                && Number(d.mediaId) !== Number(mediaId)
            );
        },
        onCreativeImageClick(adset, productId, mediaId) {
            if (this.creativeDragMoved) {
                this.creativeDragMoved = false;
                return;
            }
            this.toggleCreativeImage(adset, productId, mediaId);
        },
        onCreativeDragStart(event, adset, productId, mediaId) {
            if (!this.isCreativeImageSelected(adset, productId, mediaId)) {
                event.preventDefault();
                return;
            }
            this.creativeDragMoved = false;
            this.creativeDrag = {
                adsetId: adset.id,
                productId,
                mediaId: Number(mediaId),
                overMediaId: null,
            };
            try {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(mediaId));
            } catch (_) { /* IE / restricted */ }
        },
        onCreativeDragEnter(event, adset, productId, mediaId) {
            if (!this.creativeDrag) return;
            if (Number(this.creativeDrag.adsetId) !== Number(adset.id)) return;
            if (Number(this.creativeDrag.productId) !== Number(productId)) return;
            if (!this.isCreativeImageSelected(adset, productId, mediaId)) return;
            this.creativeDrag = {
                ...this.creativeDrag,
                overMediaId: Number(mediaId),
            };
        },
        onCreativeDragOver(event, adset, productId, mediaId) {
            if (!this.creativeDrag) return;
            if (!this.isCreativeImageSelected(adset, productId, mediaId)) return;
            event.dataTransfer.dropEffect = 'move';
        },
        async onCreativeDrop(event, adset, productId, mediaId) {
            const drag = this.creativeDrag;
            this.onCreativeDragEnd();
            if (!drag) return;
            if (Number(drag.adsetId) !== Number(adset.id)) return;
            if (Number(drag.productId) !== Number(productId)) return;
            const fromId = Number(drag.mediaId);
            const toId = Number(mediaId);
            if (!fromId || !toId || fromId === toId) return;
            if (!this.isCreativeImageSelected(adset, productId, toId)) return;

            const current = [...this.effectiveImageIds(adset, productId)];
            const fromIdx = current.indexOf(fromId);
            const toIdx = current.indexOf(toId);
            if (fromIdx < 0 || toIdx < 0 || fromIdx === toIdx) return;

            current.splice(fromIdx, 1);
            current.splice(toIdx, 0, fromId);
            this.creativeDragMoved = true;

            const creativeMap = {
                ...this.creativeIdMap(adset.targeting && adset.targeting.creative_media_ids),
                [String(productId)]: current,
            };
            await this.persistAdsetCreatives(adset, {
                ...(adset.targeting || {}),
                creative_media_ids: creativeMap,
            });
        },
        onCreativeDragEnd() {
            this.creativeDrag = null;
        },
        creativeCountHint(a, productId) {
            const n = this.selectedCreativeCount(a, productId) || 1;
            const f = this.normalizeFormat(a?.targeting?.creative_format);
            if (f === 'carousel') {
                return `${n} carousel card${n === 1 ? '' : 's'}`;
            }
            if (f === 'one') {
                return '1 Meta ad (one picture)';
            }
            return `${n} Meta ad${n === 1 ? '' : 's'} (1 per image)`;
        },
        setPlacementAutomatic(on) {
            this.plannerEditForm.placement_automatic = !!on;
            this.plannerEditForm.placements_manual = !on;
            if (on) {
                this.plannerEditForm.placements = [...DEFAULT_PLACEMENTS];
            } else if (!this.plannerEditForm.placements?.length) {
                const a = (this.plannerAdsets || []).find((x) => x.id === this.plannerEditId);
                this.plannerEditForm.placements = a
                    ? this.suggestedPlacementsForAdset(a)
                    : [...DEFAULT_PLACEMENTS];
            }
        },
        togglePlannerEdit(a, options = {}) {
            if (this.plannerEditId === a.id) {
                this.plannerEditId = null;
                return;
            }
            // Opening edit focuses this ad set so other sets disappear (Ads Manager style).
            this.plannerFocusAdsetId = a.id;
            this.plannerFocusAdId = null;
            this.plannerAdsForceHidden = {};
            const t = a.targeting || {};
            const genders = t.genders || [];
            const suggested = this.suggestedPlacementsForAdset(a);
            const raw = Array.isArray(t.placements) && t.placements.length ? t.placements : suggested;
            const automatic = raw.includes('automatic');
            const cta = String(t.call_to_action || 'ORDER_NOW').toUpperCase();
            const tplId = String(t.copy_template_id || 'cod_order').toLowerCase();
            const tpl = AD_COPY_TEMPLATES.find((x) => x.id === tplId) || AD_COPY_TEMPLATES[0];
            const bidRaw = String(t.bid_strategy || 'cost_cap').toLowerCase().replace(/[-\s]/g, '_');
            const bidStrategy = ['lowest_cost', 'lowest_cost_without_cap', 'highest_volume'].includes(bidRaw)
                ? 'lowest_cost'
                : 'cost_cap';
            const costGoal = t.cost_per_result_goal != null && Number(t.cost_per_result_goal) > 0
                ? Number(t.cost_per_result_goal)
                : (Number(a.max_cpa) > 0 ? Math.round(Number(a.max_cpa)) : null);
            this.plannerEditForm = {
                name: a.name || '',
                landing_path: this.adsetLandingPath(a),
                daily_budget: Math.max(300, Number(a.daily_budget) || 300),
                bid_strategy: bidStrategy,
                cost_per_result_goal: costGoal,
                age_min: Number(t.age_min) || 18,
                age_max: Number(t.preferred_age_max || t.age_max) || 65,
                gender: genders[0] ? String(genders[0]) : 'all',
                country: t.geo_locations?.countries?.[0] || 'PK',
                placement_automatic: automatic,
                placements: automatic
                    ? [...suggested]
                    : raw.filter((k) => k !== 'automatic'),
                placements_manual: !!t.placements_manual,
                call_to_action: CTA_OPTIONS.some((x) => x.key === cta) ? cta : 'ORDER_NOW',
                creative_format: this.normalizeFormat(t.creative_format),
                copy_template_id: tpl.id,
                primary_text: t.primary_text != null && String(t.primary_text).trim() !== ''
                    ? String(t.primary_text)
                    : (tpl.primary_text || ''),
                headline: t.headline != null && String(t.headline).trim() !== ''
                    ? String(t.headline)
                    : (tpl.headline || ''),
                link_description: t.link_description != null && String(t.link_description).trim() !== ''
                    ? String(t.link_description)
                    : (tpl.link_description || ''),
            };
            this.plannerEditId = a.id;
        },
        applyPlacementPreset(presetId) {
            const preset = PLACEMENT_PRESETS.find((p) => p.id === presetId);
            if (!preset) return;
            this.plannerEditForm.placement_automatic = false;
            this.plannerEditForm.placements = [...preset.keys];
            this.plannerEditForm.placements_manual = true;
        },
        bidSummary(a) {
            const t = a?.targeting || {};
            const raw = String(t.bid_strategy || 'cost_cap').toLowerCase();
            if (raw.includes('lowest')) return 'Bid: Lowest cost';
            const goal = Number(t.cost_per_result_goal || a?.max_cpa || 0);
            if (goal > 0) return `Cost/result ${this.formatMoney(goal)}`;
            return 'Bid: Cost cap';
        },
        async syncAdsetDelivery(a) {
            if (!this.plannerCampaign?.id || !a?.id || !a.external_adset_id) return;
            this.loading.isActive = true;
            try {
                const res = await axios.post(
                    `admin/campaigns/${this.plannerCampaign.id}/adsets/${a.id}/sync-delivery`
                );
                const d = res.data?.data || res.data || {};
                if (res.data?.status === false || d.ok === false) {
                    alertService.error(res.data?.message || d.message || 'Meta delivery sync failed');
                    return;
                }
                alertService.success(res.data?.message || d.message || 'Delivery applied on Meta');
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
            } catch (e) {
                alertService.error(e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        applyCopyTemplateToForm() {
            const tpl = this.selectedCopyTemplate;
            if (!tpl) return;
            if (tpl.id === 'custom') {
                return;
            }
            this.plannerEditForm.primary_text = tpl.primary_text || '';
            this.plannerEditForm.headline = tpl.headline || '';
            this.plannerEditForm.link_description = tpl.link_description || '';
        },
        defaultProductLandingPath(product) {
            if (!product) return '/';
            const slug = String(product.slug || '').trim();
            if (slug) return `/product/${slug.replace(/^\/+/, '')}`;
            const url = String(product.url || '').trim();
            if (url) {
                try {
                    return new URL(url, window.location.origin).pathname || '/';
                } catch (e) {
                    /* ignore */
                }
            }
            return '/';
        },
        isHomepageLandingPath(path) {
            const raw = String(path || '').trim();
            return !raw || raw === '/';
        },
        adsetLandingPath(adset) {
            const override = String(adset?.targeting?.landing_path || '').trim();
            if (override && !this.isHomepageLandingPath(override)) {
                return override.startsWith('/') || /^https?:\/\//i.test(override)
                ? override
                : `/${override}`;
            }
            const products = adset?.products || [];
            if (products.length === 1) {
                return this.defaultProductLandingPath(products[0]);
            }
            const fromCampaign = (this.plannerCampaign?.products || []).find(
                (p) => p.id === (adset?.product_id || products[0]?.id)
            );
            return this.defaultProductLandingPath(fromCampaign || products[0]);
        },
        adsetProductLandingPath(adset, product) {
            const override = String(adset?.targeting?.landing_path || '').trim();
            if (
                override
                && !this.isHomepageLandingPath(override)
                && (adset?.products || []).length <= 1
            ) {
                return override.startsWith('/') || /^https?:\/\//i.test(override)
                    ? override
                    : `/${override}`;
            }
            const fromCampaign = (this.plannerCampaign?.products || []).find((p) => p.id === product?.id);
            return this.defaultProductLandingPath(fromCampaign || product);
        },
        landingPathPreviewUrl(path) {
            const raw = String(path || '/').trim() || '/';
            if (/^https?:\/\//i.test(raw)) return raw;
            const origin = (typeof window !== 'undefined' && window.location?.origin)
                ? window.location.origin
                : '';
            return `${origin}/${raw.replace(/^\/+/, '')}`;
        },
        productImageItems(p) {
            if (Array.isArray(p?.image_items) && p.image_items.length) {
                return p.image_items;
            }
            const fromCampaign = (this.plannerCampaign?.products || this.browseCampaign?.products || []).find(
                (x) => x.id === p.id
            );
            if (Array.isArray(fromCampaign?.image_items) && fromCampaign.image_items.length) {
                return fromCampaign.image_items;
            }
            const urls = fromCampaign?.images || p?.images || [];
            return (urls || []).map((url, i) => ({ id: `url-${p.id}-${i}`, url, _urlOnly: true }));
        },
        adsetThumbList(a) {
            if (!a) return [];
            if (Array.isArray(a.thumbs) && a.thumbs.length) {
                return a.thumbs.filter(Boolean).slice(0, 4);
            }
            if (a.thumb) return [a.thumb];
            const urls = [];
            for (const p of (a.products || [])) {
                const src = p.thumb || p.cover || null;
                if (src && !urls.includes(src)) urls.push(src);
                if (urls.length >= 4) break;
            }
            return urls;
        },
        adsetCreativeThumbList(a) {
            if (!a) return [];
            const urls = [];
            for (const p of (a.products || [])) {
                const videoIds = this.selectedCreativeVideoIds(a, p.id);
                for (const vid of this.productUploadableVideos(p)) {
                    if (!videoIds.includes(Number(vid.id))) continue;
                    const src = vid.thumbnail || p.thumb || p.cover;
                    if (src) urls.push(src);
                }
                const imageIds = this.effectiveImageIds(a, p.id);
                const items = this.productImageItems(p);
                for (const id of imageIds) {
                    const img = items.find((x) => Number(x.id) === Number(id) || String(x.id) === String(id));
                    if (img?.url) urls.push(img.url);
                }
                if (!imageIds.length && !videoIds.length && (p.thumb || p.cover)) {
                    urls.push(p.thumb || p.cover);
                }
            }
            return urls.filter(Boolean);
        },
        metaAdThumb(ad, adset, adIndex = 0) {
            const direct = String(ad?.thumbnail || ad?.thumbnail_url || ad?.image_url || '').trim();
            if (direct) return direct;
            const creatives = this.adsetCreativeThumbList(adset);
            if (creatives.length) {
                const idx = Number.isFinite(adIndex) && adIndex >= 0
                    ? adIndex
                    : this.visibleMetaAds(adset?.meta_ads).findIndex((x) => String(x.id) === String(ad?.id));
                if (idx >= 0 && creatives[idx]) return creatives[idx];
                if (creatives[0]) return creatives[0];
            }
            const thumbs = this.adsetThumbList(adset);
            return thumbs[0] || null;
        },
        productUploadableVideos(p) {
            const fromCampaign = (this.plannerCampaign?.products || []).find((x) => x.id === p.id);
            const list = Array.isArray(p?.videos) && p.videos.length
                ? p.videos
                : (fromCampaign?.videos || []);
            return (list || []).filter((v) => v && (v.uploadable || Number(v.video_provider) === 20));
        },
        /** Force { "productId": [id, ...] } object map for API/DB (never a bare array). */
        creativeIdMap(raw) {
            const out = {};
            if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return out;
            Object.keys(raw).forEach((k) => {
                const pid = String(Number(k) || k);
                if (!pid || pid === '0' || pid === 'NaN') return;
                const list = raw[k];
                out[pid] = Array.isArray(list)
                    ? list.map(Number).filter((n) => n > 0)
                    : [];
            });
            return out;
        },
        selectedCreativeIds(adset, productId) {
            const map = this.creativeIdMap(adset?.targeting?.creative_media_ids);
            const list = map[String(productId)] || map[String(Number(productId))] || [];
            return Array.isArray(list) ? list.map(Number).filter(Boolean) : [];
        },
        selectedCreativeVideoIds(adset, productId) {
            const map = this.creativeIdMap(adset?.targeting?.creative_video_ids);
            const list = map[String(productId)] || map[String(Number(productId))] || [];
            return Array.isArray(list) ? list.map(Number).filter(Boolean) : [];
        },
        /** Saved ids, or implied first gallery image when nothing saved yet for this product. */
        effectiveImageIds(adset, productId) {
            const saved = this.selectedCreativeIds(adset, productId);
            if (saved.length) return saved;
            // Only imply first image when no videos are selected either (default cover creative).
            if (this.selectedCreativeVideoIds(adset, productId).length) return [];
            const items = this.productImageItems(
                (adset.products || []).find((p) => p.id === productId) || { id: productId }
            );
            const firstId = Number(items[0]?.id) || 0;
            return firstId ? [firstId] : [];
        },
        isCreativeVideoSelected(adset, productId, videoId) {
            return this.selectedCreativeVideoIds(adset, productId).includes(Number(videoId));
        },
        selectedCreativeCount(adset, productId) {
            return this.selectedCreativeIds(adset, productId).length;
        },
        /** Effective selected image count for a product (default first image if none saved). */
        effectiveCreativeCount(adset, productId) {
            return this.effectiveImageIds(adset, productId).length;
        },
        totalSelectedCreativeCount(adset, overrideProductId = null, overrideIds = null) {
            const products = adset?.products || [];
            let total = 0;
            for (const p of products) {
                if (overrideProductId != null && Number(p.id) === Number(overrideProductId)) {
                    total += Array.isArray(overrideIds) ? overrideIds.length : 0;
                } else {
                    total += this.effectiveCreativeCount(adset, p.id);
                }
            }
            return total;
        },
        productHasAnyCreative(adset, productId, imageIds, videoIds) {
            const imgs = Array.isArray(imageIds) ? imageIds : this.effectiveImageIds(adset, productId);
            const vids = Array.isArray(videoIds) ? videoIds : this.selectedCreativeVideoIds(adset, productId);
            return imgs.length > 0 || vids.length > 0;
        },
        isCreativeImageSelected(adset, productId, mediaId) {
            if (typeof mediaId === 'string' && String(mediaId).startsWith('url-')) return false;
            return this.effectiveImageIds(adset, productId).includes(Number(mediaId));
        },
        applyTargetingToPlannerAdset(adsetId, targeting) {
            if (!this.plannerCampaign?.adsets || !adsetId || !targeting) return;
            const media = this.creativeIdMap(targeting.creative_media_ids);
            const videos = this.creativeIdMap(targeting.creative_video_ids);
            const patch = {
                ...targeting,
                creative_media_ids: media,
                creative_video_ids: videos,
            };
            const idx = this.plannerCampaign.adsets.findIndex((x) => Number(x.id) === Number(adsetId));
            if (idx >= 0) {
                const current = this.plannerCampaign.adsets[idx];
                this.plannerCampaign.adsets.splice(idx, 1, {
                    ...current,
                    targeting: { ...(current.targeting || {}), ...patch },
                });
            }
        },
        async persistAdsetCreatives(adset, targeting, extra = {}) {
            const adsetId = adset.id;
            const mediaMap = this.creativeIdMap(targeting.creative_media_ids);
            const videoMap = this.creativeIdMap(targeting.creative_video_ids);
            const payloadTargeting = {
                ...targeting,
                creative_media_ids: mediaMap,
                creative_video_ids: videoMap,
            };
            // Optimistic UI — keep picks visible during save.
            this.applyTargetingToPlannerAdset(adsetId, payloadTargeting);
            try {
                const res = await axios.post(
                    'admin/campaigns/' + this.plannerCampaign.id + '/adsets/' + adsetId,
                    {
                        targeting: payloadTargeting,
                        creative_media_ids: mediaMap,
                        creative_video_ids: videoMap,
                        ...extra,
                    }
                );
                const d = res.data?.data || {};
                if (!d.ok) {
                    alertService.error(d.message || 'Could not save creative selection');
                    await this.rebuildPlanner(false);
                    return false;
                }
                if (d.needs_meta_creative_refresh && adset.external_adset_id) {
                    alertService.success('Saved — click Update creatives on Meta to apply.');
                }
                // Silent reload so campaigns list stays fresh without wiping selection UX.
                await this.loadCampaigns(true);
                const fresh = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
                if (fresh) {
                    this.plannerCampaign = fresh;
                }
                // Local save maps win — list/API can briefly omit nested product-id keys.
                this.applyTargetingToPlannerAdset(adsetId, {
                    ...(d.adset?.targeting || payloadTargeting),
                    creative_media_ids: mediaMap,
                    creative_video_ids: videoMap,
                });
                return true;
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
                await this.rebuildPlanner(false);
                return false;
            }
        },
        async toggleCreativeVideo(adset, productId, videoId) {
            const id = Number(videoId);
            if (!id) return;
            const current = this.selectedCreativeVideoIds(adset, productId);
            const next = current.includes(id)
                ? current.filter((x) => x !== id)
                : [...current, id];
            const imageIds = this.effectiveImageIds(adset, productId);
            if (!this.productHasAnyCreative(adset, productId, imageIds, next)) {
                alertService.error('Kam az kam 1 picture YA 1 video selected honi chahiye.');
                return;
            }
            const videoMap = {
                ...this.creativeIdMap(adset.targeting && adset.targeting.creative_video_ids),
                [String(productId)]: next,
            };
            if (!next.length) {
                delete videoMap[String(productId)];
            }
            // Materialize implied first image so reload does not drop the only creative.
            const mediaMap = {
                ...this.creativeIdMap(adset.targeting && adset.targeting.creative_media_ids),
            };
            if (imageIds.length && !this.selectedCreativeIds(adset, productId).length) {
                mediaMap[String(productId)] = imageIds;
            }
            const targeting = {
                ...(adset.targeting || {}),
                creative_media_ids: mediaMap,
                creative_video_ids: videoMap,
            };
            // Video selected → prefer Feed+Reels placements unless user locked them.
            if (next.length && !targeting.placements_manual) {
                const currentPlacements = Array.isArray(targeting.placements) ? targeting.placements : [];
                if (!currentPlacements.includes('automatic')) {
                    targeting.placements = [...VIDEO_PLACEMENTS];
                    if (this.plannerEditId === adset.id && !this.plannerEditForm.placement_automatic) {
                        this.plannerEditForm.placements = [...VIDEO_PLACEMENTS];
                    }
                }
            }
            await this.persistAdsetCreatives(adset, targeting);
        },
        async toggleCreativeImage(adset, productId, mediaId) {
            if (typeof mediaId === 'string' && String(mediaId).startsWith('url-')) {
                alertService.error('Re-save product media, then reopen planner to pick images.');
                return;
            }
            const id = Number(mediaId);
            if (!id) return;

            let current = this.effectiveImageIds(adset, productId);
            const isAdding = !current.includes(id);
            let next = isAdding
                ? [...current, id]
                : current.filter((x) => x !== id);

            const videoIds = this.selectedCreativeVideoIds(adset, productId);
            if (!this.productHasAnyCreative(adset, productId, next, videoIds)) {
                alertService.error('Kam az kam 1 picture YA 1 video selected honi chahiye.');
                return;
            }

            const creativeMap = {
                ...this.creativeIdMap(adset.targeting && adset.targeting.creative_media_ids),
                [String(productId)]: next,
            };
            if (!next.length) {
                delete creativeMap[String(productId)];
            }
            const targeting = {
                ...(adset.targeting || {}),
                creative_media_ids: creativeMap,
            };

            // First time we go to 2+ images: ask Many ads vs Carousel.
            const totalBefore = this.totalSelectedCreativeCount(adset);
            const totalAfter = this.totalSelectedCreativeCount(adset, productId, next);
            const format = this.normalizeFormat(adset?.targeting?.creative_format);
            if (
                isAdding
                && totalBefore < 2
                && totalAfter >= 2
                && format !== 'carousel'
            ) {
                const useCarousel = await this.showNotice({
                    type: 'confirm',
                    title: 'Multiple images selected',
                    message:
                        'Aap ne 2+ images select ki hain.\n\n'
                        + '• Many pictures — many ads (har image alag Meta ad)\n'
                        + '• Carousel — sab images 1 hi ad mein swipeable cards',
                    confirmLabel: 'Carousel — 1 ad',
                    cancelLabel: 'Many ads',
                });
                targeting.creative_format = useCarousel ? 'carousel' : 'multi';
                if (this.plannerEditId === adset.id) {
                    this.plannerEditForm.creative_format = targeting.creative_format;
                }
            } else if (format === 'carousel' && totalAfter < 2) {
                // Carousel invalid with <2 images — fall back to many ads.
                targeting.creative_format = 'multi';
                if (this.plannerEditId === adset.id) {
                    this.plannerEditForm.creative_format = 'multi';
                }
            }

            // Auto placements from media type unless user locked them / Advantage+.
            const currentPlacements = Array.isArray(targeting.placements) ? targeting.placements : [];
            if (!targeting.placements_manual && !currentPlacements.includes('automatic')) {
                targeting.placements = this.suggestedPlacementsForAdset({
                    ...adset,
                    targeting,
                });
                if (this.plannerEditId === adset.id && !this.plannerEditForm.placement_automatic) {
                    this.plannerEditForm.placements = [...targeting.placements];
                }
            }

            await this.persistAdsetCreatives(adset, targeting);
        },
        async refreshCreativesOnMeta(a, activate = false) {
            if (!this.plannerCampaign?.id || !a?.id || !a.external_adset_id) return;
            if (this.plannerEditId === a.id) {
                await this.savePlannerEdit(a, { keepOpen: true, silent: true });
            }
            const go = await this.showNotice({
                type: 'confirm',
                variant: 'meta',
                title: activate ? 'Save & push live on Meta?' : 'Update creatives on Meta?',
                message: activate
                    ? 'Old ads in this ad set will be paused/archived first (so Ads Manager does not stack duplicates). New ads will be created ACTIVE from your current copy/images, and this ad set will be enabled.'
                    : 'Old ads in this ad set will be paused/archived first. New ads will be created PAUSED from your current copy/images.',
                confirmLabel: activate ? 'Push live' : 'Update paused',
                cancelLabel: 'Cancel',
            });
            if (!go) return;
            if (activate && !(await this.ensureMetaBillingReady())) return;
            this.loading.isActive = true;
            try {
                const res = await axios.post(
                    `admin/campaigns/${this.plannerCampaign.id}/adsets/${a.id}/refresh-creatives`,
                    { activate: !!activate },
                    { timeout: 180000 }
                );
                const d = res.data?.data || {};
                if (!d.ok) {
                    await this.showNotice({
                        type: 'error',
                        variant: 'meta',
                        title: d.billing_required ? 'Payment method required' : 'Update failed',
                        message: d.message || res.data?.message || 'Could not update creatives',
                        primaryUrl: d.billing_required && (d.billing_url || this.metaStatus.billingUrl) || '',
                        primaryLabel: 'Open Billing',
                    });
                    return;
                }
                alertService.success(d.message || 'Creatives updated on Meta');
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async savePlannerEdit(a, options = {}) {
            const keepOpen = !!options.keepOpen;
            const silent = !!options.silent;
            const syncMeta = !!options.syncMeta;
            const preferredMax = Math.min(65, Math.max(this.plannerEditForm.age_min || 18, this.plannerEditForm.age_max || 65));
            let placements;
            if (this.plannerEditForm.placement_automatic) {
                placements = ['automatic'];
            } else {
                placements = (this.plannerEditForm.placements || []).filter((k) => k && k !== 'automatic');
                if (!placements.length) {
                    alertService.error('Pick at least one placement, or use Automatic.');
                    return;
                }
                if (placements.includes('audience_network')) {
                    const ok = window.confirm(
                        'Audience Network often wastes spend on low-quality apps (e.g. Eyecon).\nKeep it only if you intentionally want AN.\n\nOK = keep AN · Cancel = remove AN'
                    );
                    if (!ok) {
                        placements = placements.filter((k) => k !== 'audience_network');
                        this.plannerEditForm.placements = [...placements];
                    }
                }
            }
            let landingPath = String(this.plannerEditForm.landing_path || '').trim()
                || this.adsetLandingPath(a);
            // Never save homepage "/" for product ad sets — use the product page.
            if (!landingPath || landingPath === '/') {
                landingPath = this.adsetLandingPath({
                    ...a,
                    targeting: { ...(a.targeting || {}), landing_path: '' },
                });
            }
            const bidStrategy = this.plannerEditForm.bid_strategy === 'lowest_cost' ? 'lowest_cost' : 'cost_cap';
            let costGoal = Number(this.plannerEditForm.cost_per_result_goal);
            if (!Number.isFinite(costGoal) || costGoal <= 0) {
                costGoal = bidStrategy === 'cost_cap' && Number(a.max_cpa) > 0
                    ? Math.round(Number(a.max_cpa))
                    : null;
            }
            const targeting = {
                ...(a.targeting || {}),
                geo_locations: { countries: [(this.plannerEditForm.country || 'PK').toUpperCase()] },
                age_min: this.plannerEditForm.age_min || 18,
                age_max: 65,
                preferred_age_max: preferredMax,
                targeting_automation: { advantage_audience: 1 },
                placements,
                placements_manual: this.plannerEditForm.placement_automatic
                    ? false
                    : !!this.plannerEditForm.placements_manual,
                bid_strategy: bidStrategy,
                cost_per_result_goal: costGoal,
                call_to_action: this.plannerEditForm.call_to_action || 'ORDER_NOW',
                creative_format: this.normalizeFormat(this.plannerEditForm.creative_format),
                copy_template_id: this.plannerEditForm.copy_template_id || 'cod_order',
                primary_text: String(this.plannerEditForm.primary_text || '').trim(),
                headline: String(this.plannerEditForm.headline || '').trim(),
                link_description: String(this.plannerEditForm.link_description || '').trim(),
                creative_media_ids: (a.targeting && a.targeting.creative_media_ids) || {},
                landing_path: landingPath.startsWith('/') || /^https?:\/\//i.test(landingPath)
                    ? landingPath
                    : `/${landingPath}`,
            };
            if (targeting.creative_format === 'carousel' && this.totalSelectedCreativeCount(a) < 2) {
                targeting.creative_format = 'multi';
                this.plannerEditForm.creative_format = 'multi';
                alertService.error('Carousel needs 2+ images — switched to Many pictures.');
            }
            if (this.plannerEditForm.gender !== 'all') {
                targeting.genders = [Number(this.plannerEditForm.gender)];
            } else {
                delete targeting.genders;
            }
            this.loading.isActive = true;
            try {
                const payload = a.external_adset_id
                    ? {
                        daily_budget: Math.max(300, Number(this.plannerEditForm.daily_budget) || 300),
                        sync_meta_delivery: syncMeta,
                        targeting: {
                            creative_media_ids: targeting.creative_media_ids,
                            creative_video_ids: targeting.creative_video_ids,
                            creative_format: targeting.creative_format,
                            call_to_action: targeting.call_to_action,
                            placements: targeting.placements,
                            placements_manual: targeting.placements_manual,
                            bid_strategy: targeting.bid_strategy,
                            cost_per_result_goal: targeting.cost_per_result_goal,
                            landing_path: targeting.landing_path,
                            copy_template_id: targeting.copy_template_id,
                            primary_text: targeting.primary_text,
                            headline: targeting.headline,
                            link_description: targeting.link_description,
                            age_min: targeting.age_min,
                            age_max: targeting.age_max,
                            preferred_age_max: targeting.preferred_age_max,
                            geo_locations: targeting.geo_locations,
                            targeting_automation: targeting.targeting_automation,
                            ...(targeting.genders ? { genders: targeting.genders } : {}),
                        },
                        creative_media_ids: targeting.creative_media_ids || {},
                        creative_video_ids: targeting.creative_video_ids || {},
                    }
                    : {
                        name: this.plannerEditForm.name,
                        daily_budget: Math.max(300, Number(this.plannerEditForm.daily_budget) || 300),
                        targeting,
                        creative_media_ids: targeting.creative_media_ids || {},
                        creative_video_ids: targeting.creative_video_ids || {},
                    };
                const res = await axios.post(`admin/campaigns/${this.plannerCampaign.id}/adsets/${a.id}`, payload);
                const d = res.data?.data || {};
                if (!d.ok) {
                    alertService.error(d.message || 'Save failed');
                    return false;
                }
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
                if (!keepOpen) {
                this.plannerEditId = null;
                }
                if (!silent) {
                alertService.success(
                        a.external_adset_id
                            ? 'Saved locally — use Update (Paused) or Save & Push Live to apply on Meta.'
                        : (d.message || 'Ad set updated')
                );
                }
                return true;
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
                return false;
            } finally {
                this.loading.isActive = false;
            }
        },
        openRelocatePicker(a, mode = 'copy') {
            if (!a) return;
            this.relocate = {
                open: true,
                mode: mode === 'move' ? 'move' : 'copy',
                step: 'campaign',
                adset: a,
                targetCampaignId: null,
            };
        },
        closeRelocatePicker() {
            this.relocate = {
                open: false,
                mode: 'copy',
                step: 'campaign',
                adset: null,
                targetCampaignId: null,
            };
        },
        relocateStepCampaign() {
            this.relocate.step = 'campaign';
            this.relocate.targetCampaignId = null;
        },
        pickRelocateCampaign(c) {
            if (!c?.id) return;
            this.relocate.targetCampaignId = c.id;
            this.relocate.step = 'adset';
        },
        campaignThumbList(c) {
            const urls = [];
            for (const p of (c?.products || [])) {
                const src = p.thumb || p.cover;
                if (src && !urls.includes(src)) urls.push(src);
                if (urls.length >= 3) break;
            }
            if (urls.length) return urls;
            for (const a of (c?.adsets || [])) {
                for (const src of this.adsetThumbList(a)) {
                    if (src && !urls.includes(src)) urls.push(src);
                    if (urls.length >= 3) break;
                }
                if (urls.length >= 3) break;
            }
            return urls;
        },
        async confirmRelocate(targetAdset) {
            const a = this.relocate.adset;
            const campaignId = this.relocate.targetCampaignId;
            const mode = this.relocate.mode;
            if (!a?.id || !campaignId || !this.plannerCampaign?.id) return;

            if (mode === 'move') {
                if (targetAdset) {
                    // Merge into ad set, then remove source draft (or pause if pushed).
                    const go = await this.showNotice({
                        type: 'confirm',
                        variant: 'meta',
                        title: 'Move into ad set?',
                        message: `Move products from “${a.name || 'Ad set'}” into “${targetAdset.name || 'Ad set'}”?`
                            + (targetAdset.external_adset_id
                                ? '\nTarget is on Meta — only new ads are added as PAUSED; existing ads stay as they are.'
                                : '')
                            + (a.external_adset_id ? '\nSource stays on Meta but will be paused.' : '\nSource draft will be removed after merge.'),
                        confirmLabel: 'Move',
                        cancelLabel: 'Cancel',
                    });
                    if (!go) return;
                    this.closeRelocatePicker();
                    const ok = await this.copyPlannerAdset(a, campaignId, targetAdset.id, { skipConfirm: true });
                    if (!ok) return;
                    if (a.external_adset_id) {
                        await this.setAdsetStatus(this.plannerCampaign, a, 'PAUSED');
                    } else {
                        await this.deletePlannerAdsetQuiet(a);
                    }
                    return;
                }
                if (Number(campaignId) === Number(this.plannerCampaign.id)) {
                    alertService.error('To move within this campaign, pick an ad set — or Copy → New ad set.');
                    return;
                }
                this.closeRelocatePicker();
                await this.movePlannerAdset(a, campaignId);
                return;
            }

            this.closeRelocatePicker();
            await this.copyPlannerAdset(a, campaignId, targetAdset?.id || null);
        },
        async copyPlannerAdset(a, targetCampaignId = null, targetAdsetId = null, options = {}) {
            const target = targetCampaignId
                ? (this.campaigns || []).find((c) => c.id === targetCampaignId)
                : null;
            if (targetCampaignId && !target) {
                alertService.error('Target campaign not found');
                return false;
            }
            const destAdset = targetAdsetId && target
                ? (target.adsets || []).find((x) => Number(x.id) === Number(targetAdsetId))
                : null;
            if (target && !options.skipConfirm) {
                const go = await this.showNotice({
                    type: 'confirm',
                    variant: 'meta',
                    title: destAdset ? 'Copy into ad set?' : 'Copy ad set?',
                    message: destAdset
                        ? `Copy products from “${a.name || 'Ad set'}” into “${destAdset.name || 'Ad set'}” on “${target.name}”?`
                            + (destAdset.external_adset_id
                                ? '\nThat ad set is on Meta — only new ads are added as PAUSED. Existing ads are not paused or edited.'
                                : '')
                        : `Copy “${a.name || 'Ad set'}” as a new draft into “${target.name}”? Products/copy/budget come along — push when ready.`,
                    confirmLabel: 'Copy',
                    cancelLabel: 'Cancel',
                });
                if (!go) return false;
            }
            this.loading.isActive = true;
            try {
                const payload = {};
                if (targetCampaignId) payload.target_campaign_id = targetCampaignId;
                if (targetAdsetId) payload.target_adset_id = targetAdsetId;
                const res = await axios.post(
                    `admin/campaigns/${this.plannerCampaign.id}/adsets/${a.id}/copy`,
                    payload
                );
                const d = res.data?.data || {};
                if (!d.ok) {
                    alertService.error(d.message || 'Copy failed');
                    return false;
                }
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
                alertService.success(d.message || 'Copied');
                return true;
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
                return false;
            } finally {
                this.loading.isActive = false;
            }
        },
        async deletePlannerAdsetQuiet(a) {
            if (!a?.id || !this.plannerCampaign?.id || a.external_adset_id) return;
            this.loading.isActive = true;
            try {
                await axios.delete(`admin/campaigns/${this.plannerCampaign.id}/adsets/${a.id}`, {
                    params: { delete_from_meta: 0 },
                });
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async movePlannerAdset(a, targetCampaignId) {
            const target = (this.campaigns || []).find((c) => c.id === targetCampaignId);
            if (!target) {
                alertService.error('Target campaign not found');
                return;
            }
            const pushed = !!a.external_adset_id;
            const go = await this.showNotice({
                type: 'confirm',
                variant: 'meta',
                title: pushed ? 'Move (copy draft) to campaign?' : 'Move draft ad set?',
                message: pushed
                    ? `Meta cannot move a live ad set between campaigns.\nWe’ll copy “${a.name || 'Ad set'}” as a draft into “${target.name}” and pause the source on Meta.`
                    : `Move draft “${a.name || 'Ad set'}” into “${target.name}”?`,
                confirmLabel: pushed ? 'Copy & pause source' : 'Move',
                cancelLabel: 'Cancel',
            });
            if (!go) return;
            this.loading.isActive = true;
            try {
                const res = await axios.post(
                    `admin/campaigns/${this.plannerCampaign.id}/adsets/${a.id}/move`,
                    { target_campaign_id: targetCampaignId, pause_source: true }
                );
                const d = res.data?.data || {};
                if (!d.ok) {
                    alertService.error(d.message || 'Move failed');
                    return;
                }
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
                alertService.success(d.message || 'Moved');
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        movableAdsetOptions(current) {
            return this.plannerDrafts.filter((a) => a.id !== current.id);
        },
        availableProductsForAdset(a) {
            const have = new Set((a.products || []).map((p) => p.id));
            return (this.plannerCampaign?.products || []).filter((p) => !have.has(p.id));
        },
        async addPlannerProduct(a, event) {
            const productId = Number(event.target.value);
            event.target.value = '';
            if (!productId) return;
            this.loading.isActive = true;
            try {
                const res = await axios.post(`admin/campaigns/${this.plannerCampaign.id}/adsets/${a.id}/products`, {
                    product_id: productId,
                });
                const d = res.data?.data || {};
                if (!d.ok) {
                    alertService.error(d.message || 'Add failed');
                    return;
                }
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async removePlannerProduct(a, productId) {
            this.loading.isActive = true;
            try {
                const res = await axios.delete(
                    `admin/campaigns/${this.plannerCampaign.id}/adsets/${a.id}/products/${productId}`
                );
                const d = res.data?.data || {};
                if (!d.ok && res.data?.status === false) {
                    alertService.error(d.message || 'Remove failed');
                    return;
                }
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        async movePlannerProduct(fromAdset, productId, event) {
            const toId = Number(event.target.value);
            event.target.value = '';
            if (!toId) return;
            this.loading.isActive = true;
            try {
                const res = await axios.post(`admin/campaigns/${this.plannerCampaign.id}/adsets/move-product`, {
                    product_id: productId,
                    from_adset_id: fromAdset.id,
                    to_adset_id: toId,
                });
                const d = res.data?.data || {};
                if (!d.ok) {
                    alertService.error(d.message || 'Move failed');
                    return;
                }
                await this.loadCampaigns();
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === this.plannerCampaign.id);
                alertService.success(d.message || 'Moved');
            } catch (e) {
                alertService.error(e.response?.data?.data?.message || e.response?.data?.message || e.message);
            } finally {
                this.loading.isActive = false;
            }
        },
        closePushProgress() {
            const closePlanner = this.pushProgress.closePlannerOnDone && this.pushProgress.ok > 0;
            this.pushProgress = {
                open: false,
                phase: 'idle',
                title: 'Pushing to Meta…',
                total: 0,
                done: 0,
                ok: 0,
                failed: 0,
                current: '',
                errors: [],
                adsManagerUrl: '',
                closePlannerOnDone: false,
                _openPlannerCampaign: null,
            };
            if (closePlanner) this.closePlanner();
        },
        async finishCampaignPushAndOpenPlanner() {
            const c = this.pushProgress._openPlannerCampaign;
            this.closePushProgress();
            if (c) await this.openPlanner(c);
        },
        openPushAdsManager() {
            if (this.pushProgress.adsManagerUrl) {
                window.open(this.pushProgress.adsManagerUrl, '_blank', 'noopener');
            }
        },
        async pushDraftsWithProgress(campaign, drafts, opts = {}) {
            const reset = opts.resetProgress !== false;
            const baseDone = reset ? 0 : (this.pushProgress.done || 0);
            const baseOk = reset ? 0 : (this.pushProgress.ok || 0);
            const baseFailed = reset ? 0 : (this.pushProgress.failed || 0);

            if (reset) {
                this.pushProgress = {
                    open: true,
                    phase: 'pushing',
                    title: 'Pushing ad sets…',
                    total: drafts.length,
                    done: 0,
                    ok: 0,
                    failed: 0,
                    current: 'Starting…',
                    errors: [],
                    adsManagerUrl: this.pushProgress.adsManagerUrl || '',
                    closePlannerOnDone: !!opts.closePlannerOnDone,
                };
            } else {
                this.pushProgress.open = true;
                this.pushProgress.phase = 'pushing';
                this.pushProgress.title = 'Pushing ad sets…';
                this.pushProgress.closePlannerOnDone = !!opts.closePlannerOnDone;
            }

            let ok = baseOk;
            let failed = baseFailed;
            for (const draft of drafts) {
                this.pushProgress.current = draft.name || `Ad set #${draft.id}`;
                try {
                    const res = await axios.post(
                        `admin/campaigns/${campaign.id}/attach-meta-ads`,
                        { adset_id: draft.id },
                        { timeout: 120000 }
                    );
                    const d = res.data?.data || {};
                    if (d.ads_manager_url) this.pushProgress.adsManagerUrl = d.ads_manager_url;
                    if (d.ok) {
                        ok += 1;
                    } else {
                        failed += 1;
                        this.pushProgress.errors.push(`${draft.name}: ${d.message || res.data?.message || 'Push failed'}`);
                        if (d.billing_required) {
                            this.pushProgress.ok = ok;
                            this.pushProgress.failed = failed;
                            this.pushProgress.done = baseDone + drafts.length;
                            break;
                        }
                    }
                } catch (e) {
                    failed += 1;
                    const d = e.response?.data?.data || {};
                    this.pushProgress.errors.push(
                        `${draft.name}: ${d.message || e.response?.data?.message || e.message || 'Push failed'}`
                    );
                    if (d.billing_required) {
                        if (d.billing_url) this.pushProgress.adsManagerUrl = d.billing_url;
                        this.pushProgress.ok = ok;
                        this.pushProgress.failed = failed;
                        this.pushProgress.done = baseDone + drafts.length;
                        break;
                    }
                } finally {
                    this.pushProgress.ok = ok;
                    this.pushProgress.failed = failed;
                    this.pushProgress.done = baseDone + Math.min(drafts.length, (ok - baseOk) + (failed - baseFailed));
                }
            }

            await this.loadCampaigns();
            await this.checkMetaStatus(true);
            if (this.plannerOpen && this.plannerCampaign?.id === campaign.id) {
                this.plannerCampaign = (this.campaigns || []).find((x) => x.id === campaign.id) || this.plannerCampaign;
            }
            this.pushProgress.phase = 'done';
            this.pushProgress.current = '';
        },
        async confirmPushFromPlanner() {
            if (!this.plannerCampaign || !this.plannerDrafts.length) return;
            if (!(await this.ensureMetaBillingReady())) return;
            const drafts = [...this.plannerDrafts];
            const adEstimate = drafts.reduce((sum, a) => {
                const products = a.products || [];
                let n = 0;
                products.forEach((p) => {
                    const c = this.selectedCreativeCount(a, p.id);
                    n += c > 0 ? c : 1;
                });
                return sum + Math.max(1, n);
            }, 0);
            const ok = await this.showConfirm(
                `Push ${drafts.length} draft ad set(s) → ~${adEstimate} Meta ad(s) (PAUSED)?\nEach selected product image becomes its own ad inside the same ad set.\nMinimum daily budget PKR 300 (Meta may require more — we auto-raise).`,
                'Push planned ad sets',
                { variant: 'meta', confirmLabel: 'Push to Meta' }
            );
            if (!ok) return;
            await this.pushDraftsWithProgress(this.plannerCampaign, drafts, { closePlannerOnDone: true });
        },
        async copyUrl(url) {
            try {
                await navigator.clipboard.writeText(url);
                alertService.success('Copied');
            } catch {
                prompt('Copy URL', url);
            }
        },
    },
};
</script>

<style scoped>
.ch-hub {
    --ch-ink: #1c1917;
    --ch-muted: #78716c;
    --ch-line: #e7e5e4;
    --ch-soft: #f5f5f4;
    --ch-card: #ffffff;
    --ch-accent: #0f766e;
    --ch-accent-2: #b45309;
    --ch-danger: #b91c1c;
    --ch-radius: 16px;
    --ch-shadow: 0 10px 30px rgba(28, 25, 23, 0.06);
    color: var(--ch-ink);
    width: 100%;
    max-width: 100%;
    min-width: 0;
    overflow-x: clip;
}

.ch-hero {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1.25rem 1.25rem 1rem;
    border-radius: var(--ch-radius);
    background:
        radial-gradient(1200px 280px at 0% 0%, rgba(15, 118, 110, 0.10), transparent 55%),
        radial-gradient(900px 240px at 100% 0%, rgba(180, 83, 9, 0.08), transparent 50%),
        linear-gradient(180deg, #fff 0%, #fafaf9 100%);
    border: 1px solid var(--ch-line);
    box-shadow: var(--ch-shadow);
}

@media (min-width: 1024px) {
    .ch-hero {
        flex-direction: row;
        align-items: flex-end;
        justify-content: space-between;
        padding: 1.5rem 1.75rem;
    }
}

.ch-kicker {
    margin: 0;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--ch-accent);
}

.ch-title {
    margin: 0.35rem 0 0;
    font-size: clamp(1.5rem, 3vw, 2rem);
    line-height: 1.15;
    font-weight: 800;
    letter-spacing: -0.03em;
}

.ch-sub {
    margin: 0.45rem 0 0;
    max-width: 38rem;
    color: var(--ch-muted);
    font-size: 0.925rem;
    line-height: 1.5;
}

.ch-hero__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.65rem;
    align-items: center;
    width: 100%;
}

@media (min-width: 1024px) {
    .ch-hero__actions {
        width: auto;
        justify-content: flex-end;
    }
}

.ch-meta-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.55rem 0.8rem;
    border-radius: 999px;
    border: 1px solid var(--ch-line);
    background: #fff;
    cursor: pointer;
    user-select: none;
    font-size: 0.8rem;
    font-weight: 700;
}

.ch-meta-pill__dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 999px;
    background: #a8a29e;
}

.ch-meta-pill.is-ok {
    border-color: rgba(15, 118, 110, 0.25);
    background: rgba(15, 118, 110, 0.08);
    color: #0f766e;
}
.ch-meta-pill.is-ok .ch-meta-pill__dot { background: #0f766e; }

.ch-meta-pill.is-bad {
    border-color: rgba(185, 28, 28, 0.25);
    background: rgba(185, 28, 28, 0.06);
    color: #b91c1c;
}
.ch-meta-pill.is-bad .ch-meta-pill__dot { background: #b91c1c; }
.ch-meta-pill.is-warn {
    background: #fff7ed;
    border-color: #fed7aa;
    color: #9a3412;
}
.ch-meta-pill.is-warn .ch-meta-pill__dot { background: #ea580c; }

.ch-campaign-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;
    width: 100%;
    min-width: 0;
    max-width: 100%;
}
@media (min-width: 900px) {
    .ch-campaign-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
.ch-campaign-card {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
    padding: 1.05rem 1.1rem 1rem;
    border: 1px solid var(--ch-line);
    border-radius: 16px;
    background:
        linear-gradient(165deg, rgba(8, 102, 255, 0.04) 0%, transparent 40%),
        #fff;
    box-shadow: 0 1px 0 rgba(15, 23, 42, 0.03);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    overflow: hidden;
    box-sizing: border-box;
}
.ch-campaign-card.is-linked {
    border-color: #c7dbff;
}
.ch-campaign-card:hover {
    border-color: #93c5fd;
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.06);
}
.ch-campaign-card__top {
    display: flex;
    gap: 0.85rem;
    align-items: flex-start;
    justify-content: space-between;
}
.ch-campaign-card__badges {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    margin-bottom: 0.4rem;
}
.ch-campaign-card__name {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    line-height: 1.25;
    color: var(--ch-ink, #0f172a);
    overflow: hidden;
    text-overflow: ellipsis;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    word-break: break-word;
}
.ch-campaign-card__top > .min-w-0 {
    min-width: 0;
    flex: 1 1 auto;
}
.ch-campaign-card__meta {
    margin: 0.3rem 0 0;
    font-size: 0.75rem;
    color: #64748b;
}
.ch-campaign-card__spend {
    text-align: right;
    flex-shrink: 0;
}
.ch-campaign-card__spend span {
    display: block;
    font-size: 0.65rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #94a3b8;
}
.ch-campaign-card__spend strong {
    display: block;
    margin-top: 0.15rem;
    font-size: 1.05rem;
    font-weight: 800;
    color: #0f172a;
}
.ch-campaign-card__stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(4.75rem, 1fr));
    gap: 0.4rem;
    min-width: 0;
    width: 100%;
}
@media (max-width: 520px) {
    .ch-campaign-card__stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
.ch-campaign-stat {
    padding: 0.55rem 0.4rem;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    text-align: center;
}
.ch-campaign-stat span {
    display: block;
    font-size: 0.62rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #94a3b8;
}
.ch-campaign-stat strong {
    display: block;
    margin-top: 0.15rem;
    font-size: 1rem;
    font-weight: 800;
    color: #0f172a;
}
.ch-campaign-card__products {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    align-items: center;
}
.ch-campaign-card__status-ops {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    padding: 0.55rem 0.65rem;
    border-radius: 12px;
}
.ch-campaign-card__status-ops.is-paused {
    background: #fffbeb;
    border: 1px solid #fde68a;
}
.ch-campaign-card__status-ops.is-running {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
}
.ch-campaign-card__status-hint {
    font-size: 0.72rem;
    line-height: 1.35;
}
.ch-campaign-card__status-ops.is-paused .ch-campaign-card__status-hint {
    color: #92400e;
}
.ch-campaign-card__status-ops.is-running .ch-campaign-card__status-hint {
    color: #047857;
}
.ch-campaign-card--browse {
    padding: 0;
    overflow: hidden;
}
.ch-campaign-card__hit {
    display: block;
    width: 100%;
    text-align: left;
    padding: 1rem 1rem 0.65rem;
    border: 0;
    background: transparent;
    cursor: pointer;
    color: inherit;
}
.ch-campaign-card__hit:hover .ch-campaign-card__open-hint {
    color: #1d4ed8;
}
.ch-campaign-card__open-hint {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    margin: 0.65rem 0 0;
    font-size: 0.78rem;
    font-weight: 700;
    color: #64748b;
}
.ch-campaign-card--browse .ch-campaign-card__status-ops,
.ch-campaign-card--browse .ch-campaign-card__foot {
    margin: 0 1rem 1rem;
}
.ch-browse-crumb {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    margin: 0 0 0.35rem;
    font-size: 0.78rem;
    color: #64748b;
}
.ch-browse-crumb__link {
    border: 0;
    background: transparent;
    padding: 0;
    color: #2563eb;
    font-weight: 700;
    cursor: pointer;
    max-width: 14rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.ch-browse-crumb__link.is-current {
    color: #0f172a;
    cursor: default;
    pointer-events: none;
}
.ch-browse-crumb__sep {
    color: #cbd5e1;
}
.ch-browse-crumb__current {
    font-weight: 700;
    color: #0f172a;
    max-width: 16rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.ch-browse-table-wrap {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}
.ch-browse-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.85rem 1rem;
    border-radius: 14px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
}
.ch-browse-toolbar__lead {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
}
.ch-relocate-dialog {
    width: min(560px, 100%);
    max-height: min(88vh, 720px);
    display: flex;
    flex-direction: column;
}
.ch-relocate-dialog .ch-dialog__body {
    overflow: auto;
    flex: 1 1 auto;
}
.ch-relocate-modes {
    display: flex;
    gap: 0.4rem;
}
.ch-relocate-list {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    max-height: 22rem;
    overflow: auto;
}
.ch-relocate-new {
    border-color: #93c5fd;
    background: #eff6ff;
}
.ch-relocate-badge {
    display: inline-block;
    margin-left: 0.35rem;
    padding: 0.05rem 0.35rem;
    border-radius: 999px;
    font-size: 0.65rem;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    background: #dbeafe;
    color: #1d4ed8;
    vertical-align: middle;
}
.ch-browse-row:disabled {
    opacity: 0.55;
    cursor: not-allowed;
    box-shadow: none;
}
.ch-thumb-stack {
    position: relative;
    display: flex;
    align-items: center;
    flex-shrink: 0;
    width: 2.75rem;
    height: 2.75rem;
}
.ch-thumb-stack--sm {
    width: 2.25rem;
    height: 2.25rem;
}
.ch-thumb-stack--lg {
    width: 3.25rem;
    height: 3.25rem;
}
.ch-thumb-stack img,
.ch-thumb-stack__empty {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 10px;
    border: 2px solid #fff;
    box-shadow: 0 0 0 1px #e2e8f0;
    object-fit: cover;
    background: #f1f5f9;
}
.ch-thumb-stack--sm img,
.ch-thumb-stack--sm .ch-thumb-stack__empty {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 8px;
}
.ch-thumb-stack--lg img,
.ch-thumb-stack--lg .ch-thumb-stack__empty {
    width: 3.25rem;
    height: 3.25rem;
    border-radius: 12px;
}
.ch-thumb-stack img:nth-child(2),
.ch-thumb-stack span:nth-child(2) {
    margin-left: -1.15rem;
    z-index: 1;
}
.ch-thumb-stack img:nth-child(3),
.ch-thumb-stack span:nth-child(3) {
    margin-left: -1.15rem;
    z-index: 2;
}
.ch-thumb-stack__empty {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #94a3b8;
    font-size: 0.85rem;
}
.ch-browse-toolbar__label {
    margin: 0;
    font-size: 0.65rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #94a3b8;
}
.ch-browse-toolbar__name {
    display: block;
    margin-top: 0.15rem;
    font-size: 1.05rem;
    font-weight: 800;
    color: #0f172a;
}
.ch-browse-toolbar__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}
.ch-browse-rows {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}
.ch-browse-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    width: 100%;
    padding: 0.85rem 1rem;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    background: #fff;
    text-align: left;
    cursor: pointer;
    color: inherit;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.ch-browse-row:hover {
    border-color: #93c5fd;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
}
.ch-browse-row--static {
    cursor: default;
}
.ch-browse-row--static:hover {
    border-color: #e2e8f0;
    box-shadow: none;
}
.ch-browse-row__main {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    min-width: 0;
}
.ch-browse-row__main strong {
    font-size: 0.95rem;
    font-weight: 800;
    color: #0f172a;
}
.ch-browse-row__main span {
    font-size: 0.75rem;
    color: #64748b;
}
.ch-browse-row__main span.is-on,
.ch-browse-row__main span.is-live {
    color: #047857;
}
.ch-browse-row__main span.is-off,
.ch-browse-row__main span.is-paused {
    color: #b45309;
}
.ch-browse-row__main span.is-warn {
    color: #a16207;
}
.ch-browse-row__main span.is-bad {
    color: #b91c1c;
}
.ch-browse-row__main span.is-draft {
    color: #64748b;
}
.ch-browse-row__side {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    flex-shrink: 0;
}
.ch-browse-row__chevron {
    color: #94a3b8;
    font-size: 0.75rem;
}
.ch-empty--compact {
    padding: 1.5rem 1rem;
    text-align: center;
}
.ch-empty--compact p {
    margin: 0 0 0.75rem;
    color: #64748b;
}
.ch-campaign-card__adsets {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    min-width: 0;
    max-width: 100%;
    width: 100%;
}
.ch-campaign-card__adsets-label {
    margin: 0;
    font-size: 0.65rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: #94a3b8;
}
.ch-campaign-card__adsets-sub {
    display: inline-block;
    margin-left: 0.4rem;
    font-weight: 600;
    color: #64748b;
    text-transform: none;
    letter-spacing: 0;
    font-size: 0.72rem;
}
.ch-campaign-adset-block {
    display: grid;
    gap: 0.35rem;
    min-width: 0;
    max-width: 100%;
}
.ch-campaign-ads {
    display: grid;
    gap: 0.35rem;
    margin: 0 0 0.35rem 0.35rem;
    padding: 0.45rem 0.5rem;
    border-left: 2px solid #dbeafe;
    background: #f8fafc;
    border-radius: 0 10px 10px 0;
    min-width: 0;
    max-width: 100%;
    box-sizing: border-box;
}
.ch-campaign-ads--planner {
    margin: 0.35rem 0 0.55rem;
}
.ch-campaign-ad {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    flex-wrap: nowrap;
    min-width: 0;
    max-width: 100%;
}
.ch-campaign-ad__info {
    flex: 1 1 8rem;
    min-width: 0;
    display: grid;
    gap: 0.1rem;
}
.ch-campaign-ad__info strong {
    font-size: 0.78rem;
    color: #0f172a;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 100%;
}
.ch-campaign-ad__info span {
    font-size: 0.68rem;
    color: #64748b;
}
.ch-campaign-ad__info span.is-live { color: #15803d; font-weight: 700; }
.ch-campaign-ad__info span.is-paused { color: #64748b; }
.ch-campaign-ad__info span.is-warn { color: #b45309; font-weight: 700; }
.ch-campaign-ad__info span.is-bad { color: #b91c1c; font-weight: 700; }
.ch-campaign-ads__empty {
    margin: 0;
    font-size: 0.72rem;
    color: #64748b;
}
.ch-campaign-adset {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.5rem 0.55rem;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    box-sizing: border-box;
    flex-wrap: wrap;
}
.ch-campaign-adset__info {
    flex: 1 1 10rem;
    min-width: 0;
    max-width: 100%;
}
.ch-campaign-adset__info strong {
    display: block;
    font-size: 0.85rem;
    font-weight: 700;
    color: #0f172a;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 100%;
}
.ch-campaign-adset__info span {
    display: block;
    margin-top: 0.1rem;
    font-size: 0.72rem;
    color: #64748b;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.ch-campaign-adset__info span.is-on {
    color: #047857;
    font-weight: 700;
}
.ch-campaign-adset__info span.is-off {
    color: #b45309;
    font-weight: 700;
}
.ch-campaign-adset__info span.is-warn {
    color: #c2410c;
    font-weight: 700;
}
.ch-campaign-adset__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.3rem;
    flex: 0 0 auto;
}
.ch-campaign-card__foot {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    margin-top: auto;
    padding-top: 0.75rem;
    border-top: 1px solid #f1f5f9;
    min-width: 0;
}
.ch-campaign-card__primary {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
}
.ch-campaign-card__more {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
}

.ch-planner {
    padding: 0 !important;
    overflow: hidden;
}
.ch-planner__layout {
    display: grid;
    grid-template-columns: 1fr;
    min-height: min(72vh, 820px);
}
@media (min-width: 1024px) {
    .ch-planner__layout {
        grid-template-columns: minmax(240px, 280px) minmax(0, 1fr);
    }
}
.ch-planner__rail {
    padding: 1.25rem 1.2rem 1.4rem;
    background:
        linear-gradient(165deg, rgba(24, 119, 242, 0.08) 0%, transparent 42%),
        linear-gradient(180deg, #f8fafc 0%, #fff 100%);
    border-bottom: 1px solid var(--ch-line);
}
@media (min-width: 1024px) {
    .ch-planner__rail {
        border-bottom: 0;
        border-right: 1px solid var(--ch-line);
    }
}
.ch-planner__rail-kicker {
    margin: 0;
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #1877f2;
}
.ch-planner__rail-title {
    margin: 0.35rem 0 0;
    font-size: 1.2rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--ch-ink, #0f172a);
}
.ch-planner__rail-copy {
    margin: 0.55rem 0 0;
    font-size: 0.82rem;
    line-height: 1.45;
    color: #64748b;
}
.ch-planner__stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
    margin-top: 1.1rem;
}
.ch-planner__stat {
    padding: 0.65rem 0.5rem;
    border-radius: 12px;
    background: #fff;
    border: 1px solid #e2e8f0;
    text-align: center;
}
.ch-planner__stat span {
    display: block;
    font-size: 0.65rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #94a3b8;
}
.ch-planner__stat strong {
    display: block;
    margin-top: 0.2rem;
    font-size: 1.15rem;
    font-weight: 800;
    color: #0f172a;
}
.ch-planner__rail-actions {
    display: grid;
    gap: 0.45rem;
    margin-top: 1rem;
}
.ch-planner__rail-actions .ch-btn {
    width: 100%;
    justify-content: center;
}
.ch-planner__rail-note {
    margin: 1rem 0 0;
    font-size: 0.75rem;
    line-height: 1.4;
    color: #94a3b8;
}
.ch-planner__main {
    display: flex;
    flex-direction: column;
    min-width: 0;
    background: #fff;
}
.ch-planner__toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    align-items: center;
    justify-content: space-between;
    padding: 1rem 1.15rem;
    border-bottom: 1px solid var(--ch-line);
    background: linear-gradient(180deg, #fcfdff 0%, #fff 100%);
}
.ch-planner__section-title {
    margin: 0;
    font-size: 1rem;
    font-weight: 750;
}
.ch-planner__list {
    display: grid;
    gap: 0.85rem;
    padding: 1rem 1.15rem;
    flex: 1;
}
.ch-planner__empty {
    display: grid;
    place-items: center;
    gap: 0.55rem;
    padding: 3rem 1rem;
    text-align: center;
    color: #64748b;
    border: 1px dashed #cbd5e1;
    border-radius: 14px;
    background: #f8fafc;
}
.ch-planner__empty i {
    font-size: 1.5rem;
    color: #94a3b8;
}
.ch-planner__empty p {
    margin: 0;
    font-weight: 700;
}
.ch-planner__foot {
    display: flex;
    flex-wrap: wrap;
    gap: 0.65rem;
    justify-content: flex-end;
    padding: 0.95rem 1.15rem 1.15rem;
    border-top: 1px solid var(--ch-line);
    background: #fafbfc;
}
.ch-plan-card {
    border: 1px solid var(--ch-line);
    border-radius: 14px;
    padding: 0.95rem 1rem;
    background: #fff;
    box-shadow: 0 1px 0 rgba(15, 23, 42, 0.03);
}
.ch-plan-card.is-editing {
    border-color: #93c5fd;
    box-shadow: 0 0 0 3px rgba(24, 119, 242, 0.08);
}
.ch-plan-card.is-pushed {
    border-color: #bbf7d0;
    background: linear-gradient(180deg, #f0fdf4 0%, #fff 60%);
}
.ch-plan-card__top {
    display: flex;
    flex-wrap: wrap;
    gap: 0.65rem;
    align-items: flex-start;
}
.ch-plan-card__title {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 750;
}
.ch-plan-card__name-input {
    width: min(420px, 100%);
    border: 1px solid var(--ch-line);
    border-radius: 8px;
    padding: 0.4rem 0.55rem;
    font-weight: 700;
}
.ch-plan-card__meta {
    margin: 0.25rem 0 0;
    font-size: 0.75rem;
    color: #64748b;
}
.ch-plan-card__meta .is-draft { color: #c2410c; font-weight: 800; }
.ch-plan-card__meta .is-on { color: #15803d; font-weight: 800; }
.ch-plan-card__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    margin-left: auto;
}
.ch-plan-edit {
    margin-top: 0.75rem;
    padding-top: 0.75rem;
    border-top: 1px dashed var(--ch-line);
}
.ch-placement-auto {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    margin: 0.35rem 0 0.55rem;
    font-size: 0.8rem;
    font-weight: 600;
    color: #334155;
    cursor: pointer;
}
.ch-placement-auto input {
    margin: 0;
}
.ch-placement-presets {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    margin: 0 0 0.55rem;
}
.ch-plan-edit__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin-top: 0.65rem;
}
.ch-placement-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}
.ch-placement-chip.is-avoid {
    border-color: #fca5a5;
    color: #991b1b;
    background: #fef2f2;
}
.ch-placement-grid.is-disabled {
    opacity: 0.45;
    pointer-events: none;
}
.ch-placement-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.35rem 0.55rem;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #fff;
    font-size: 0.72rem;
    color: #334155;
    cursor: pointer;
    user-select: none;
}
.ch-placement-chip:has(input:checked) {
    border-color: #2563eb;
    background: #eff6ff;
    color: #1e40af;
    font-weight: 700;
}
.ch-placement-chip input {
    margin: 0;
}
.ch-plan-products {
    margin-top: 0.7rem;
    display: grid;
    gap: 0.45rem;
}
.ch-plan-prod {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    padding: 0.65rem 0.7rem;
    border-radius: 12px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
}
.ch-plan-prod__row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.55rem;
    align-items: center;
}
.ch-plan-prod__row > img {
    width: 36px;
    height: 36px;
    object-fit: cover;
    border-radius: 8px;
}
.ch-plan-prod strong {
    display: block;
    font-size: 0.8rem;
}
.ch-plan-prod__landing {
    display: block;
    margin-top: 0.15rem;
    font-size: 0.72rem;
    color: #64748b;
}
.ch-plan-prod__row span {
    font-size: 0.72rem;
    color: #64748b;
}
.ch-plan-prod__ops {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    margin-left: auto;
    align-items: center;
}
.ch-plan-prod-images__label {
    margin: 0;
    font-size: 0.68rem;
    font-weight: 750;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #64748b;
}
.ch-plan-prod-images__hint {
    margin: 0.15rem 0 0;
    font-size: 0.72rem;
    color: #64748b;
    line-height: 1.35;
}
.ch-plan-prod-images__grid {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}
.ch-plan-img {
    position: relative;
    width: 56px;
    height: 56px;
    padding: 0;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
    background: #fff;
    cursor: pointer;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.12s ease;
}
.ch-plan-img img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    pointer-events: none;
    -webkit-user-drag: none;
}
.ch-plan-img:hover:not(:disabled) {
    border-color: #93c5fd;
    transform: translateY(-1px);
}
.ch-plan-img.is-selected {
    border-color: #0866ff;
    box-shadow: 0 0 0 2px rgba(8, 102, 255, 0.18);
    cursor: grab;
}
.ch-plan-img.is-selected:active {
    cursor: grabbing;
}
.ch-plan-img.is-dragging {
    opacity: 0.45;
    border-style: dashed;
}
.ch-plan-img.is-drop-target {
    border-color: #16a34a;
    box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.25);
    transform: scale(1.06);
}
.ch-plan-img.is-locked {
    cursor: default;
    opacity: 0.85;
}
.ch-plan-img__order {
    position: absolute;
    left: 4px;
    top: 4px;
    min-width: 16px;
    height: 16px;
    padding: 0 4px;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.82);
    color: #fff;
    font-size: 0.58rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    line-height: 1;
    z-index: 1;
}
.ch-plan-img__check {
    position: absolute;
    top: 4px;
    right: 4px;
    width: 18px;
    height: 18px;
    border-radius: 999px;
    background: #0866ff;
    color: #fff;
    display: grid;
    place-items: center;
    font-size: 0.58rem;
}
.ch-plan-card__actions .ch-plan-move {
    max-width: 11rem;
    font-size: 0.75rem;
}
.ch-plan-refresh {
    margin-top: 0.65rem;
    padding-top: 0.55rem;
    border-top: 1px dashed var(--ch-line);
    display: grid;
    gap: 0.35rem;
}
.ch-plan-refresh__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}
.ch-plan-img--video {
    position: relative;
}
.ch-plan-img__video-badge {
    position: absolute;
    left: 4px;
    bottom: 4px;
    padding: 0.1rem 0.35rem;
    border-radius: 4px;
    background: rgba(15, 23, 42, 0.78);
    color: #fff;
    font-size: 0.62rem;
    font-weight: 700;
}
.ch-plan-img__video-ph {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
    min-height: 64px;
    background: #0f172a;
    color: #fff;
    font-size: 1.1rem;
}
.ch-plan-add select {
    border: 1px solid var(--ch-line);
    border-radius: 8px;
    padding: 0.3rem 0.45rem;
    font-size: 0.75rem;
    background: #fff;
}
.ch-plan-add { margin-top: 0.15rem; }

.ch-date-range {
    display: grid;
    grid-template-columns: auto 1fr auto 1fr;
    gap: 0.4rem;
    align-items: center;
    padding: 0.4rem 0.55rem;
    border: 1px solid var(--ch-line);
    border-radius: 12px;
    background: #fff;
    width: 100%;
}

@media (min-width: 640px) {
    .ch-date-range { width: auto; }
}

.ch-date-range__label {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--ch-muted);
}

.ch-date-range__input {
    border: 0;
    background: transparent;
    font-size: 0.85rem;
    color: var(--ch-ink);
    min-width: 0;
}

.ch-tabs {
    display: flex;
    gap: 0.4rem;
    margin-top: 1rem;
    padding: 0.35rem;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    border: 1px solid var(--ch-line);
    border-radius: 14px;
    background: #fff;
}

.ch-tabs::-webkit-scrollbar { display: none; }

.ch-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    white-space: nowrap;
    padding: 0.7rem 0.95rem;
    border-radius: 10px;
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--ch-muted);
    transition: background 0.2s ease, color 0.2s ease;
}

.ch-tab i { font-size: 0.95rem; }

.ch-tab.is-active {
    background: var(--ch-ink);
    color: #fff;
}

.ch-panel {
    margin-top: 1rem;
    padding: 1rem;
    border: 1px solid var(--ch-line);
    border-radius: var(--ch-radius);
    background: var(--ch-card);
    box-shadow: var(--ch-shadow);
}

@media (min-width: 768px) {
    .ch-panel { padding: 1.25rem 1.35rem; }
}

.ch-panel__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 1rem;
}
.ch-panel__head-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
    flex-shrink: 0;
}

.ch-panel__title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 800;
    letter-spacing: -0.02em;
}

.ch-panel__hint {
    margin: 0.25rem 0 0;
    color: var(--ch-muted);
    font-size: 0.875rem;
}

.ch-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    min-height: 2.5rem;
    padding: 0.55rem 0.95rem;
    border-radius: 10px;
    border: 1px solid transparent;
    font-size: 0.82rem;
    font-weight: 700;
    transition: transform 0.15s ease, background 0.15s ease, border-color 0.15s ease;
}

.ch-btn:active { transform: scale(0.98); }
.ch-btn--sm { min-height: 2rem; padding: 0.35rem 0.65rem; font-size: 0.75rem; }
.ch-btn--primary { background: var(--ch-accent); color: #fff; }
.ch-btn--primary:hover { background: #0d9488; }
.ch-btn--dark { background: var(--ch-ink); color: #fff; }
.ch-btn--soft { background: var(--ch-soft); color: var(--ch-ink); border-color: var(--ch-line); }
.ch-btn--ghost { background: #fff; border-color: var(--ch-line); }
.ch-btn--danger { background: #fef2f2; color: var(--ch-danger); border-color: #fecaca; }

.ch-cards {
    display: grid;
    gap: 0.85rem;
}

/* Scoped display:grid was overriding Tailwind lg:hidden — hide cards on desktop */
@media (min-width: 1025px) {
    .ch-cards--mobile {
        display: none !important;
    }
}

.ch-card {
    border: 1px solid var(--ch-line);
    border-radius: 14px;
    padding: 1rem;
    background: linear-gradient(180deg, #fff, #fafaf9);
}

.ch-card__top {
    display: flex;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 0.85rem;
}

.ch-card__name {
    margin: 0;
    font-size: 1rem;
    font-weight: 800;
    letter-spacing: -0.02em;
}

.ch-card__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin: 0.4rem 0 0;
}

.ch-card__spend {
    text-align: right;
    flex-shrink: 0;
}

.ch-card__spend-label {
    display: block;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--ch-muted);
}

.ch-card__spend strong {
    font-size: 1.05rem;
    font-variant-numeric: tabular-nums;
}

.ch-card__row {
    display: flex;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.45rem 0;
    border-top: 1px dashed var(--ch-line);
    font-size: 0.8rem;
}

.ch-card__row span { color: var(--ch-muted); font-weight: 600; }
.ch-card__row code {
    font-size: 0.75rem;
    max-width: 60%;
    overflow: hidden;
    text-overflow: ellipsis;
}

.ch-card__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
    margin-top: 0.85rem;
}

.ch-table-wrap {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    border: 1px solid var(--ch-line);
    border-radius: 12px;
}

.ch-table-wrap--desktop {
    display: none;
}

@media (min-width: 1025px) {
    .ch-table-wrap--desktop {
        display: block;
    }
}

.ch-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 640px;
}

.ch-table th,
.ch-table td {
    padding: 0.85rem 1rem;
    text-align: left;
    border-bottom: 1px solid var(--ch-line);
    vertical-align: middle;
}

.ch-table th {
    font-size: 0.7rem;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--ch-muted);
    background: var(--ch-soft);
    font-weight: 800;
}

.ch-table tbody tr:last-child td { border-bottom: 0; }
.ch-table tbody tr:hover td { background: rgba(15, 118, 110, 0.03); }

.ch-td-title { font-weight: 800; }
.ch-td-sub {
    margin-top: 0.2rem;
    font-size: 0.7rem;
    color: var(--ch-muted);
    max-width: 16rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ch-code {
    font-size: 0.75rem;
    background: var(--ch-soft);
    padding: 0.2rem 0.4rem;
    border-radius: 6px;
}

.ch-link {
    color: var(--ch-accent);
    font-size: 0.8rem;
    font-weight: 800;
}

.ch-row-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.ch-channel,
.ch-status {
    display: inline-flex;
    align-items: center;
    padding: 0.2rem 0.55rem;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 800;
    text-transform: capitalize;
}

.ch-channel { background: #ecfeff; color: #0e7490; }
.ch-channel--google { background: #eff6ff; color: #1d4ed8; }
.ch-channel--tiktok { background: #f5f3ff; color: #5b21b6; }
.ch-channel--other { background: #f5f5f4; color: #57534e; }

.ch-status.is-draft { background: #f5f5f4; color: #57534e; }
.ch-status.is-active { background: #ecfdf5; color: #047857; }
.ch-status.is-paused { background: #fffbeb; color: #b45309; }
.ch-status.is-done { background: #f1f5f9; color: #334155; }

.ch-kpi-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
    margin-bottom: 1rem;
}

@media (min-width: 768px) {
    .ch-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}

.ch-kpi {
    padding: 1rem;
    border-radius: 14px;
    border: 1px solid var(--ch-line);
    background: linear-gradient(180deg, #fff, #fafaf9);
}

.ch-kpi__label {
    display: block;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: var(--ch-muted);
}

.ch-kpi__value {
    display: block;
    margin-top: 0.4rem;
    font-size: clamp(1.15rem, 2.5vw, 1.45rem);
    font-weight: 800;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
}

.ch-kpi__hint {
    display: block;
    margin-top: 0.35rem;
    font-size: 10px;
    line-height: 1.35;
    color: var(--ch-muted);
    max-height: 2.6em;
    overflow: hidden;
}

.ch-kpi.is-profit .ch-kpi__value,
.is-profit { color: #047857; }
.ch-kpi.is-loss .ch-kpi__value,
.is-loss { color: #b91c1c; }

.ch-pnl-table-wrap { margin-top: 0.75rem; }

.ch-pnl-row { cursor: pointer; }
.ch-pnl-row:hover { background: #fafafa; }
.ch-pnl-row.is-loss { box-shadow: inset 3px 0 0 #f87171; }
.ch-pnl-row.is-profit { box-shadow: inset 3px 0 0 #34d399; }

.ch-pnl-expand {
    width: 1.5rem;
    color: var(--ch-muted);
    font-size: 0.7rem;
}

.ch-pnl-product {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    min-width: 0;
}

.ch-pnl-product__thumb {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    object-fit: cover;
    border: 1px solid var(--ch-line);
    flex: 0 0 auto;
    background: #f8fafc;
}

.ch-pnl-product__name {
    display: block;
    font-size: 0.875rem;
    line-height: 1.25;
}

.ch-pnl-product__meta {
    display: block;
    font-size: 0.7rem;
    color: var(--ch-muted);
}

.ch-pnl-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.15rem 0.45rem;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    text-transform: uppercase;
    background: #f1f5f9;
    color: #475569;
}
.ch-pnl-badge.is-profit { background: #ecfdf5; color: #047857; }
.ch-pnl-badge.is-loss { background: #fef2f2; color: #b91c1c; }
.ch-pnl-badge.is-break_even { background: #fffbeb; color: #b45309; }

.ch-pnl-detail-row > td {
    background: #f8fafc;
    padding: 0.75rem 0.85rem !important;
}

.ch-pnl-detail__stats {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
    margin-bottom: 0.85rem;
}

@media (min-width: 768px) {
    .ch-pnl-detail__stats { grid-template-columns: repeat(5, minmax(0, 1fr)); }
}

.ch-pnl-detail__stats > div {
    padding: 0.45rem 0.55rem;
    border: 1px solid var(--ch-line);
    border-radius: 8px;
    background: #fff;
}

.ch-pnl-detail__stats span {
    display: block;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--ch-muted);
}

.ch-pnl-detail__stats strong {
    display: block;
    margin-top: 0.15rem;
    font-size: 0.85rem;
}

.ch-pnl-detail__title {
    margin: 0 0 0.45rem;
    font-size: 0.8rem;
    font-weight: 700;
}

.ch-pnl-ads {
    display: grid;
    gap: 0.4rem;
}

.ch-pnl-ad {
    display: grid;
    grid-template-columns: 40px minmax(0, 1fr);
    gap: 0.55rem;
    align-items: center;
    padding: 0.45rem 0.55rem;
    border: 1px solid var(--ch-line);
    border-radius: 10px;
    background: #fff;
}

@media (min-width: 900px) {
    .ch-pnl-ad { grid-template-columns: 40px minmax(0, 1fr) auto; }
}

.ch-pnl-ad.is-live { border-color: #a7f3d0; background: #f0fdf4; }

.ch-pnl-ad__thumb {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    object-fit: cover;
    background: #f1f5f9;
}

.ch-pnl-ad__main {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
}

.ch-pnl-ad__main span {
    font-size: 0.7rem;
    color: var(--ch-muted);
}

.ch-pnl-ad__nums {
    display: flex;
    flex-wrap: wrap;
    gap: 0.55rem;
    font-size: 0.72rem;
    color: var(--ch-muted);
    justify-content: flex-end;
}

.ch-pnl-ad__nums strong { font-size: 0.8rem; }

.ch-kpi-grid--dense {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

@media (min-width: 768px) {
    .ch-kpi-grid--dense { grid-template-columns: repeat(5, minmax(0, 1fr)); }
}

.ch-metric-src {
    display: inline-block;
    margin-left: 0.35rem;
    padding: 0.05rem 0.35rem;
    border-radius: 4px;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    background: #f1f5f9;
    color: #64748b;
    vertical-align: middle;
}

.ch-overview-meta {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.65rem;
    margin-top: 0.75rem;
}

@media (min-width: 768px) {
    .ch-overview-meta { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}

.ch-overview-stat {
    padding: 0.75rem 0.9rem;
    border: 1px solid var(--ch-line);
    border-radius: 10px;
    background: #fff;
}

.ch-overview-stat span {
    display: block;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--ch-muted);
}

.ch-overview-stat strong {
    display: block;
    margin-top: 0.25rem;
    font-size: 1rem;
    font-weight: 700;
}

.ch-linkish {
    background: none;
    border: 0;
    padding: 0;
    color: inherit;
    font: inherit;
    font-weight: 650;
    text-align: left;
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 2px;
}

.ch-campaign-workspace { display: flex; flex-direction: column; gap: 0.65rem; }

.ch-list-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: center;
}

.ch-list-toolbar__search {
    flex: 1 1 12rem;
    min-width: 10rem;
    height: 2.15rem;
    padding: 0 0.7rem;
    border: 1px solid var(--ch-line);
    border-radius: 8px;
    background: #fff;
    font-size: 0.875rem;
}

.ch-list-toolbar__select {
    height: 2.15rem;
    padding: 0 0.55rem;
    border: 1px solid var(--ch-line);
    border-radius: 8px;
    background: #fff;
    font-size: 0.8rem;
}

.ch-list-toolbar__cols { position: relative; }

.ch-cols-pop {
    position: absolute;
    right: 0;
    top: calc(100% + 4px);
    z-index: 30;
    min-width: 10rem;
    padding: 0.5rem;
    border: 1px solid var(--ch-line);
    border-radius: 10px;
    background: #fff;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
    display: grid;
    gap: 0.35rem;
}

.ch-cols-pop__item {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.8rem;
    text-transform: capitalize;
    cursor: pointer;
}

.ch-bulk-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    padding: 0.55rem 0.75rem;
    border-radius: 10px;
    border: 1px solid #bfdbfe;
    background: #eff6ff;
    font-size: 0.85rem;
    font-weight: 600;
}

.ch-table--compact th,
.ch-table--compact td {
    padding: 0.45rem 0.55rem;
    font-size: 0.8125rem;
}

.ch-th-check,
.ch-td-check { width: 2rem; }

.ch-campaign-namebtn {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    background: none;
    border: 0;
    padding: 0;
    text-align: left;
    cursor: pointer;
    max-width: 16rem;
}

.ch-campaign-namebtn__name {
    font-weight: 700;
    color: inherit;
    line-height: 1.25;
}

.ch-campaign-namebtn__meta {
    font-size: 0.7rem;
    color: var(--ch-muted);
    display: flex;
    align-items: center;
    gap: 0.25rem;
    flex-wrap: wrap;
}

.ch-muted-n {
    color: var(--ch-muted);
    font-weight: 500;
    font-size: 0.7rem;
}

.ch-row-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.25rem;
}

.ch-more { position: relative; }

.ch-more > summary {
    list-style: none;
    cursor: pointer;
}

.ch-more > summary::-webkit-details-marker { display: none; }

.ch-more__menu {
    position: absolute;
    right: 0;
    top: calc(100% + 4px);
    z-index: 40;
    min-width: 10.5rem;
    padding: 0.35rem;
    border: 1px solid var(--ch-line);
    border-radius: 10px;
    background: #fff;
    box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14);
    display: grid;
}

.ch-more__menu button {
    display: block;
    width: 100%;
    text-align: left;
    padding: 0.4rem 0.55rem;
    border: 0;
    background: transparent;
    border-radius: 6px;
    font-size: 0.8rem;
    cursor: pointer;
}

.ch-more__menu button:hover { background: #f8fafc; }
.ch-more__menu button.is-danger { color: #b91c1c; }

.ch-pager {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
    font-size: 0.8rem;
    color: var(--ch-muted);
}

.ch-split {
    display: grid;
    gap: 1rem;
}

@media (min-width: 1280px) {
    .ch-split { grid-template-columns: 1.4fr 1fr; }
}

.ch-block { min-width: 0; }
.ch-block + .ch-block { margin-top: 0.25rem; }
.ch-block .ch-panel__title { margin-bottom: 0.75rem; }

.ch-funnel-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 0.65rem 0.85rem;
    align-items: flex-end;
    margin: 0.85rem 0 1rem;
}
.ch-funnel-filters__field {
    display: grid;
    gap: 0.25rem;
    min-width: 9.5rem;
}
.ch-funnel-filters__field > span {
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #64748b;
}
.ch-funnel-filters__field select {
    border: 1px solid var(--ch-line);
    border-radius: 8px;
    padding: 0.4rem 0.55rem;
    font-size: 0.8rem;
    background: #fff;
    min-width: 10rem;
}
.ch-funnel-steps {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.55rem;
    margin-top: 0.35rem;
}
@media (min-width: 768px) {
    .ch-funnel-steps { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (min-width: 1100px) {
    .ch-funnel-steps { grid-template-columns: repeat(6, minmax(0, 1fr)); }
}
.ch-funnel-step {
    border: 1px solid var(--ch-line);
    border-radius: 12px;
    padding: 0.65rem 0.7rem;
    background: #fff;
    display: grid;
    gap: 0.28rem;
}
.ch-funnel-step__label {
    font-size: 0.68rem;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}
.ch-funnel-step__count {
    font-size: 1.15rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.1;
}
.ch-funnel-step__bar {
    height: 6px;
    border-radius: 999px;
    background: #e2e8f0;
    overflow: hidden;
}
.ch-funnel-step__bar > span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: #0866ff;
}
.ch-funnel-step.is-abandoned .ch-funnel-step__bar > span { background: #ea580c; }
.ch-funnel-step.is-ordered .ch-funnel-step__bar > span { background: #16a34a; }
.ch-funnel-step__pct {
    font-size: 0.68rem;
    color: #64748b;
}
.ch-funnel-ad-row {
    cursor: pointer;
}
.ch-funnel-ad-row:hover {
    background: #f8fafc;
}
.ch-funnel-ad-name {
    font-weight: 700;
    color: #0f172a;
    font-size: 0.82rem;
}
.ch-funnel-ad-meta {
    font-size: 0.7rem;
    color: #64748b;
    margin-top: 0.1rem;
}
.ch-funnel-id {
    font-size: 0.72rem;
    background: #f1f5f9;
    padding: 0.1rem 0.35rem;
    border-radius: 4px;
}
.ch-funnel-path {
    display: inline-flex;
    gap: 0.2rem;
}
.ch-funnel-path > span {
    width: 1.15rem;
    height: 1.15rem;
    border-radius: 4px;
    display: grid;
    place-items: center;
    font-size: 0.58rem;
    font-weight: 800;
    background: #e2e8f0;
    color: #94a3b8;
}
.ch-funnel-path > span.on {
    background: #0866ff;
    color: #fff;
}
.ch-funnel-path > span.on[title="Abandoned"] {
    background: #ea580c;
}
.ch-funnel-path > span.on[title="Ordered"] {
    background: #16a34a;
}
.ch-funnel-stage {
    display: inline-block;
    font-size: 0.7rem;
    font-weight: 750;
    padding: 0.15rem 0.45rem;
    border-radius: 999px;
    background: #f1f5f9;
    color: #334155;
}
.ch-funnel-stage.is-ordered { background: #dcfce7; color: #166534; }
.ch-funnel-stage.is-abandoned { background: #ffedd5; color: #9a3412; }
.ch-funnel-stage.is-checkout,
.ch-funnel-stage.is-carted { background: #dbeafe; color: #1e40af; }

.ch-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 0.55rem;
    margin-bottom: 1rem;
}

.ch-feature {
    display: grid;
    gap: 1rem;
}

@media (min-width: 900px) {
    .ch-feature {
        grid-template-columns: 1.2fr 1fr;
        align-items: end;
    }
}

.ch-feature__controls {
    display: flex;
    flex-wrap: wrap;
    gap: 0.55rem;
    align-items: end;
}

.ch-field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
}

.ch-field label {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--ch-muted);
}

.ch-field input,
.ch-field select,
.ch-field textarea,
.ch-select {
    width: 100%;
    min-height: 2.6rem;
    border: 1px solid var(--ch-line);
    border-radius: 10px;
    padding: 0.55rem 0.75rem;
    background: #fff;
    color: var(--ch-ink);
    font-size: 0.9rem;
}

.ch-field textarea { min-height: 5rem; resize: vertical; }

.ch-stat-banner {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.5rem;
    margin-top: 1rem;
    padding: 1rem 1.1rem;
    border-radius: 14px;
    background: rgba(15, 118, 110, 0.08);
    border: 1px solid rgba(15, 118, 110, 0.15);
}

.ch-stat-banner strong {
    font-size: 1.6rem;
    font-weight: 800;
    letter-spacing: -0.03em;
}

.ch-feature--catalog {
    grid-template-columns: 1fr;
    padding: 0.25rem;
}

.ch-feed-url {
    display: block;
    margin-top: 0.85rem;
    padding: 0.85rem 1rem;
    border-radius: 12px;
    background: var(--ch-soft);
    border: 1px solid var(--ch-line);
    font-size: 0.78rem;
    word-break: break-all;
}

.ch-empty {
    text-align: center;
    padding: 2.5rem 1rem;
}

.ch-empty__icon {
    width: 3.25rem;
    height: 3.25rem;
    margin: 0 auto 0.85rem;
    display: grid;
    place-items: center;
    border-radius: 999px;
    background: rgba(15, 118, 110, 0.1);
    color: var(--ch-accent);
    font-size: 1.25rem;
}

.ch-empty h3 {
    margin: 0;
    font-size: 1.15rem;
    font-weight: 800;
}

.ch-empty p {
    margin: 0.4rem auto 1rem;
    max-width: 26rem;
    color: var(--ch-muted);
    font-size: 0.9rem;
}

.ch-empty-cell {
    text-align: center !important;
    color: var(--ch-muted);
    padding: 1.75rem 1rem !important;
}

.ch-overlay {
    position: fixed;
    inset: 0;
    z-index: 50;
    background: rgba(28, 25, 23, 0.45);
    display: flex;
}

.ch-overlay--center {
    align-items: flex-end;
    justify-content: center;
    padding: 0;
}

@media (min-width: 640px) {
    .ch-overlay--center {
        align-items: center;
        padding: 1rem;
    }
}

.ch-editor {
    padding: 0 !important;
    overflow: visible;
}

.ch-editor__form {
    display: flex;
    flex-direction: column;
    gap: 0;
}

.ch-editor__layout {
    display: grid;
    grid-template-columns: 1fr;
    gap: 1rem;
    padding: 1rem;
}

@media (min-width: 768px) {
    .ch-editor__layout { padding: 1.15rem 1.25rem; gap: 1.15rem; }
}

/* Laptop / desktop: split workspace — settings left, products right */
@media (min-width: 1100px) {
    .ch-editor__layout {
        grid-template-columns: minmax(0, 0.95fr) minmax(0, 1.05fr);
        align-items: start;
        gap: 1.25rem;
        padding: 1.25rem 1.5rem 1rem;
    }
}

.ch-editor__main,
.ch-editor__aside {
    display: grid;
    gap: 1rem;
    min-width: 0;
}

@media (min-width: 1100px) {
    .ch-editor__aside {
        position: sticky;
        top: 1rem;
        max-height: calc(100dvh - 7rem);
        overflow: auto;
        padding-right: 0.15rem;
        -webkit-overflow-scrolling: touch;
    }
}

.ch-form-section--products {
    min-height: 100%;
    width: 100%;
    max-width: min(28rem, 100%);
}

.ch-product-list--editor {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    width: 100%;
    max-width: 28rem;
    max-height: min(24rem, 42vh);
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    padding-right: 0.15rem;
}

.ch-product-row {
    display: grid;
    grid-template-columns: 3rem minmax(0, 1fr) auto;
    gap: 0.7rem;
    align-items: center;
    width: 100%;
    text-align: left;
    border: 1px solid var(--ch-line);
    border-radius: 12px;
    background: #fff;
    padding: 0.5rem 0.65rem;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.ch-product-row.is-selected {
    border-color: var(--ch-accent);
    box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.18);
}

.ch-product-row__media {
    width: 3rem;
    height: 3rem;
    border-radius: 8px;
    overflow: hidden;
    background: var(--ch-soft);
    flex-shrink: 0;
}

.ch-product-row__media img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.ch-product-row__body {
    display: grid;
    gap: 0.12rem;
}

.ch-product-row__body strong {
    font-size: 0.84rem;
    color: var(--ch-ink, #1c1917);
}

.ch-product-row__meta {
    font-size: 0.74rem;
    color: var(--ch-muted);
}

.ch-product-row__check {
    width: 1.4rem;
    height: 1.4rem;
    border-radius: 999px;
    display: grid;
    place-items: center;
    background: var(--ch-accent);
    color: #fff;
    font-size: 0.7rem;
    flex-shrink: 0;
}

.ch-editor__foot {
    display: flex;
    flex-direction: column-reverse;
    gap: 0.55rem;
    padding: 1rem;
    border-top: 1px solid var(--ch-line);
    background: linear-gradient(180deg, #fff, #fafaf9);
    position: sticky;
    bottom: 0;
    z-index: 5;
}

@media (min-width: 640px) {
    .ch-editor__foot {
        flex-direction: row;
        justify-content: flex-end;
        padding: 1rem 1.25rem 1.15rem;
    }
}

@media (min-width: 1100px) {
    .ch-editor__foot { padding: 1rem 1.5rem 1.25rem; }
}

.ch-form-section {
    border: 1px solid var(--ch-line);
    border-radius: 14px;
    padding: 1rem;
    background: linear-gradient(180deg, #fff, #fafaf9);
}

@media (min-width: 768px) {
    .ch-form-section { padding: 1.15rem 1.25rem; }
}

.ch-form-section__title {
    margin: 0 0 0.85rem;
    font-size: 0.78rem;
    font-weight: 800;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: var(--ch-muted);
}

.ch-form-section__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 0.85rem;
}

.ch-form-section__head .ch-form-section__title { margin: 0; }

.ch-pill-count {
    flex-shrink: 0;
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding: 0.35rem 0.6rem;
    border-radius: 999px;
    background: rgba(15, 118, 110, 0.12);
    color: var(--ch-accent);
}

.ch-card__products {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    margin-top: 0.65rem;
}

.ch-card__products--inline {
    margin-top: 0.45rem;
}

.ch-prod-chip {
    position: relative;
    width: 2rem;
    height: 2rem;
    border-radius: 8px;
    overflow: hidden;
    border: 1px solid var(--ch-line);
    background: var(--ch-soft);
    flex-shrink: 0;
}

.ch-prod-chip img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.ch-prod-chip__vid {
    position: absolute;
    right: 1px;
    bottom: 1px;
    font-size: 7px;
    line-height: 1;
    padding: 1px 2px;
    border-radius: 3px;
    background: rgba(0, 0, 0, 0.7);
    color: #fff;
}

.ch-prod-more {
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--ch-muted);
}

.ch-selected-products {
    display: grid;
    gap: 0.55rem;
    margin-bottom: 0.85rem;
    max-width: 28rem;
}

.ch-selected-product {
    display: grid;
    grid-template-columns: 3rem 1fr auto;
    gap: 0.75rem;
    align-items: center;
    padding: 0.55rem 0.65rem;
    border: 1px solid var(--ch-line);
    border-radius: 12px;
    background: #fff;
}

.ch-selected-product img {
    width: 3rem;
    height: 3rem;
    border-radius: 8px;
    object-fit: cover;
}

.ch-selected-product__meta {
    display: block;
    margin-top: 0.15rem;
    font-size: 0.75rem;
    color: var(--ch-muted);
}

.ch-product-search {
    max-width: 28rem;
}

.ch-product-search input {
    width: 100%;
    min-height: 2.6rem;
    border: 1px solid var(--ch-line);
    border-radius: 10px;
    padding: 0.55rem 0.85rem;
    background: #fff;
    margin-bottom: 0.85rem;
}

.ch-product-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.65rem;
}

@media (min-width: 640px) {
    .ch-product-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}

@media (min-width: 900px) {
    .ch-product-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}

.ch-product-tile {
    text-align: left;
    border: 1px solid var(--ch-line);
    border-radius: 12px;
    overflow: hidden;
    background: #fff;
    padding: 0;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.ch-product-tile.is-selected {
    border-color: var(--ch-accent);
    box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.18);
}

.ch-product-tile__media {
    position: relative;
    aspect-ratio: 1;
    background: var(--ch-soft);
}

.ch-product-tile__media img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.ch-product-tile__badge {
    position: absolute;
    left: 0.4rem;
    top: 0.4rem;
    font-size: 0.65rem;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding: 0.2rem 0.4rem;
    border-radius: 6px;
    background: rgba(28, 25, 23, 0.78);
    color: #fff;
}

.ch-product-tile__check {
    position: absolute;
    right: 0.4rem;
    top: 0.4rem;
    width: 1.4rem;
    height: 1.4rem;
    border-radius: 999px;
    display: grid;
    place-items: center;
    background: var(--ch-accent);
    color: #fff;
    font-size: 0.7rem;
}

.ch-product-tile__body {
    display: grid;
    gap: 0.15rem;
    padding: 0.55rem 0.65rem 0.7rem;
    font-size: 0.78rem;
}

.ch-product-tile__body strong {
    font-size: 0.82rem;
}

.ch-product-tile__body span {
    color: var(--ch-muted);
}

.ch-product-tile__sync {
    position: absolute;
    left: 0.4rem;
    bottom: 0.4rem;
    font-size: 0.6rem;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding: 0.15rem 0.35rem;
    border-radius: 6px;
    background: rgba(28, 25, 23, 0.75);
    color: #fff;
}

.ch-sync-badge {
    display: inline-flex;
    align-items: center;
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding: 0.25rem 0.5rem;
    border-radius: 999px;
    background: var(--ch-soft);
    color: var(--ch-muted);
}

.ch-sync-badge.is-synced { background: rgba(15, 118, 110, 0.12); color: var(--ch-accent); }
.ch-sync-badge.is-pending,
.ch-sync-badge.is-stale { background: rgba(180, 83, 9, 0.12); color: var(--ch-accent-2); }
.ch-sync-badge.is-failed,
.ch-sync-badge.is-needs_attention { background: rgba(185, 28, 28, 0.1); color: var(--ch-danger); }

.ch-selected-product.is-active {
    border-color: var(--ch-accent);
    box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.12);
}

.ch-selected-product { cursor: pointer; }

.ch-meta-preview {
    display: grid;
    gap: 0.85rem;
    margin-bottom: 1rem;
    padding: 0.85rem;
    border: 1px solid var(--ch-line);
    border-radius: 14px;
    background: #fff;
}

@media (min-width: 768px) {
    .ch-meta-preview {
        grid-template-columns: 8.5rem 1fr;
        align-items: start;
    }
}

@media (min-width: 1100px) {
    .ch-editor__aside .ch-meta-preview {
        grid-template-columns: 6.5rem 1fr;
    }
}

.ch-meta-preview__media {
    aspect-ratio: 1;
    border-radius: 12px;
    overflow: hidden;
    background: var(--ch-soft);
}

.ch-meta-preview__media img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.ch-meta-preview__title {
    margin: 0;
    font-size: 1rem;
    font-weight: 800;
}

.ch-meta-preview__desc {
    margin: 0.35rem 0 0.55rem;
    color: var(--ch-muted);
    font-size: 0.85rem;
    line-height: 1.45;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.ch-meta-preview__facts {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.ch-meta-preview__facts span {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.25rem 0.5rem;
    border-radius: 999px;
    background: var(--ch-soft);
    color: var(--ch-ink);
}

.ch-meta-list {
    margin: 0.55rem 0 0;
    padding-left: 1.1rem;
    font-size: 0.78rem;
}

.ch-meta-list.is-error { color: var(--ch-danger); }
.ch-meta-list.is-warn { color: var(--ch-accent-2); }

.ch-warn-inline { color: var(--ch-accent-2); font-weight: 700; }

.ch-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: center;
}

.ch-modal {
    width: min(100%, 28rem);
    height: auto;
    max-height: 92dvh;
    background: #fff;
    display: flex;
    flex-direction: column;
    border-radius: 18px 18px 0 0;
    overflow: hidden;
}

.ch-overlay--notice {
    z-index: 80;
    background: rgba(28, 25, 23, 0.48);
    backdrop-filter: blur(6px);
    animation: ch-fade-in 0.18s ease;
}

.ch-push-progress {
    width: min(100% - 1.5rem, 28rem);
}
.ch-push-progress__meter {
    height: 10px;
    border-radius: 999px;
    background: #e8eef7;
    overflow: hidden;
    margin-top: 0.35rem;
}
.ch-push-progress__bar {
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg, #0866ff 0%, #4b9bff 55%, #0866ff 100%);
    background-size: 200% 100%;
    transition: width 0.35s ease;
    animation: ch-push-shimmer 1.4s linear infinite;
}
.ch-push-progress__meta {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    margin-top: 0.55rem;
    font-size: 0.78rem;
    color: #64748b;
}
.ch-push-progress__meta strong {
    font-size: 0.95rem;
    color: #0f172a;
}
.ch-push-progress__current {
    margin: 0.75rem 0 0;
    font-size: 0.86rem;
    font-weight: 650;
    color: #334155;
    display: flex;
    gap: 0.45rem;
    align-items: flex-start;
    line-height: 1.4;
}
.ch-push-progress__current i {
    margin-top: 0.15rem;
    color: #0866ff;
}
@keyframes ch-push-shimmer {
    0% { background-position: 100% 0; }
    100% { background-position: -100% 0; }
}

.ch-dialog {
    position: relative;
    width: min(100% - 1.5rem, 26.5rem);
    background: #fff;
    border-radius: 20px;
    border: 1px solid rgba(231, 229, 228, 0.95);
    box-shadow:
        0 24px 60px rgba(28, 25, 23, 0.18),
        0 2px 0 rgba(255, 255, 255, 0.7) inset;
    overflow: hidden;
    animation: ch-dialog-in 0.22s cubic-bezier(0.22, 1, 0.36, 1);
}

.ch-dialog__accent {
    height: 3px;
    background: linear-gradient(90deg, #0f766e, #0866ff 55%, #b45309);
}

.ch-dialog.is-error .ch-dialog__accent {
    background: linear-gradient(90deg, #b91c1c, #ea580c);
}

.ch-dialog.is-success .ch-dialog__accent {
    background: linear-gradient(90deg, #0f766e, #059669);
}

.ch-dialog__close {
    position: absolute;
    top: 0.85rem;
    right: 0.85rem;
    width: 2rem;
    height: 2rem;
    border-radius: 999px;
    border: 1px solid var(--ch-line);
    background: #fff;
    color: var(--ch-muted);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.ch-dialog__close:hover {
    color: var(--ch-ink);
    background: var(--ch-soft);
}

.ch-dialog__top {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    padding: 1.25rem 1.25rem 0.35rem;
    padding-right: 3rem;
}

.ch-dialog__icon {
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 14px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    font-size: 1.15rem;
    background: rgba(15, 118, 110, 0.1);
    color: #0f766e;
}

.ch-dialog.is-confirm .ch-dialog__icon {
    background: rgba(8, 102, 255, 0.1);
    color: #0866ff;
}

.ch-dialog.is-success .ch-dialog__icon {
    background: rgba(5, 150, 105, 0.12);
    color: #047857;
}

.ch-dialog.is-error .ch-dialog__icon {
    background: rgba(185, 28, 28, 0.1);
    color: #b91c1c;
}

.ch-dialog__eyebrow {
    margin: 0;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: var(--ch-muted);
}

.ch-dialog.is-confirm .ch-dialog__eyebrow { color: #0866ff; }
.ch-dialog.is-success .ch-dialog__eyebrow { color: #0f766e; }
.ch-dialog.is-error .ch-dialog__eyebrow { color: #b91c1c; }

.ch-dialog__title {
    margin: 0.2rem 0 0;
    font-size: 1.2rem;
    line-height: 1.25;
    font-weight: 800;
    letter-spacing: -0.025em;
    color: var(--ch-ink);
}

.ch-dialog__body {
    padding: 0.65rem 1.25rem 0.25rem;
}

.ch-dialog__lead {
    margin: 0;
    font-size: 0.95rem;
    line-height: 1.55;
    color: #292524;
}

.ch-dialog__points {
    margin: 0.85rem 0 0;
    padding: 0;
    list-style: none;
    display: grid;
    gap: 0.55rem;
}

.ch-dialog__points li {
    position: relative;
    padding: 0.7rem 0.8rem 0.7rem 2.15rem;
    border-radius: 12px;
    background: #fafaf9;
    border: 1px solid #e7e5e4;
    font-size: 0.84rem;
    line-height: 1.45;
    color: #44403c;
}

.ch-dialog__points li::before {
    content: '';
    position: absolute;
    left: 0.8rem;
    top: 0.95rem;
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 999px;
    background: #0866ff;
    box-shadow: 0 0 0 3px rgba(8, 102, 255, 0.12);
}

.ch-dialog.is-error .ch-dialog__points li::before { background: #b91c1c; box-shadow: 0 0 0 3px rgba(185, 28, 28, 0.12); }
.ch-dialog.is-success .ch-dialog__points li::before { background: #0f766e; box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.12); }

.ch-dialog__detail {
    margin-top: 0.85rem;
    border-radius: 12px;
    border: 1px solid #fecaca;
    background: #fff7f7;
    overflow: hidden;
}

.ch-dialog.is-success .ch-dialog__detail,
.ch-dialog.is-confirm .ch-dialog__detail,
.ch-dialog.is-info .ch-dialog__detail {
    border-color: var(--ch-line);
    background: #fafaf9;
}

.ch-dialog__detail-label {
    margin: 0;
    padding: 0.45rem 0.75rem;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: var(--ch-muted);
    border-bottom: 1px solid rgba(0, 0, 0, 0.05);
}

.ch-dialog__detail pre {
    margin: 0;
    padding: 0.7rem 0.75rem 0.85rem;
    font-size: 0.72rem;
    line-height: 1.45;
    white-space: pre-wrap;
    word-break: break-word;
    max-height: 28vh;
    overflow: auto;
    color: #57534e;
}

.ch-dialog__actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 0.5rem;
    padding: 1rem 1.25rem 1.2rem;
}

.ch-btn--meta {
    background: #0866ff;
    color: #fff;
    border-color: #0866ff;
}

.ch-btn--meta:hover {
    background: #0652cc;
}

@keyframes ch-fade-in {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes ch-dialog-in {
    from {
        opacity: 0;
        transform: translateY(10px) scale(0.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@media (min-width: 640px) {
    .ch-modal { border-radius: 18px; }
}

.ch-drawer__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    padding: 1.1rem 1.2rem;
    border-bottom: 1px solid var(--ch-line);
    background: #fff;
    flex-shrink: 0;
}

.ch-drawer__title {
    margin: 0.2rem 0 0;
    font-size: 1.25rem;
    font-weight: 800;
    letter-spacing: -0.02em;
}

.ch-icon-btn {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 999px;
    border: 1px solid var(--ch-line);
    display: grid;
    place-items: center;
    background: #fff;
    flex-shrink: 0;
}

.ch-drawer__body {
    padding: 1.1rem 1.2rem 1.4rem;
    overflow-y: auto;
    flex: 1;
}

.ch-form-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 0.85rem;
}

.ch-form-grid--3,
.ch-form-grid--4 {
    grid-template-columns: 1fr;
}

@media (min-width: 640px) {
    .ch-form-grid { grid-template-columns: 1fr 1fr; }
    .ch-form-grid--3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .ch-form-grid--4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .ch-field--full { grid-column: 1 / -1; }
}

@media (min-width: 900px) {
    .ch-form-grid--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .ch-form-grid--4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .ch-field--span-2 { grid-column: span 2; }
}

.ch-drawer__foot {
    display: flex;
    flex-direction: column-reverse;
    gap: 0.55rem;
    margin-top: 1.25rem;
    padding-top: 1rem;
    border-top: 1px solid var(--ch-line);
}

@media (min-width: 640px) {
    .ch-drawer__foot {
        flex-direction: row;
        justify-content: flex-end;
    }
}
</style>
