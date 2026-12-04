/**
 * Product card touch + swiper behaviour.
 *
 * Tap      → open product detail immediately
 * Swipe    → change image / video slide (only when slide actually changes or clear horizontal drag)
 * Scroll   → page scrolls vertically (no navigation)
 */

export const TAP_SLOP_PX = 14;
export const SCROLL_SLOP_PX = 24;
export const SWIPE_SLOP_PX = 18;
/** Horizontal pans inside native product rails (homepage sections). */
export const RAIL_PAN_SLOP_PX = 8;
export const TOUCH_NAV_DEDUPE_MS = 400;

/** Nested swiper inside product cards — threshold must match SWIPE_SLOP_PX. */
export const productCardSwiperProps = {
    nested: true,
    followFinger: true,
    touchRatio: 1,
    touchAngle: 35,
    threshold: SWIPE_SLOP_PX,
    touchStartPreventDefault: false,
    passiveListeners: true,
    touchReleaseOnEdges: true,
    resistanceRatio: 0.85,
    longSwipes: true,
    longSwipesMs: 240,
    shortSwipes: true,
    preventInteractionOnTransition: false,
    simulateTouch: true,
    allowTouchMove: true,
    slideToClickedSlide: false,
    preventClicks: true,
    preventClicksPropagation: true,
};

export function isFinePointerDevice() {
    return window.matchMedia('(hover: hover) and (pointer: fine)').matches;
}

export function isInteractiveCardTarget(target) {
    return Boolean(target?.closest?.('button, a, .swiper-pagination, .product-card-dots, .product-card__quick-view'));
}

export function readTouchPoint(event) {
    const touch = event.changedTouches?.[0] || event.touches?.[0];
    if (!touch) {
        return null;
    }
    return { x: touch.clientX, y: touch.clientY };
}

export function createTouchSession(startPoint, startSlideIndex = null) {
    return {
        startX: startPoint.x,
        startY: startPoint.y,
        sliderDragged: false,
        startSlideIndex,
        endSlideIndex: null,
    };
}

export function markSliderDragged(session) {
    if (session) {
        session.sliderDragged = true;
    }
}

/** Capture final slide index; do not block navigation on micro-drags alone. */
export function noteSliderTouchEnd(session, endSlideIndex = null) {
    if (!session) {
        return;
    }
    if (endSlideIndex != null) {
        session.endSlideIndex = endSlideIndex;
    }
}

export function classifyTouchIntent(session, endPoint, options = {}) {
    if (!session || !endPoint) {
        return 'unknown';
    }

    const dx = endPoint.x - session.startX;
    const dy = endPoint.y - session.startY;
    const absX = Math.abs(dx);
    const absY = Math.abs(dy);
    const inRail = Boolean(options.inRail);

    const slideChanged =
        session.startSlideIndex != null
        && session.endSlideIndex != null
        && session.startSlideIndex !== session.endSlideIndex;

    // Swiper already consumed the gesture — never treat as product tap.
    if (session.sliderDragged || slideChanged) {
        return 'swipe';
    }

    if (absY >= SCROLL_SLOP_PX && absY > absX) {
        return 'scroll';
    }

    if (absX >= SWIPE_SLOP_PX && absX > absY) {
        return 'swipe';
    }

    // Homepage rails scroll with smaller pans than card swipe slop.
    if (inRail && absX >= RAIL_PAN_SLOP_PX && absX > absY) {
        return 'swipe';
    }

    // Only near-zero movement counts as a tap; mid-range gestures stay unknown
    // so synthetic click can still open when touch classification is ambiguous.
    if (absX <= TAP_SLOP_PX && absY <= TAP_SLOP_PX) {
        return 'tap';
    }

    return 'unknown';
}

export function shouldOpenProductFromTouch(session, endPoint, options = {}) {
    return classifyTouchIntent(session, endPoint, options) === 'tap';
}

export function isProductCardInRail(target) {
    return Boolean(
        target?.closest?.(
            '.homepage-product-rail, .related-marquee-viewport, .related-marquee-item, [data-product-rail]'
        )
    );
}

export function shouldSkipDuplicateClick(productId, navTimestamps) {
    const lastTouchNav = navTimestamps[productId];
    return lastTouchNav && Date.now() - lastTouchNav < TOUCH_NAV_DEDUPE_MS;
}

/** Mark that a touch gesture was handled so the synthetic click is ignored. */
export function recordTouchNavigation(productId, navTimestamps) {
    navTimestamps[productId] = Date.now();
}
