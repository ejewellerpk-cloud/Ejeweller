<template>
    <div v-if="products.length > 0" class="product-list-root contents">
        <article
            v-for="(product, cardIndex) in products"
            :key="product.id"
            :data-card-product-id="product.id"
            class="product-card group p-1 sm:p-1.5 bg-white rounded-2xl border border-gray-200/80 shadow-[0_4px_16px_rgba(0,0,0,0.05)] duration-300 transition-all ease-out cursor-pointer relative isolate z-0 block"
            @touchstart.passive="onCardTouchStart(product.id, $event)"
            @touchend="onCardActivate(product, $event)"
            @click="onCardActivate(product, $event)"
            @mouseenter="onDesktopHoverEnter(product.id)"
            @mouseleave="onDesktopHoverLeave(product.id)"
        >
            <div class="relative overflow-hidden rounded-xl isolate">
                <div v-if="animatingWishlists[product.id]" class="absolute inset-0 flex items-center justify-center bg-black/10 z-30 pointer-events-none rounded-xl animate-fade-overlay">
                    <div class="w-16 h-16 rounded-full bg-white/95 flex items-center justify-center shadow-2xl animate-heart-burst">
                        <i class="lab-fill-heart text-primary text-3xl animate-heart-pulse"></i>
                    </div>
                </div>

                <div class="absolute top-2 left-2 z-30 flex flex-col gap-1 items-start pointer-events-none max-w-[calc(100%-3rem)]">
                    <span v-for="badge in getProductBadges(product)" :key="badge.key"
                        class="product-card-badge inline-flex items-center gap-0.5 font-extrabold rounded-full pointer-events-none max-w-full truncate"
                        :class="badgeClass(badge.type)">
                        <i v-if="badge.icon" :class="badge.icon" class="text-[8px] shrink-0"></i>
                        <span class="truncate">{{ badge.label }}</span>
                    </span>
                </div>

                <button
                    type="button"
                    @touchend.stop="onInstantAction($event, () => wishlist(product))"
                    @click.stop="onInstantAction($event, () => wishlist(product))"
                    :class="isWishlisted(product) ? 'lab-fill-heart text-primary animate-heart-pulse shadow-[0_4px_12px_rgba(255,92,0,0.45)]' : 'lab-line-heart text-secondary hover:text-primary hover:shadow-[0_4px_10px_rgba(0,0,0,0.1)]'"
                    class="product-card__wishlist-btn w-8 h-8 leading-8 rounded-full text-center text-lg shadow-badge absolute top-3 right-3 z-30 bg-white hover:scale-110 active:scale-95 transition-all duration-300 flex items-center justify-center"
                >
                </button>

                <button
                    type="button"
                    class="product-card__quick-view"
                    :aria-label="$t('label.quick_view')"
                    @touchend.stop="onInstantAction($event, () => openQuickView(product))"
                    @click.stop="onInstantAction($event, () => openQuickView(product))"
                >
                    <i class="fa-regular fa-eye"></i>
                    <span class="hidden sm:inline">{{ $t('label.quick_view') }}</span>
                </button>

                <div class="overflow-hidden rounded-xl w-full block relative aspect-[4/5] product-card-slider">
                    <Swiper v-if="hasMediaSlider(product)"
                        v-bind="cardSwiperProps"
                        :dir="'ltr'"
                        :pagination="false"
                        :loop="!cardMediaHasVideo(product)"
                        class="w-full h-full product-card-swiper"
                        @swiper="onSwiperReady($event, product.id)"
                        @slideChange="onCardSlideChange($event, product.id)"
                        @slideChangeTransitionEnd="onCardSlideChange($event, product.id)"
                        @sliderFirstMove="onSliderDragStart(product.id)"
                        @touchEnd="onSliderTouchEnd(product.id)">

                        <!-- Order: 1st image → video (2nd) → remaining images (all kept) -->
                        <SwiperSlide
                            v-for="(media, mediaIndex) in getCardMediaSlides(product)"
                            :key="`card-media-${product.id}-${media.type}-${mediaIndex}`"
                        >
                            <div v-if="media.type === 'image'" class="w-full h-full relative bg-gray-50">
                                <div class="absolute inset-0 flex items-center justify-center" v-if="!(cardIndex < 2 && mediaIndex === 0) && !loadedImages[product.id + '-img-' + media.imageIndex]">
                                    <div class="flex gap-1.5">
                                        <div class="w-2 h-2 bg-primary/40 rounded-full animate-bounce"></div>
                                        <div class="w-2 h-2 bg-primary/40 rounded-full animate-bounce" style="animation-delay: 0.15s"></div>
                                        <div class="w-2 h-2 bg-primary/40 rounded-full animate-bounce" style="animation-delay: 0.3s"></div>
                                    </div>
                                </div>
                                <img :src="media.url" alt="product"
                                    :loading="cardImageLoading(cardIndex, mediaIndex)"
                                    :fetchpriority="cardImagePriority(cardIndex, mediaIndex)"
                                    width="400" height="500"
                                    @load="onImageLoad(product.id + '-img-' + media.imageIndex)"
                                    @error="onImageError($event, product.id + '-img-' + media.imageIndex)"
                                    :class="cardImageVisible(product.id + '-img-' + media.imageIndex, cardIndex, mediaIndex) ? 'opacity-100' : 'opacity-0'"
                                    class="product-card__image w-full h-full object-cover transition-all duration-700 relative z-10 pointer-events-none bg-gray-50">
                            </div>
                            <div v-else class="w-full h-full relative">
                                <div class="w-full h-full bg-black relative aspect-[4/5]">
                                    <iframe v-if="isEmbedVideo(media.video)"
                                        :key="`card-embed-${product.id}-${mediaIndex}`"
                                        :src="shouldLoadCardVideo(product.id, mediaIndex) ? formatProductCardVideoLink(media.video) : ''"
                                        class="w-full h-full pointer-events-none"
                                        frameborder="0"
                                        allow="autoplay; encrypted-media; picture-in-picture"
                                        loading="lazy">
                                    </iframe>
                                    <video v-else
                                        :key="`card-video-${product.id}-${mediaIndex}`"
                                        data-card-video
                                        :src="shouldLoadCardVideo(product.id, mediaIndex) ? media.video.link : undefined"
                                        :poster="getVideoPosterForCard(media.video, product)"
                                        :autoplay="isCardVideoActive(product.id)"
                                        muted
                                        loop
                                        playsinline
                                        webkit-playsinline
                                        preload="none"
                                        class="w-full h-full object-cover pointer-events-none"
                                        @canplay="onCardVideoCanPlay(product.id, $event)">
                                    </video>
                                </div>
                            </div>
                        </SwiperSlide>
                    </Swiper>

                    <!-- Dots UI only: max 6 = 1st image → video icon → 4 more. All slides stay swipeable. -->
                    <div
                        v-if="hasMediaSlider(product)"
                        class="product-card-dots"
                        @click.stop
                        @touchend.stop
                    >
                        <button
                            v-for="(media, mediaIndex) in getCardDotSlides(product)"
                            :key="`card-dot-${product.id}-${mediaIndex}`"
                            type="button"
                            class="product-card-dot"
                            :class="{
                                'is-active': getCardActiveIndex(product.id) === mediaIndex,
                                'video-dot': media.type === 'video',
                            }"
                            :aria-label="media.type === 'video' ? 'video' : `image ${mediaIndex + 1}`"
                            @click.stop="goToCardSlide(product.id, mediaIndex)"
                            @touchend.stop="onInstantAction($event, () => goToCardSlide(product.id, mediaIndex))"
                        >
                            <svg v-if="media.type === 'video'" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                                <path d="M7 6v12l10-6z"/>
                            </svg>
                        </button>
                    </div>

                    <div v-else class="w-full h-full block relative bg-gray-50">
                        <template v-if="product.cover && !product.cover.includes('default/product')">
                            <div class="absolute inset-0 flex items-center justify-center" v-if="cardIndex >= 2 && !loadedImages[product.id + '-cover']">
                                <div class="flex gap-1.5">
                                    <div class="w-2 h-2 bg-primary/40 rounded-full animate-bounce"></div>
                                    <div class="w-2 h-2 bg-primary/40 rounded-full animate-bounce" style="animation-delay: 0.15s"></div>
                                    <div class="w-2 h-2 bg-primary/40 rounded-full animate-bounce" style="animation-delay: 0.3s"></div>
                                </div>
                            </div>
                            <img :src="product.cover" alt="product"
                                :loading="cardImageLoading(cardIndex, 0)"
                                :fetchpriority="cardImagePriority(cardIndex, 0)"
                                width="400" height="500"
                                @load="onImageLoad(product.id + '-cover')"
                                @error="onImageError($event, product.id + '-cover')"
                                :class="cardImageVisible(product.id + '-cover', cardIndex, 0) ? 'opacity-100' : 'opacity-0'"
                                class="product-card__image w-full h-full object-cover transition-all duration-700 relative z-10 pointer-events-none bg-gray-50">
                        </template>
                        <div v-else class="w-full h-full flex items-center justify-center bg-gray-50/50 absolute inset-0 z-10">
                            <img :src="$store.getters['frontendSetting/lists'].theme_logo" alt="logo" loading="lazy"
                                class="w-3/4 h-3/4 object-contain opacity-40 transition-all duration-700 pointer-events-none">
                        </div>
                    </div>
                </div>
            </div>

            <div class="px-1.5 sm:px-2 pt-2 overflow-hidden text-ellipsis product-card__body">
            <div class="product-card__actions flex items-center justify-between relative z-0">
                <div class="flex flex-col min-w-0">
                    <div class="flex flex-wrap items-baseline gap-1" v-if="hasActiveDiscount(product)">
                        <span class="text-lg sm:text-xl font-black text-primary leading-none">
                            {{ product.discounted_price }}
                        </span>
                        <span class="text-xs sm:text-sm font-semibold text-shopperz-red line-through leading-none">
                            {{ product.currency_price }}
                        </span>
                        <span v-if="discountPercentage(product) > 0"
                            class="text-[10px] sm:text-xs font-bold text-shopperz-red leading-none">
                            {{ discountPercentage(product) }}% OFF
                        </span>
                    </div>
                    <span class="text-lg sm:text-xl font-black text-primary leading-none" v-else>
                        {{ product.currency_price }}
                    </span>
                </div>

                <button
                    v-if="!isOutOfStock(product)"
                    type="button"
                    @touchend.stop="onInstantAction($event, () => addToCart(product))"
                    @click.stop="onInstantAction($event, () => addToCart(product))"
                    :title="product.variation_count > 0 ? ($t('label.choose_options') || 'Choose options') : ($t('button.add_to_cart') || 'Add to Cart')"
                    :class="animatingCartIds[product.id] ? 'animate-cart-bounce' : ''"
                    class="product-card__cart-btn w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-[#ff5c00] text-white flex items-center justify-center shadow-[0_3px_8px_rgba(255,92,0,0.15)] hover:scale-105 active:scale-95 transition-all duration-300 shrink-0"
                >
                    <i class="fa-solid fa-cart-plus text-white text-sm sm:text-base pointer-events-none"></i>
                </button>
                <span v-else-if="isOutOfStock(product)"
                    class="inline-flex items-center justify-center min-w-[4.5rem] sm:min-w-[5rem] h-9 sm:h-10 px-2 rounded-xl bg-gray-100 text-gray-600 text-[10px] sm:text-xs font-bold uppercase tracking-wide shrink-0 pointer-events-none">
                    {{ $t('label.sold_out') || 'Sold Out' }}
                </span>
            </div>

            <h3 class="product-card__title capitalize text-xs sm:text-sm font-semibold transition-all duration-300 mt-1.5 mb-1 text-gray-800 line-clamp-2 leading-snug">
                {{ product.name }}
            </h3>

            <div v-if="product.stock > 0 && product.stock <= 5" class="mt-1 mb-1">
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[10px] sm:text-[11px] font-bold text-red-600 bg-red-50 border border-red-100/50 animate-pulse w-full">
                    <i class="fa-solid fa-fire text-red-500"></i>
                    Only {{ product.stock }} Left in Stock!
                </span>
            </div>

            <div class="flex items-center gap-1.5 mt-1 text-[11px] text-gray-500 font-medium flex-nowrap overflow-hidden">
                <div class="flex items-center gap-1 shrink-0 min-w-0">
                    <div class="flex items-center gap-0.5 shrink-0" :aria-label="formatListProductRating(product) + ' out of 5'">
                        <i v-for="star in 5" :key="star"
                            :class="star <= getStarFillCount(product) ? 'fa-solid text-primary' : 'fa-regular text-gray-300'"
                            class="fa-star text-[9px] sm:text-[10px]"></i>
                    </div>
                    <span class="text-gray-900 font-bold whitespace-nowrap">{{ formatListProductRating(product) }}</span>
                    <span class="whitespace-nowrap">({{ getListReviewCount(product) }})</span>
                </div>
                <template v-if="getProductSoldCount(product) > 0">
                    <span class="text-gray-200 shrink-0">|</span>
                    <span class="whitespace-nowrap shrink-0">
                        <span class="text-gray-900 font-bold">{{ getProductSoldCount(product) }}</span> sold
                    </span>
                </template>
            </div>
            </div>
        </article>

        <ProductQuickViewModal
            :open="!!quickViewProduct"
            :list-product="quickViewProduct"
            @close="closeQuickView"
        />
    </div>
