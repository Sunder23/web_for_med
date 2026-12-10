import { logDebug } from '@js/utils/logDebug.js';

// Card content slides up from below the card edge when the card enters the
// viewport (like prjctr.com course cards): the card clips its content, the
// direct children start one card height lower and transparent, then move to
// place (1s, cubic-bezier(0.5, 0, 0, 1) — see the SCSS). Runs once per card.
//
// The hidden state exists only while `.is-reveal-pending` is set by this
// script, so without JS (and in the block editor) the cards are just shown.

const PENDING = 'is-reveal-pending';
const REVEALED = 'is-revealed';
const STAGGER_MS = 100;

function setOffset(card) {
	card.style.setProperty('--card-reveal-y', `${card.offsetHeight}px`);
}

export function initCardReveal(selector) {
	const cards = [...document.querySelectorAll(selector)];
	if (!cards.length) {
		logDebug('[cardReveal] no cards', { selector });
		return;
	}

	if (
		!('IntersectionObserver' in window) ||
		window.matchMedia('(prefers-reduced-motion: reduce)').matches
	) {
		logDebug('[cardReveal] skipped (reduced motion or no observer)', {
			selector,
		});
		return;
	}

	const observer = new IntersectionObserver(
		(entries) => {
			// Cards entering together (one row) cascade: 0 / 0.1 / 0.2s… in
			// DOM order, as on prjctr.com. A card entering alone has no delay.
			const batch = entries
				.filter((entry) => entry.isIntersecting)
				.map((entry) => entry.target)
				.sort((a, b) => cards.indexOf(a) - cards.indexOf(b));

			batch.forEach((card, index) => {
				observer.unobserve(card);
				card.style.setProperty(
					'--card-reveal-delay',
					`${index * STAGGER_MS}ms`,
				);
				card.classList.add(REVEALED);
				card.classList.remove(PENDING);
				logDebug('[cardReveal] revealed', { card, delay: index * STAGGER_MS });
			});
		},
		{ threshold: 0.3 },
	);

	for (const card of cards) {
		setOffset(card);
		card.classList.add(PENDING);
		observer.observe(card);
	}

	// Card heights change with the layout: keep the start offset in sync for
	// cards that have not been revealed yet.
	let resizeTimer = 0;
	window.addEventListener('resize', () => {
		clearTimeout(resizeTimer);
		resizeTimer = setTimeout(() => {
			for (const card of cards) {
				if (card.classList.contains(PENDING)) setOffset(card);
			}
		}, 150);
	});

	logDebug('[cardReveal] init', { selector, count: cards.length });
}
