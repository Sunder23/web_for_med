import AOS from 'aos';
import 'aos/dist/aos.css';

import { initTitleScramble } from '@js/components/titleScramble.js';
import { logDebug } from '@js/utils/logDebug.js';

function fixAosBtnHover() {
	document
		.querySelectorAll('.button[data-aos], .wpcf7-submit[data-aos]')
		.forEach((el) => {
			el.addEventListener(
				'transitionend',
				() => {
					el.style.transition = 'background 0.3s ease-in-out';
					el.style.transitionDelay = '0ms';
				},
				{ once: true },
			);
		});
}

// AOS 2.3.4 measures element offsets once on startEvent (before images and
// fonts load) and again only on window resize. Sections above that grow
// afterwards (lazy images, fonts, sliders) leave the offsets of everything
// below stale, so a title lower on the page fades in far too late. Re-measure
// whenever the page height changes.
function refreshAosOnLayoutShift() {
	if (!('ResizeObserver' in window)) return;

	let frame = 0;
	let lastHeight = document.body.scrollHeight;
	const observer = new ResizeObserver(() => {
		if (frame) return;
		frame = window.requestAnimationFrame(() => {
			frame = 0;
			const height = document.body.scrollHeight;
			if (height === lastHeight) return;
			logDebug('[aos] refresh', { from: lastHeight, to: height });
			lastHeight = height;
			AOS.refresh();
		});
	});
	observer.observe(document.body);
	window.addEventListener('load', () => AOS.refresh(), { once: true });
}

export function initAos() {
	AOS.init({
		startEvent: 'DOMContentLoaded',
		// once: true
	});
	fixAosBtnHover();
	refreshAosOnLayoutShift();
}

export function initFooterCoverText() {
	const el = document.querySelector('.footer__cover-text');
	if (!el) return;

	const observer = new IntersectionObserver(
		(entries, obs) => {
			entries.forEach((entry) => {
				if (entry.isIntersecting) {
					obs.disconnect();
					initTitleScramble(el, 0.7);
				}
			});
		},
		{ threshold: 0.5 },
	);

	observer.observe(el);
}
export function initFooterCoverImageGlitch() {
	const el = document.querySelector('.footer__cover-image');
	if (!el) return;

	const observer = new IntersectionObserver(
		(entries) => {
			entries.forEach((entry) => {
				if (entry.isIntersecting) {
					observer.disconnect();

					setTimeout(() => {
						el.classList.remove('glitch');

						requestAnimationFrame(() => {
							el.classList.add('glitch');
						});
					}, 2500);
				}
			});
		},
		{ threshold: 0.7 },
	);

	observer.observe(el);
}