</template>

<script>
import starRating from "vue-star-rating";
import router from "../../../router";
import { Swiper, SwiperSlide } from 'swiper/vue';
import 'swiper/css';
import targetService from "../../../services/targetService";
import alertService from "../../../services/alertService";
import {
    discountPercentage as calcDiscountPercentage,
    hasActiveDiscount as calcHasActiveDiscount,
    withCartLinePricing,
} from "../../../utils/productOffer";
import {
    getDisplaySoldCount as calcDisplaySoldCount,
} from "../../../utils/productSoldCount";
import {
    getVideoPoster as resolveVideoPoster,
    formatProductCardVideoLink,
    isEmbedVideo,
    getYouTubeId,
} from "../../../utils/videoPoster";
import {
    getProductAverageRating,
    getStarFillCount,
    formatListProductRating,
    getListReviewCount,
} from "../../../utils/productRating";
import activityEnum from "../../../enums/modules/activityEnum";
import { trackWishlistToggle } from "../../../services/analyticsEcommerceBridge";
import ProductQuickViewModal from "./ProductQuickViewModal.vue";
import {
    productCardSwiperProps,
    isFinePointerDevice,
    isInteractiveCardTarget,
    readTouchPoint,
    createTouchSession,
    markSliderDragged,
    noteSliderTouchEnd,
    classifyTouchIntent,
    shouldSkipDuplicateClick,
    recordTouchNavigation,
    isProductCardInRail,
} from "../../../utils/productCardTouch";
import { onInstantAction } from "../../../utils/instantTap";

