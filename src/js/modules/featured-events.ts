/**
 * Interactivity API Module - DAME Featured Events Carousel.
 *
 * Manages accessible horizontal slide navigation, pause on hover/focus,
 * and reduced-motion-aware autoplay for the [dame_featured_events] carousel.
 */

import { store, getContext } from '@wordpress/interactivity';

export interface FeaturedEventsContext {
	currentIndex: number;
	total: number;
	isPaused: boolean;
	autoplayMs: number;
	slideIndex?: number;
}

store('dame/featured-events', {
	state: {
		get trackTransform(): string {
			const ctx = getContext<FeaturedEventsContext>();
			const offset = (ctx.currentIndex || 0) * 100;
			return `translate3d(-${offset}%, 0, 0)`;
		},
		get isDotActive(): boolean {
			const ctx = getContext<FeaturedEventsContext>();
			return (
				typeof ctx.slideIndex === 'number' &&
				ctx.slideIndex === ctx.currentIndex
			);
		},
	},
	actions: {
		next(): void {
			const ctx = getContext<FeaturedEventsContext>();
			if (ctx.total <= 1) {
				return;
			}
			ctx.currentIndex = (ctx.currentIndex + 1) % ctx.total;
		},
		prev(): void {
			const ctx = getContext<FeaturedEventsContext>();
			if (ctx.total <= 1) {
				return;
			}
			ctx.currentIndex = (ctx.currentIndex - 1 + ctx.total) % ctx.total;
		},
		goTo(): void {
			const ctx = getContext<FeaturedEventsContext>();
			if (
				typeof ctx.slideIndex === 'number' &&
				ctx.slideIndex >= 0 &&
				ctx.slideIndex < ctx.total
			) {
				ctx.currentIndex = ctx.slideIndex;
			}
		},
		pause(): void {
			const ctx = getContext<FeaturedEventsContext>();
			ctx.isPaused = true;
		},
		resume(): void {
			const ctx = getContext<FeaturedEventsContext>();
			ctx.isPaused = false;
		},
	},
	callbacks: {
		initAutoplay(): () => void {
			const ctx = getContext<FeaturedEventsContext>();
			if (
				ctx.total <= 1 ||
				ctx.autoplayMs <= 0 ||
				(typeof window !== 'undefined' &&
					typeof window.matchMedia === 'function' &&
					window.matchMedia('(prefers-reduced-motion: reduce)').matches)
			) {
				return () => {};
			}

			const timerId = window.setInterval(() => {
				if (!ctx.isPaused && ctx.total > 1) {
					ctx.currentIndex = (ctx.currentIndex + 1) % ctx.total;
				}
			}, ctx.autoplayMs);

			return () => {
				window.clearInterval(timerId);
			};
		},
	},
});
