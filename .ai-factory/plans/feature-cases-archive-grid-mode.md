# Implementation Plan: Cases archive «blog» mode with filters

Branch: feature/cases-archive-grid-mode
Created: 2026-12-10

## Settings
- Testing: no (linters only: `composer lint`, `npm run lint`; manual check in Claude in Chrome)
- Logging: verbose (JS via `utils/logDebug.js` with the `[cases-grid]` tag; PHP WARN-only `error_log( 'WARN [cases-grid] …' )`)
- Docs: yes — mandatory docs checkpoint at completion

## Research Context
Source: .ai-factory/RESEARCH.md (Active Summary, PLAN 2)

Goal: a blog-like /cases/ layout behind a Theme Options toggle; the current slider stays the default.
Constraints:
- Theme rules: `starter_` prefix, `vite-starter` domain, SCSS mobile first / BEM / nesting ≤ 3, `is-*` for JS states.
- ACF JSON lives in `configure/acf/acf-json` (theme/acf-json is NOT a load point).
- Single CPT / archive templates are not built from section blocks.
- Prod = All-in-One WP Migration of the local DB (scripts are not run on prod), so the toggle value travels with the DB.
Decisions:
- Grid 3 per row like the blog, industry (`case_industry`) tags over each card, filters in two rows: тип робіт = `case_deliverable`, галузь = `case_industry`.
- Switched by a Theme Options toggle (like `cases_links_enabled`), default off → the slider.
Decisions made in this planning session:
- Filters are client-side JS: all cases are already rendered (`posts_per_page = -1`, cases-archive-query.php). One choice per row («Усі» + terms), rows combine with AND, no reload, no URL params. Without JS the filter rows stay hidden and every case is listed.
- Card = the blog card (`partials/parts/blog-card.php`): cover (featured image or the case placeholder), title link. No description, no author line. Industry tags above the card.
- No pagination / «Показати ще» (≈9 cases).

## Commit Plan
- **Commit 1** (after tasks 1-4): `feat(cases): blog-like archive mode behind a Theme Options toggle`
- **Commit 2** (after tasks 5-6): `feat(cases): grid styles and client-side filters on the cases archive`
- **Commit 3** (after task 7): `docs(cases): cases archive grid mode`

## Tasks

### Phase 1: Toggle and data

- [x] Task 1: Theme Options toggle + mode helper
  - `theme/vite-wordpress-starter-theme/configure/acf/acf-json/group_69fc9d3e1c042.json`: in the «Cases» tab, after `cases_links_enabled`, add a `true_false` field `key: field_starter_options_cases_archive_grid`, `name: cases_archive_grid`, label «Архів кейсів як блог», `ui: 1`, `default_value: 0`, instructions «Виводиться: /cases/ — сітка карток з фільтрами (тип робіт, галузь) замість слайдера.» Bump the group `modified` timestamp so ACF picks up the JSON.
  - `configure/theme-hooks/enqueue-listing-templates-assets.php`: add `starter_is_cases_grid()` next to `starter_is_blog_listing()` — `is_post_type_archive( 'cases' ) && (bool) starter_get_option( 'cases_archive_grid' )`. No new file, no aggregator change.
  - Logging: none (pure condition).

- [x] Task 2: Filter data on the archive item
  - `configure/helpers/get-case-archive-item.php` → `starter_get_case_archive_item()`: add `types` and `industries` as `slug => name` maps of the `case_deliverable` / `case_industry` terms (slugs → `data-*` filter values, names → tags and chip labels). One small helper in the same file: `wp_get_post_terms( $post->ID, $tax )`, `is_wp_error` → empty array, map `slug => name`. Return keys only grow; the slider (`partials/parts/cases-archive.php`) ignores the new ones. Update the `@return` array shape.
  - Logging: `WARN [cases-grid] term lookup failed for case <id>: <tax>` on `WP_Error`.

- [x] Task 3: Blog card without the author line
  - `partials/parts/blog-card.php`: new arg `author` (bool, default true); when false, skip the `post-author` part. Document it in the docblock. Blog listing / related posts are untouched (default true).
  - Logging: none.