export default {
    name: "ProductListComponent",
    components: {
        starRating,
        Swiper,
        SwiperSlide,
        ProductQuickViewModal,
    },
    setup() {
        return {
            cardSwiperProps: productCardSwiperProps,
            onInstantAction,
        };
    },
    props: {
        products: {
            type: Array,
            default: () => [],
        },
        /** Homepage/listing: cover only — no nested media Swiper/video (Shopify-style lightness). */
        lite: {
            type: Boolean,
            default: false,
        },
    },
    data() {
        return {
            swiperInstances: {},
            cardActiveIndexes: {},
            touchSessions: {},
            touchNavTimestamps: {},
            animatingWishlists: {},
            animatingCartIds: {},
            localWishlist: JSON.parse(localStorage.getItem('local_wishlist') || '[]'),
            loadedImages: {},
            cardVideoActiveIds: {},
            quickViewProduct: null,
        }
    },
    computed: {
        setting() {
            return this.$store.getters['frontendSetting/lists'];
        },
    },
    methods: {
        onImageLoad(key) {
            this.loadedImages[key] = true;
        },
        onImageError(event, key) {
            this.loadedImages[key] = true;
            event.target.src = this.$store.getters['frontendSetting/lists'].theme_logo;
            event.target.classList.remove('object-cover');
            event.target.classList.add('object-contain', 'bg-white', 'p-4');
        },
        onSwiperReady(swiper, productId) {
            this.swiperInstances[productId] = swiper;
            this.setCardActiveIndex(productId, swiper?.realIndex ?? swiper?.activeIndex ?? 0);
            this.syncCardVideoPlayback(productId, swiper);
        },
        getCardActiveIndex(productId) {
            return this.cardActiveIndexes[productId] ?? 0;
        },
        setCardActiveIndex(productId, index) {
            this.cardActiveIndexes = { ...this.cardActiveIndexes, [productId]: index };
        },
        getCardRoot(productId) {
            return this.$el?.querySelector?.(`[data-card-product-id="${productId}"]`) || null;
        },
        scheduleCardVideoActivation(productId) {
            this.activateCardVideo(productId);
            window.setTimeout(() => this.playCardVideos(productId), 180);
        },
        onCardVideoCanPlay(productId, event) {
            if (!this.isCardVideoActive(productId)) {
                return;
            }

            const video = event.target;
            if (!video || video.paused === false) {
                return;
            }

            video.muted = true;
            const playPromise = video.play();
            if (playPromise?.catch) {
                playPromise.catch(() => {});
            }
        },
        getCardMediaSlides(product) {
            const slides = [];
            const previews = Array.isArray(product?.previews) ? product.previews.filter(Boolean) : [];
            const videos = Array.isArray(product?.videos) ? product.videos : [];

            // All media kept for swiper; order: 1st image → video → remaining images.
            if (previews.length > 0) {
                slides.push({ type: 'image', url: previews[0], imageIndex: 0 });
            }

            if (videos.length > 0) {
                slides.push({ type: 'video', video: videos[0] });
            }

            for (let i = 1; i < previews.length; i++) {
                slides.push({ type: 'image', url: previews[i], imageIndex: i });
            }

            return slides;
        },
        /**
         * Dot indicators only — never more than 6:
         * [1st image] [video play] [up to 4 more], regardless of total media count.
         */
        getCardDotSlides(product) {
            return this.getCardMediaSlides(product).slice(0, 6);
        },
        cardMediaHasVideo(product) {
            return Array.isArray(product?.videos) && product.videos.length > 0;
        },
        getVideoSlideIndex(product) {
            const slides = this.getCardMediaSlides(product);
            const videoIndex = slides.findIndex((slide) => slide.type === 'video');
            return videoIndex >= 0 ? videoIndex : null;
        },
        goToCardSlide(productId, index) {
            const swiper = this.swiperInstances[productId];
            if (!swiper || index == null || index < 0 || swiper.slides.length <= index) {
                return;
            }

            if (swiper.params.loop && typeof swiper.slideToLoop === 'function') {
                swiper.slideToLoop(index);
                return;
            }

            swiper.slideTo(index);
        },
        onCardSlideChange(swiper, productId) {
            this.setCardActiveIndex(productId, swiper?.realIndex ?? swiper?.activeIndex ?? 0);
            this.syncCardVideoPlayback(productId, swiper);
        },
        syncCardVideoPlayback(productId, swiper) {
            const product = this.products.find((item) => item.id === productId);
            if (!product?.videos?.length || !swiper) {
                return;
            }

            const videoIndex = this.getVideoSlideIndex(product);
            const activeIndex = swiper.params.loop ? swiper.realIndex : swiper.activeIndex;

            if (activeIndex === videoIndex) {
                this.scheduleCardVideoActivation(productId);
            } else {
                this.deactivateCardVideo(productId);
            }
        },
        isCardVideoActive(productId) {
            return !!this.cardVideoActiveIds[productId];
        },
        /** Only fetch video bytes when that slide is active or playback started — avoids multi‑MB homepage payload. */
        shouldLoadCardVideo(productId, mediaIndex) {
            if (this.isCardVideoActive(productId)) {
                return true;
            }
            return this.getCardActiveIndex(productId) === mediaIndex;
        },
        activateCardVideo(productId) {
            const product = this.products.find((item) => item.id === productId);
            if (!product?.videos?.length) {
                return;
            }

            this.cardVideoActiveIds = { ...this.cardVideoActiveIds, [productId]: true };
            this.$nextTick(() => {
                this.playCardVideos(productId);
                window.setTimeout(() => this.playCardVideos(productId), 120);
            });
        },
        deactivateCardVideo(productId) {
            if (!this.cardVideoActiveIds[productId]) {
                return;
            }

            const next = { ...this.cardVideoActiveIds };
            delete next[productId];
            this.cardVideoActiveIds = next;
            this.pauseCardVideos(productId);
        },
        playCardVideos(productId) {
            const root = this.getCardRoot(productId);
            if (!root) {
                return;
            }

            root.querySelectorAll('video[data-card-video]').forEach((video) => {
                video.muted = true;
                const playPromise = video.play();
                if (playPromise?.catch) {
                    playPromise.catch(() => {});
                }
            });
        },
        pauseCardVideos(productId) {
            const root = this.getCardRoot(productId);
            if (!root) {
                return;
            }

            root.querySelectorAll('video[data-card-video]').forEach((video) => {
                video.pause();
            });
        },
        hasMediaSlider(product) {
            if (this.lite) {
                return false;
            }
            return this.getCardMediaSlides(product).length > 1;
        },
        /**
         * Only the true ATF LCP candidate gets eager+high.
         * Second card stays eager on mobile 2-col but auto priority (Phase 4 LH guidance).
         */
        cardImageLoading(cardIndex, mediaIndex = 0) {
            return cardIndex < 2 && mediaIndex === 0 ? 'eager' : 'lazy';
        },
        cardImagePriority(cardIndex, mediaIndex = 0) {
            return cardIndex === 0 && mediaIndex === 0 ? 'high' : 'auto';
        },
        /** First-row images stay visible immediately (opacity gate delayed paint/CLS). */
        cardImageVisible(key, cardIndex, mediaIndex = 0) {
            if (cardIndex < 2 && mediaIndex === 0) {
                return true;
            }
            return !!this.loadedImages[key];
        },
        productRoute(product) {
            return { name: 'frontend.product.details', params: { slug: product.slug } };
        },
        prefetchProductDetails() {
            if (!this._detailChunkPrefetched) {
                this._detailChunkPrefetched = true;
                import('../product/ProductDetailsComponent.vue');
            }
        },
        getSwiperSlideIndex(productId) {
            const swiper = this.swiperInstances[productId];
            if (!swiper) {
                return null;
            }
            return swiper.realIndex ?? swiper.activeIndex ?? null;
        },
        onCardTouchStart(productId, event) {
            const point = readTouchPoint(event);
            if (!point) {
                return;
            }
            this.touchSessions[productId] = createTouchSession(
                point,
                this.getSwiperSlideIndex(productId)
            );
        },
        onSliderDragStart(productId) {
            const session = this.touchSessions[productId];
            markSliderDragged(session);
            if (session && session.startSlideIndex == null) {
                session.startSlideIndex = this.getSwiperSlideIndex(productId);
            }
        },
        onSliderTouchEnd(productId) {
            noteSliderTouchEnd(
                this.touchSessions[productId],
                this.getSwiperSlideIndex(productId)
            );
        },
        onCardActivate(product, event) {
            if (isInteractiveCardTarget(event.target)) {
                return;
            }

            // Browser cancelled the gesture (often for scroll) — never open PDP.
            if (event.type === 'touchcancel') {
                recordTouchNavigation(product.id, this.touchNavTimestamps);
                delete this.touchSessions[product.id];
                return;
            }

            if (event.type === 'touchend') {
                const endPoint = readTouchPoint(event);
                const session = this.touchSessions[product.id];
                const intent = classifyTouchIntent(session, endPoint, {
                    inRail: isProductCardInRail(event.currentTarget),
                });

                if (intent === 'tap') {
                    recordTouchNavigation(product.id, this.touchNavTimestamps);
                    if (event.cancelable) {
                        event.preventDefault();
                    }
                    delete this.touchSessions[product.id];
                    this.navigateToProduct(product);
                    return;
                }

                // Swipe/scroll: suppress ghost click so a mid-gesture lift cannot open PDP.
                if (intent === 'swipe' || intent === 'scroll') {
                    recordTouchNavigation(product.id, this.touchNavTimestamps);
                }
                // unknown: leave click fallback alive (no recordTouchNavigation).
                delete this.touchSessions[product.id];
                return;
            }

            if (event.type === 'click') {
                if (shouldSkipDuplicateClick(product.id, this.touchNavTimestamps)) {
                    event.preventDefault();
                    return;
                }
                this.navigateToProduct(product);
            }
        },
        navigateToProduct(product) {
            this.prefetchProductDetails();
            this.$router.push(this.productRoute(product));
        },
        onDesktopHoverEnter(productId) {
            if (!isFinePointerDevice()) {
                return;
            }
            const product = this.products.find((item) => item.id === productId);
            if (product?.videos?.length) {
                this.goToCardSlide(productId, this.getVideoSlideIndex(product));
                this.scheduleCardVideoActivation(productId);
            } else if (product) {
                this.goToCardSlide(productId, 1);
            }
            this.prefetchProductDetails();
        },
        onDesktopHoverLeave(productId) {
            if (!isFinePointerDevice()) {
                return;
            }
            const product = this.products.find((item) => item.id === productId);
            if (product?.videos?.length) {
                this.deactivateCardVideo(productId);
                this.goToCardSlide(productId, 0);
            } else if (product) {
                this.goToCardSlide(productId, 0);
            }
        },
        isWishlisted(product) {
            if (!product) return false;
            if (this.$store.getters.authStatus) {
                return product.wishlist;
            }
            return this.localWishlist.includes(product.id);
        },
        wishlist: function (product) {
            const currentStatus = this.isWishlisted(product);
            const nextStatus = !currentStatus;
            
            if (this.$store.getters.authStatus) {
                this.$store.dispatch("frontendWishlist/toggle", {
                    product_id: product.id,
                    toggle: nextStatus
                }).then((res) => {
                    if (nextStatus) {
                        this.animatingWishlists[product.id] = true;
                        setTimeout(() => {
                            this.animatingWishlists[product.id] = false;
                        }, 800);
                    }
                    product.wishlist = nextStatus;
                }).catch((err) => {
                    if (err.response && err.response.status === 401) {
                        product.wishlist = false;
                        localStorage.setItem('pending_wishlist_product_id', product.id);
                        router.push({ name: "auth.login" });
                    }
                });
            } else {
                // Guest logic!
                let localWish = JSON.parse(localStorage.getItem('local_wishlist') || '[]');
                const prodId = product.id;
                if (localWish.includes(prodId)) {
                    localWish = localWish.filter(id => id !== prodId);
                } else {
                    localWish.push(prodId);
                    this.animatingWishlists[product.id] = true;
                    setTimeout(() => {
                        this.animatingWishlists[product.id] = false;
                    }, 800);
                }
                localStorage.setItem('local_wishlist', JSON.stringify(localWish));
                this.localWishlist = localWish;
                trackWishlistToggle(
                    { id: product.id, product_id: product.id, sku: product.sku },
                    localWish.includes(prodId)
                );
            }
        },
        getYouTubeId,
        formatProductCardVideoLink,
        isEmbedVideo,
        getProductSoldCount(product) {
            return calcDisplaySoldCount(product);
        },
        getVideoPosterForCard(video, product) {
            return resolveVideoPoster(video, product.previews?.[0] || product.cover || '');
        },
        getProductAverageRating,
        getStarFillCount,
        formatListProductRating,
        getListReviewCount,
        hasActiveDiscount(product) {
            return calcHasActiveDiscount(product);
        },
        showSaleBadge(product) {
            return calcHasActiveDiscount(product);
        },
        discountPercentage(product) {
            return calcDiscountPercentage(product);
        },
        buyNow: function (product) {
            if (product.variation_count > 0) {
                this.openQuickView(product);
            } else {
                // Increment social proof sold count
                if (product.id) {
                    const storageKey = 'sold_count_' + product.id;
                    let count = this.getProductSoldCount(product) + 1;
                    localStorage.setItem(storageKey, count);
                }

                this.$store.dispatch("frontendCart/lists", withCartLinePricing({
                    name: product.name,
                    product_id: product.id,
                    image: product.cover,
                    variation_names: '',
                    variation_id: null,
                    sku: product.sku,
                    stock: product.stock,
                    taxes: product.taxes,
                    shipping: product.shipping,
                    quantity: 1,
                    maximum_purchase_quantity: product.maximum_purchase_quantity,
                    in_baskets: product.in_baskets || 0,
                    bought_last_24_hours: product.bought_last_24_hours || 0,
                    actual_sales: product.actual_sales || 0,
                    skipCartDrawer: true,
                }, product)).then((res) => {
                    this.$router.push({ name: "frontend.checkout.checkout" });
                }).catch((err) => {
                    if (err && err.message === "stockOut") {
                        alertService.error("This product is out of stock!");
                    } else if (err && err.message === "maximum_quantity") {
                        alertService.error("Maximum purchase quantity reached!");
                    }
                });
            }
        },
        isOutOfStock: function (product) {
            if (!product) return false;
            const siteShow = this.setting?.site_show_stock_out;
            if (siteShow !== undefined && siteShow !== null && parseInt(siteShow, 10) !== activityEnum.ENABLE) {
                return false;
            }
            return parseInt(product.stock, 10) <= 0;
        },
        getProductBadges: function (product) {
            if (!product) return [];
            const candidates = [];
            if (product.is_last_day_of_sale) {
                candidates.push({ key: 'last_day', type: 'last_day', label: 'Last day', icon: null });
            }
            if (product.flash_sale) {
                candidates.push({ key: 'flash', type: 'flash', label: this.$t('label.flash_sale'), icon: null });
            }
            if (this.showSaleBadge(product)) {
                candidates.push({
                    key: 'sale',
                    type: 'sale',
                    label: `${this.discountPercentage(product)}% OFF`,
                    icon: 'fa-solid fa-tags',
                });
            }
            if (this.isTrending(product)) {
                candidates.push({ key: 'hot', type: 'hot', label: 'HOT', icon: 'fa-solid fa-fire-flame-curved' });
            }
            if (this.isNew(product)) {
                candidates.push({ key: 'new', type: 'new', label: 'NEW', icon: 'fa-solid fa-sparkles' });
            }
            return candidates.slice(0, 2);
        },
        badgeClass: function (type) {
            const map = {
                new: 'bg-blue-500 text-white shadow-[0_2px_8px_rgba(59,130,246,0.25)]',
                hot: 'bg-orange-500 text-white shadow-[0_2px_8px_rgba(249,115,22,0.25)]',
                sale: 'bg-primary text-white shadow-[0_2px_8px_rgba(255,92,0,0.2)]',
                flash: 'bg-secondary text-white capitalize',
                last_day: 'bg-red-600 text-white animate-pulse',
            };
            return map[type] || 'bg-gray-600 text-white';
        },
        openQuickView: function (product) {
            if (!product?.slug) {
                return;
            }
            this.quickViewProduct = product;
        },
        closeQuickView: function () {
            this.quickViewProduct = null;
        },
        addToCart: function (product) {
            if (this.isOutOfStock(product)) {
                alertService.error(this.$t('message.out_of_stock') || 'This item is out of stock!');
                return;
            }
            if (product.variation_count > 0) {
                this.openQuickView(product);
                return;
            }

            // Increment social proof sold count (exact logic from ProductDetailsComponent)
            if (product.id) {
                const storageKey = 'sold_count_' + product.id;
                let count = this.getProductSoldCount(product) + 1;
                localStorage.setItem(storageKey, count);
            }

            const productPayload = withCartLinePricing({
                name: product.name,
                product_id: product.id,
                image: product.cover,
                variation_names: '',
                variation_id: null,
                sku: product.sku,
                stock: product.stock,
                taxes: product.taxes,
                shipping: product.shipping,
                quantity: 1,
                maximum_purchase_quantity: product.maximum_purchase_quantity,
                in_baskets: product.in_baskets || 0,
                bought_last_24_hours: product.bought_last_24_hours || 0,
                actual_sales: product.actual_sales || 0,
            }, product);

            // Dispatch to cart (exact pattern from ProductDetailsComponent else branch)
            this.animatingCartIds[product.id] = true;
            setTimeout(() => {
                this.animatingCartIds[product.id] = false;
            }, 600);

            this.$store.dispatch("frontendCart/lists", productPayload).catch((err) => {
                if (err && err.message === "stockOut") {
                    alertService.error(this.$t('message.out_of_stock') || "This product is out of stock!");
                } else {
                    alertService.error(this.$t('message.maximum_quantity') || "Maximum purchase quantity reached!");
                }
            });
        },
        shareProductCard: function (product) {
            const shareUrl = window.location.origin + '/product/' + product.slug;
            const shareData = {
                title: product.name,
                text: product.name,
                url: shareUrl
            };
            
            if (navigator.share) {
                navigator.share(shareData)
                    .then(() => {})
                    .catch((err) => {});
            } else {
                navigator.clipboard.writeText(shareUrl).then(() => {
                    alertService.success("Product link copied to clipboard!");
                }).catch(() => {
                    alertService.error("Failed to copy link.");
                });
            }
        },
        isNew: function (product) {
            if (!product || !product.created_at) return false;
            const createdAt = new Date(product.created_at);
            const now = new Date();
            const diffTime = Math.abs(now - createdAt);
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
            return diffDays <= 7;
        },
        isTrending: function (product) {
            if (!product) return false;
            if (product.is_last_day_of_sale) return false;
            const salesCount = this.getProductSoldCount(product);
            const isHighlyRated = product.rating_star_count > 0 && (product.rating_star / product.rating_star_count) >= 4.5;
            
            // It's trending if it has simulated or actual sales over 150 OR high rating with some sales
            return salesCount >= 150 || (isHighlyRated && salesCount >= 50);
        }
    }
}
</script>

