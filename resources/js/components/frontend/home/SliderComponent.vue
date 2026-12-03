<template>
    <LoadingComponent v-if="showSkeleton" :props="loading" :is-full-screen="false" skeleton="hero" />
    <section v-else-if="sliders.length > 0" class="hero-banner-section mb-10 sm:mb-12" ref="heroSection">
        <div class="container">
            <div class="hero-banner-shell overflow-hidden rounded-2xl border border-gray-100 bg-gray-50">
                <!-- Static first slide paints immediately (matches SSR boot hero) before Swiper hydrates -->
                <div v-if="!swiperReady" class="hero-banner-frame">
                    <img
                        class="hero-banner-image w-full h-full object-cover block"
                        :src="heroSrc(sliders[0])"
                        :srcset="heroSrcset(sliders[0])"
                        :sizes="heroSizes"
                        :alt="sliders[0].title || 'banner'"
                        width="900"
                        height="320"
                        loading="eager"
                        fetchpriority="high"
                        decoding="sync"
                        @load="onLcpImageReady"
                        @error="onLcpImageReady"
                    >
                </div>
                <Swiper
                    v-else
                    dir="ltr"
                    v-bind="heroTouch"
                    :slides-per-view="1"
                    :speed="heroSpeed"
                    :loop="sliders.length > 1"
                    effect="fade"
                    :fadeEffect="{ crossFade: true }"
                    :navigation="sliders.length > 1"
                    :pagination="sliders.length > 1 ? { clickable: true } : false"
                    :autoplay="sliders.length > 1 ? { delay: 4000, disableOnInteraction: false } : false"
                    :modules="modules"
                    class="banner-swiper homepage-touch-swiper"
                    @swiper="onSwiper"
                >
                    <SwiperSlide v-for="(slider, index) in sliders" :key="slider.id">
                        <router-link v-if="slider.link" :to="slider.link" class="block w-full hero-banner-frame">
                            <img
                                class="hero-banner-image w-full h-full object-cover block"
                                :src="heroSrc(slider)"
                                :srcset="index === 0 ? heroSrcset(slider) : undefined"
                                :sizes="index === 0 ? heroSizes : undefined"
                                :alt="slider.title || 'banner'"
                                v-bind="heroImageAttrs(index)"
                                @load="index === 0 ? onLcpImageReady() : null"
                            >
                        </router-link>
                        <div v-else class="w-full hero-banner-frame">
                            <img
                                class="hero-banner-image w-full h-full object-cover block"
                                :src="heroSrc(slider)"
                                :srcset="index === 0 ? heroSrcset(slider) : undefined"
                                :sizes="index === 0 ? heroSizes : undefined"
                                :alt="slider.title || 'banner'"
                                v-bind="heroImageAttrs(index)"
                                @load="index === 0 ? onLcpImageReady() : null"
                            >
                        </div>
                    </SwiperSlide>
                </Swiper>
            </div>
        </div>
    </section>
</template>

<script>
import 'swiper/css';
import 'swiper/css/effect-fade';
import {Navigation, Pagination, Autoplay, EffectFade} from 'swiper/modules';
import {Swiper, SwiperSlide} from 'swiper/vue';
import statusEnum from "../../../enums/modules/statusEnum";
import LoadingComponent from "../components/LoadingComponent";
import { homepageHeroSwiperProps, HOMEPAGE_HERO_SWIPER_SPEED } from '../../../utils/homepageSwiper';

export default {
    name: "SliderComponent",
    components: {
        Swiper,
        SwiperSlide,
        LoadingComponent
    },
    setup() {
        return {
            modules: [Navigation, Pagination, Autoplay, EffectFade],
            heroTouch: homepageHeroSwiperProps,
            heroSpeed: HOMEPAGE_HERO_SWIPER_SPEED,
        }
    },
    data() {
        return {
            loading: {
                isActive: false
            },
            swiperReady: false,
            lcpSignaled: false,
            sliderProps: {
                search: {
                    paginate: 0,
                    order_column: 'id',
                    order_type: 'desc',
                    status: statusEnum.ACTIVE
                }
            }
        }
    },
    computed: {
        sliders: function () {
            return this.$store.getters['frontendSlider/lists'];
        },
        showSkeleton: function () {
            return this.loading.isActive && this.sliders.length === 0;
        },
        heroSizes() {
            return '(max-width: 640px) 100vw, 1200px';
        },
    },
    created() {
        if (this.sliders.length > 0) {
            return;
        }
        this.loading.isActive = true;
        this.$store.dispatch("frontendSlider/lists", this.sliderProps.search).then(() => {
            this.loading.isActive = false;
        }).catch(() => {
            this.loading.isActive = false;
        });
    },
    mounted() {
        // Reveal full Vue chrome as soon as this frame paints (nav + categories visible).
        this.$nextTick(() => {
            requestAnimationFrame(() => this.onLcpImageReady());
        });
        // Upgrade to Swiper after idle so static→carousel does not flash the first viewport.
        const enable = () => {
            if (this.sliders.length > 1) {
                this.swiperReady = true;
            } else if (this.sliders.length === 1) {
                // Single slide: keep static image — no Swiper cost.
                this.swiperReady = false;
            }
        };
        if (typeof requestIdleCallback === 'function') {
            requestIdleCallback(enable, { timeout: 1800 });
        } else {
            setTimeout(enable, 400);
        }
        // Safety: never leave boot overlay forever.
        setTimeout(() => this.onLcpImageReady(), 2000);
    },
    beforeUnmount() {
        this.onLcpImageReady();
    },
    methods: {
        onSwiper() {
            // Swiper ready — overlay already cleared on first paint.
        },
        onLcpImageReady() {
            if (this.lcpSignaled) {
                return;
            }
            this.lcpSignaled = true;
            document.documentElement.classList.add('hero-lcp-ready');
        },
        heroSrc(slider) {
            return slider?.mobile_image || slider?.image || '';
        },
        heroSrcset(slider) {
            const mobile = slider?.mobile_image;
            const desktop = slider?.image;
            if (mobile && desktop && mobile !== desktop) {
                return `${mobile} 900w, ${desktop} 1689w`;
            }
            return undefined;
        },
        heroImageAttrs(index) {
            if (index === 0) {
                return {
                    loading: 'eager',
                    fetchpriority: 'high',
                    decoding: 'async',
                    width: 900,
                    height: 320,
                };
            }
            // Below-first slides: lazy + no srcset desktop bytes until needed
            return {
                loading: 'lazy',
                decoding: 'async',
                width: 900,
                height: 320,
                fetchpriority: 'low',
            };
        },
    },
}
</script>

<style scoped>
.hero-banner-shell {
    aspect-ratio: 1689 / 600;
    width: 100%;
    min-height: 0;
}

.hero-banner-frame {
    aspect-ratio: 1689 / 600;
    width: 100%;
    overflow: hidden;
    contain: layout paint;
}

.hero-banner-image {
    display: block;
    width: 100%;
    height: 100%;
}

.banner-swiper :deep(.swiper-pagination) {
    bottom: 1rem !important;
    position: absolute;
}

@media (min-width: 640px) {
    .banner-swiper :deep(.swiper-pagination) {
        bottom: 1.25rem !important;
    }
}
</style>
