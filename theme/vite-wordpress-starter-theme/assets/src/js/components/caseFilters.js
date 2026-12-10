import { logDebug } from '@js/utils/logDebug.js';

/**
 * Filters of the cases grid (partials/parts/cases-grid.php).
 *
 * The filter block is `hidden` in the markup (no JS → every case is listed). Each row
 * holds one choice («Усі» = empty value); rows combine with AND. An item matches when
 * its space-separated `data-types` / `data-industries` contain the chosen slug.
 */
export function initCaseFilters() {
	const grid = document.querySelector('[data-cases-grid]');
	const filters = grid?.querySelector('[data-case-filters]');

	if (!grid || !filters) {
		logDebug('[cases-grid] filters skipped: no grid or filters', {
			grid: Boolean(grid),
			filters: Boolean(filters),
		});
		return;
	}

	const items = [...grid.querySelectorAll('.cases-grid__item')];
	const chips = [...filters.querySelectorAll('[data-filter-group]')];
	const empty = grid.querySelector('.cases-grid__empty');
	const state = { type: '', industry: '' };
	const datasetKey = { type: 'types', industry: 'industries' };

	const apply = () => {
		let visible = 0;

		for (const item of items) {
			const match = Object.entries(state).every(
				([group, value]) =>
					!value ||
					(item.dataset[datasetKey[group]] || '').split(' ').includes(value),
			);
			item.classList.toggle('is-hidden', !match);
			visible += match ? 1 : 0;
		}

		if (empty) {
			empty.hidden = visible > 0;
		}

		logDebug('[cases-grid] filter applied', { ...state, visible });
	};

	filters.addEventListener('click', (event) => {
		const chip = event.target.closest('[data-filter-group]');
		if (!chip) {
			return;
		}

		const group = chip.dataset.filterGroup;
		state[group] = chip.dataset.filterValue;

		for (const other of chips) {
			if (other.dataset.filterGroup === group) {
				other.setAttribute('aria-pressed', String(other === chip));
			}
		}

		apply();
	});

	filters.hidden = false;

	logDebug('[cases-grid] filters ready', {
		items: items.length,
		types: filters.querySelectorAll('[data-filter-group="type"]').length,
		industries: filters.querySelectorAll('[data-filter-group="industry"]')
			.length,
	});
}