<style scoped>
.product-card {
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
    isolation: isolate;
    z-index: 0;
}

.product-card__body,
.product-card__actions,
.product-card__cart-btn {
    position: relative;
    z-index: 0;
}

@media (hover: hover) and (pointer: fine) {
    .product-card:hover {
        transform: translateY(-0.375rem);
        border-color: rgb(255 92 0 / 0.4);
        box-shadow: 0 16px 32px rgb(255 92 0 / 0.08);
    }

    .product-card:hover .product-card__image {
        transform: scale(1.05);
    }

    .product-card:hover .product-card__title {
        color: #ff5c00;
    }
}

.product-card__image {
    transform: scale(1);
}

.product-card-slider {
    touch-action: pan-y pinch-zoom;
    -webkit-tap-highlight-color: transparent;
}

.product-card-swiper {
    touch-action: pan-y pinch-zoom;
}

.product-card-badge {
    font-size: 9px;
    line-height: 1.1;
    padding: 3px 7px;
}

@media (min-width: 640px) {
    .product-card-badge {
        font-size: 10px;
        padding: 4px 8px;
    }
}

.product-card-dots {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 8px;
    z-index: 20;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    pointer-events: none;
    opacity: 0;
    transition: opacity 0.3s ease;
}

.group:hover .product-card-dots {
    opacity: 1;
}