- [x] Task 4: Grid template and the switch (depends on 1, 2, 3)
  - New `partials/parts/cases-grid.php` (docblock like blog-archive.php): `<main class="blog-archive cases-grid" data-cases-grid>` — reuses the blog hero markup (`blog-archive__hero`, label `/*CASE ARCHIVE*/`, H1 `post_type_archive_title()`), then:
    - filters `<div class="case-filters" data-case-filters hidden>`: two rows (`case-filters__row`, each with a visually hidden/caption label «Тип робіт», «Галузь»), buttons `case-filters__chip` with `data-filter-group="type|industry"`, `data-filter-value=""` for «Усі» and the term slug otherwise, `aria-pressed`. Chip lists are built from the terms of the listed cases only (no empty terms); a row with < 2 terms is not rendered; no rows → no filter block.
    - grid `blog-archive__grid` of items `<div class="cases-grid__item" data-types="slug slug" data-industries="slug slug">` (keys of the `types` / `industries` maps): `ul.cases-grid__tags` with `li.tag` per industry name (skip when empty), then `get_template_part( 'partials/parts/blog-card', null, array( 'title_tag' => 'h2', 'author' => false ) )` inside the loop (`the_post()`, `wp_reset_postdata()`).
    - `p.cases-grid__empty` «Кейсів за цими фільтрами немає.» with `hidden` and `aria-live="polite"`; the existing «Кейсів поки немає.» when there are no posts at all.
  - `archive-cases.php`: `starter_is_cases_grid()` ? `cases-grid` : `cases-archive`.
  - Logging: `WARN [cases-grid] no cases on the archive` when the loop is empty.

### Phase 2: Assets and behaviour

- [x] Task 5: Enqueue + styles (depends on 4)
  - `enqueue-listing-templates-assets.php`: `starter_enqueue_cases_archive_assets()` enqueues `starter-cases-grid` (`cases-grid.scss`, `cases-grid.js`) when `starter_is_cases_grid()`, otherwise the slider assets as now. `starter_cases_archive_body_class()` adds `is-cases-archive` only in slider mode (that class pins the layout and turns off Lenis in smoothScroll.js — the grid page scrolls normally).
  - New entry `assets/src/scss/cases-grid.scss` (picked up by vite.config.js automatically, flat top-level entry): `@use` `components/blog-card`, `components/blog-archive`, and the new `components/case-filters` + `components/cases-grid`. `.tag` is already in main.scss — do not import it again.
  - `_case-filters.scss`: rows stacked with a gap, chips wrap; chip style from existing tokens (look at `_task-chip.scss` / `.tag` before inventing one); `&.is-active` / `[aria-pressed="true"]` state; `:focus-visible` outline.
  - `_cases-grid.scss`: `&__item` (tags above the card), `&__tags` (flex wrap, gap), `&__item.is-hidden` → `display: none`, `&__empty`.
  - Logging: none.

- [x] Task 6: Client-side filters (depends on 4, 5)
  - New `assets/src/js/components/caseFilters.js` → `initCaseFilters()`: finds `[data-case-filters]` and `[data-cases-grid]`; removes `hidden` from the filter block; state `{ type: '', industry: '' }`; chip click → set the group value, update `aria-pressed` / `is-active` in that row; each `.cases-grid__item` is shown when `(!type || data-types includes type) && (!industry || data-industries includes industry)` (split on spaces, exact match); toggle `is-hidden`; show `cases-grid__empty` when nothing is visible.
  - New entry `assets/src/js/cases-grid.js` (DOMContentLoaded → `initCaseFilters()`, like blog-archive.js).
  - Logging (`logDebug`): `[cases-grid] filters skipped: no grid or filters`, `[cases-grid] filters ready` (`{ items, types, industries }`), `[cases-grid] filter applied` (`{ type, industry, visible }`).
<!-- Commit checkpoint: tasks 5-6 -->

### Phase 3: Docs

- [x] Task 7: Documentation (depends on 6)
  - `docs/single-pages.md` (cases archive section): the two modes, the toggle (Theme Options → Cases → «Архів кейсів як блог»), filter rules, card content.
  - `AGENTS.md`: `cases-grid.php` in partials/parts, `caseFilters` in components, `cases-grid` entry in `enqueue-listing-templates-assets.php` row.
  - Taxonomy descriptions (`configure/taxonomies/case-industry.php`, `case-deliverable.php`): add «архів кейсів (фільтр)» to «Виводиться: …».

## Verification
- `composer lint`, `npm run lint`, `npm run build` in the theme directory.
- Toggle off: /cases/ is the slider exactly as before (body class, footer hint, reels).
- Toggle on (`make wp cmd="option update options_cases_archive_grid 1"`): grid 3/2/1 columns, industry tags above cards, no author line, both filter rows, AND combination, «Усі» resets a row, empty-state message, keyboard + `aria-pressed`, no JS → all cases listed and no filters. Visual check in Claude in Chrome.
- Before the migration to prod: set the toggle to the value prod should have (default off).
