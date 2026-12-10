import Swiper from 'swiper';
import { Navigation, Pagination } from 'swiper/modules';
import 'swiper/css';

// `root` scopes the lookup so the editor canvas can init each block preview
// on its own (see editor-section-blocks.js). Returns the Swiper instance.
export function initTestimonialsSlider(root = document) {
	const sliderEl = root.querySelector('[data-testimonials-slider]');

	if (!sliderEl || sliderEl.swiper) {
		return sliderEl?.swiper ?? null;
	}

	return new Swiper(sliderEl, {
		modules: [Navigation, Pagination],
		slidesPerView: 1,
		spaceBetween: 10,
		navigation: {
			prevEl: root.querySelector('[data-testimonials-prev]'),
			nextEl: root.querySelector('[data-testimonials-next]'),
		},
		pagination: {
			el: root.querySelector('[data-testimonials-dots]'),
			clickable: true,
			bulletClass: 'testimonials__dot',
			bulletActiveClass: 'is-active',
			renderBullet(index, className) {
				return `<button class="${className}" type="button" aria-label="Go to slide ${index + 1}"></button>`;
			},
		},
		breakpoints: {
			766: {
				slidesPerView: 2,
				spaceBetween: 24,
			},
			1024: {
				slidesPerView: 3,
				spaceBetween: 24,
			},
		},
	});
}