@media (hover: none), (pointer: coarse) {
    .product-card-dots {
        opacity: 1;
    }
}

@media (max-width: 640px) {
    .product-card-dots {
        opacity: 1;
    }
}

.product-card-dot {
    pointer-events: auto;
    appearance: none;
    border: 0;
    padding: 0;
    margin: 0;
    background: #ff5c00;
    width: 6px;
    height: 6px;
    border-radius: 50%;
    opacity: 0.6;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.4);
    transition: all 0.3s ease;
    position: relative;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.product-card-dot::before {
    content: '';
    position: absolute;
    inset: -4px;
}

.product-card-dot.is-active {
    opacity: 1;
    width: 16px;
    border-radius: 4px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.5);
}

.product-card-dot.video-dot {
    background: rgba(255, 92, 0, 0.55);
    width: 14px;
    height: 14px;
    border-radius: 50%;
    padding: 2px;
    opacity: 0.85;
}

.product-card-dot.video-dot svg {
    width: 8px;
    height: 8px;
    fill: white;
    display: block;
    margin-left: 1px;
}

.product-card-dot.video-dot.is-active {
    background: #ff5c00;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    opacity: 1;
}

.animate-heart-pulse {
    animation: heartPulse 0.45s cubic-bezier(0.175, 0.885, 0.32, 1.275) both;
}

