<template>
    <div ref="root" class="homepage-deferred-section" :style="rootStyle">
        <slot v-if="visible" />
        <div v-else class="homepage-deferred-placeholder" :style="placeholderStyle" aria-hidden="true"></div>
    </div>
</template>

<script>
export default {
    name: "DeferUntilVisible",
    props: {
        /** px before entering viewport to start mounting */
        rootMargin: {
            type: String,
            default: "200px 0px",
        },
        minHeight: {
            type: String,
            default: "1px",
        },
    },
    data() {
        return {
            visible: typeof IntersectionObserver === "undefined",
            /** Keep reserved height until async child has had a chance to paint. */
            settled: typeof IntersectionObserver === "undefined",
            observer: null,
            settleTimer: null,
        };
    },
    computed: {
        placeholderStyle() {
            return { minHeight: this.minHeight };
        },
        rootStyle() {
            // Avoid 140px → 0 → skeleton → content CLS when the slot mounts empty.
            if (this.settled) {
                return undefined;
            }
            return { minHeight: this.minHeight };
        },
    },
    watch: {
        visible(now) {
            if (!now) {
                return;
            }
            this.scheduleSettle();
        },
    },
    mounted() {
        if (this.visible) {
            this.scheduleSettle();
            return;
        }
        this.observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    this.visible = true;
                    this.teardown();
                }
            },
            { root: null, rootMargin: this.rootMargin, threshold: 0.01 }
        );
        this.observer.observe(this.$refs.root);
    },
    beforeUnmount() {
        this.teardown();
        if (this.settleTimer) {
            clearTimeout(this.settleTimer);
            this.settleTimer = null;
        }
    },
    methods: {
        scheduleSettle() {
            if (this.settleTimer) {
                clearTimeout(this.settleTimer);
            }
            // Allow async chunk + skeleton/content to mount before releasing the floor.
            this.settleTimer = setTimeout(() => {
                this.settled = true;
                this.settleTimer = null;
            }, 450);
        },
        teardown() {
            if (this.observer) {
                this.observer.disconnect();
                this.observer = null;
            }
        },
    },
};
</script>
