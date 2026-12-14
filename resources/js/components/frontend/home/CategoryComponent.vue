<template>
    <div v-if="loading.isActive" class="sm:mb-10 min-h-[294px] sm:min-h-[410px]">
        <LoadingComponent :props="loading" :is-full-screen="false" skeleton="categories" :skeleton-count="6" />
    </div>
    <section v-else-if="categories.length > 0" class="sm:mb-10 homepage-categories-section">
        <div class="container">
            <h2 class="text-2xl sm:text-4xl font-bold mb-6 sm:mb-8">{{ $t('label.browse_by_categories')}}</h2>
            <Swiper dir="ltr" v-bind="rowTouch" :speed="rowSpeed" :loop="categories.length > 6" :navigation="true" :modules="modules" class="navigate-swiper homepage-touch-swiper" :breakpoints="breakpoints">
                <SwiperSlide v-for="(category, index) in categories" :key="category.id" class="mobile:!w-24 h-auto">
                    <router-link :to="{name: 'frontend.product', query:{ category: categorySlug(category) }}"
                                 class="category-card w-full h-full flex flex-col items-center gap-2 sm:gap-3 group">
                        <div class="category-card__media w-full aspect-square rounded-2xl overflow-hidden bg-[#fafafa] border border-gray-100 transition-shadow duration-200 group-hover:shadow-[0_4px_15px_rgba(0,0,0,0.05)] group-hover:border-primary/20">
                            <img v-if="category.thumb && !category.thumb.includes('default/category')" class="w-full h-full object-cover block" :src="category.thumb" :alt="category.name" width="252" height="252" :loading="index < 2 ? 'eager' : 'lazy'" decoding="async" fetchpriority="low"
                                @error="$event.target.src=$store.getters['frontendSetting/lists'].theme_logo; $event.target.classList.remove('object-cover'); $event.target.classList.add('object-contain', 'bg-white', 'p-4')">
                            <div v-else class="w-full h-full flex items-center justify-center bg-gray-50/50">
                                <img :src="$store.getters['frontendSetting/lists'].theme_logo" alt="" width="126" height="126" loading="lazy" decoding="async" class="w-1/2 h-1/2 object-contain opacity-40">
                            </div>
                        </div>
                        <span class="category-card__label text-xs sm:text-sm md:text-base font-bold capitalize text-center leading-snug line-clamp-2 min-h-[2.5em] group-hover:text-primary transition-colors duration-200 px-1">
                            {{ category.name }}
                        </span>
                    </router-link>
                </SwiperSlide>
            </Swiper>
        </div>
    </section>
</template>

<script>

import { Navigation } from 'swiper/modules';
import {Swiper, SwiperSlide} from 'swiper/vue';
import 'swiper/css';
import 'swiper/css/navigation';
import statusEnum from "../../../enums/modules/statusEnum";
import LoadingComponent from "../components/LoadingComponent";
import { homepageRowSwiperProps, HOMEPAGE_ROW_SWIPER_SPEED } from '../../../utils/homepageSwiper';


export default {
    name: "CategoryComponent",
    components: {
        Swiper,
        SwiperSlide,
        LoadingComponent
    },
    setup() {
        return {
            modules: [Navigation],
            rowTouch: homepageRowSwiperProps,
            rowSpeed: HOMEPAGE_ROW_SWIPER_SPEED,
        }
    },
    data() {
        return {
            loading: {
                isActive: false,
            },
            settings: {
                itemsToShow: 6,
                wrapAround: false,
                snapAlign: "start"
            },
            breakpoints: {
                0: {slidesPerView: 'auto', spaceBetween: 16},
                640: {slidesPerView: 4, spaceBetween: 24},
                768: {slidesPerView: 5, spaceBetween: 24},
                1024: {slidesPerView: 6, spaceBetween: 24}
            },
        }
    },
    computed: {
        categories: function () {
            return this.$store.getters["frontendProductCategory/lists"];
        },
    },
    methods: {
        // Guard against legacy corrupted slugs like "women-ringsNULL".
        categorySlug(category) {
            const raw = String(category?.slug || '').trim();
            return raw.replace(/NULL$/i, '').replace(/-+$/g, '') || raw;
        },
    },
    mounted() {
        if (this.categories.length > 0) {
            return;
        }
        this.loading.isActive = true;
        this.$store.dispatch("frontendProductCategory/lists", {
            paginate: 0,
            order_column: "id",
            order_type: "asc",
            parent_id: null,
            status: statusEnum.ACTIVE,
        }).then(() => {
            this.loading.isActive = false;
        }).catch(() => {
            this.loading.isActive = false;
        });
    },
    // Prefetch may finish before mount — clear skeleton if data already landed
    watch: {
        categories(list) {
            if (list?.length) {
                this.loading.isActive = false;
            }
        },
    },
}
</script>