.animate-fade-overlay {
    animation: fadeOverlay 0.8s ease-in-out forwards;
}

.animate-heart-burst {
    animation: heartBurst 0.8s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
}

@keyframes fadeOverlay {
    0% { opacity: 0; }
    15% { opacity: 1; }
    75% { opacity: 1; }
    100% { opacity: 0; }
}

@keyframes heartBurst {
    0% { transform: scale(0.3); opacity: 0; }
    25% { transform: scale(1.1); opacity: 1; }
    35% { transform: scale(0.95); }
    75% { transform: scale(1); opacity: 1; }
    100% { transform: scale(0.8); opacity: 0; }
}

@keyframes heartPulse {
    0% {
        transform: scale(1);
    }
    35% {
        transform: scale(1.45);
    }
    70% {
        transform: scale(0.85);
    }
    100% {
        transform: scale(1);
    }
}

.product-card__wishlist-btn {
    touch-action: manipulation;
    -webkit-tap-highlight-color: transparent;
}

.product-card__cart-btn {
    touch-action: manipulation;
    -webkit-tap-highlight-color: transparent;
    z-index: 5;
}

.product-card__quick-view {
    position: absolute;
    left: 50%;
    bottom: 0.5rem;
    transform: translateX(-50%);
    z-index: 25;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    min-height: 2rem;
    padding: 0 0.75rem;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.96);
    border: 1px solid rgba(0, 0, 0, 0.06);
    color: #111827;
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.01em;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.12);
    opacity: 0;
    pointer-events: none;
    touch-action: manipulation;
    -webkit-tap-highlight-color: transparent;
    transition: opacity 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
}

.product-card__quick-view:active {
    transform: translateX(-50%) scale(0.97);
}

/* Desktop only: Quick View on hover so mobile taps open the product */
@media (hover: hover) and (pointer: fine) {
    .product-card.group:hover .product-card__quick-view {
        opacity: 1;
        pointer-events: auto;
        transform: translateX(-50%) translateY(0);
    }
}

.animate-cart-bounce {
    animation: cartBounce 0.55s ease-out;
}

@keyframes cartBounce {
    0% { transform: scale(1); }
    30% { transform: scale(1.2) rotate(-8deg); }
    55% { transform: scale(0.92) rotate(4deg); }
    100% { transform: scale(1) rotate(0deg); }
}
</style>