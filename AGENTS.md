# AGENTS.md

> Keep this file up to date as the project structure evolves. It is the primary navigation map for AI agents working in this repository.

## Project Overview
A hybrid WordPress theme (Vite + SCSS frontend) with a plugin scaffold and a Docker dev environment. Pages are built from ACF section blocks (`acf/section-*`); single CPT, blog and archive views are plain PHP templates that reuse partials directly.

## Tech Stack
- **Language:** PHP 8.2+, JavaScript (ES modules)
- **CMS:** WordPress (Secure Custom Fields as ACF replacement, Contact Form 7, Simple Cloudflare Turnstile, Rank Math SEO Pro (incl. Redirections module: 301s from old Cyrillic category URLs), WPML (uk / en / bg), Cyr-To-Lat (Latin slugs for new and existing posts / terms, plugin's Ukrainian table: ц → cz, й → j))
- **Frontend Build:** Vite 8, SCSS (Sass), `postcss-pxtorem` on build
- **Linters:** Biome.js (JS/JSON), Stylelint + stylelint-scss (SCSS), PHPCS (WordPress standard) + PHPStan level 5
- **Package Manager:** npm (frontend), Composer (PHP tooling)
- **Environment:** Docker Compose (`docker/compose.yml`: db, wordpress, wpcli, phpmyadmin, mailpit)

## Project Structure
```
wp-boilerplate/
├── docker/                          # compose.yml (name: web_for_med), .env(.example), uploads.ini
├── mu-plugins/mailpit.php           # Local mail catcher (local env only)
├── plugin/                          # WordPress plugin scaffold
├── scripts/                         # WP-CLI import/migration scripts (mounted at /scripts), incl. convert-media-to-webp.php, update-home-redesign.php (+ data/home-redesign/), update-home-december.php (+ data/home-december/; December 2026 front page: new images, clinics → directions links, problems row / quote removed, testimonials block, case featured images), update-about-page.php (+ data/about/), update-promedi-case.php (+ data/promedi/; block styles + phone 404 in the Promedi case), update-khmilclinic-case.php (+ data/khmilclinic/; refill of the Khmilclinic case from Figma: media, ACF, terms, content), update-main-menu.php (short menu Про нас / Послуги / Кейси / Блог → menu-main + menu-footer; removes the old `#contacts` item), update-blog-author.php (blog author user + ACF avatar), add-blog-post.php `<name>` (+ data/blog/: private-practice.php, ai-trends.php and their media; a blog post from Figma, per-post author created with ACF avatar), remove-services-cpt.php (deletes leftover posts / menu items of the removed `services` CPT), update-services-page.php (+ data/services/: content.php, icons, 2x service images; the /services/ page from section blocks), migrate-case-fields.php [apply] (Dec 2026 case fields cleanup: old case_archive / case_hero / case_done / case_intro meta → case_card / case_details.client / featured image / post_content, creates the «Галузь» terms; dry run by default), add-team-users.php [apply] (team members as WP users with About page photos as avatars, for the case «Хто робив» repeater), fill-case-cards.php [apply] (card texts, clients and «Галузь» for cases left empty or with placeholders after the migration; run after it), seed-turnstile.php (Simple Cloudflare Turnstile on login/register/reset/comments + all CF7 forms, Interaction Only; keys: `CF_TURNSTILE_*` test constants in compose locally, plugin settings on production)
├── theme/vite-wordpress-starter-theme/
│   ├── functions.php                # Composition root ($starter_modules list)
│   ├── configure/
│   │   ├── post-types.php + post-types/       # directions, cases (the services CPT was removed; /services/ is a page)
│   │   ├── taxonomies.php + taxonomies/       # case_deliverable, case_technology, case_status, case_industry (Галузь)
│   │   ├── theme-hooks.php + theme-hooks/     # one hook concern per file (incl. register-block-styles.php: chapter / lead / stack-mobile; nav-menu-anchor-links.php: `#contacts` → drawer, `#section` → `/#section` off the front page; redirect-legacy-services.php: `/services/<slug>/` → 301 `/services/`)
│   │   ├── utilities.php + helpers/           # starter_get_* helpers (incl. case single data, adjacent posts)
│   │   ├── shortcodes.php, ajax.php           # empty aggregators (+ folders)
│   │   ├── js-css.php               # Vite integration + editor canvas assets
│   │   ├── analytics.php            # GTM via ACF Options
│   │   ├── optimize.php             # Optional front-end trims + WebP upload conversion (flags)
│   │   ├── acf.php                  # Local JSON save/load point
│   │   ├── acf-blocks.php           # Content blocks (configure/acf/acf-blocks/*)
│   │   ├── section-blocks.php       # Page section engine (configure/acf/section-blocks/*)
│   │   ├── toc.php, admin.php
│   │   └── acf/{acf-json,acf-blocks,section-blocks}/
│   ├── template-parts/blocks/       # section-{slug}.php section markup
│   ├── partials/                    # breadcrumbs.php, header/{header,logo}.php, parts/* (incl. contact-drawer.php, cta-banner.php (navy CTA at the end of post / case / direction singles, opens the drawer; fallback `cta_default` option), cases-archive.php, cases-grid.php (/cases/ grid mode), case-single.php, case-nav.php, blog-archive.php, blog-card.php, post-author.php, post-single.php, post-related.php, clinic-dashboard.php (services hero), faq-list.php (shared FAQ accordion))
│   ├── page.php, single*.php, archive.php, archive-*.php, home.php, header.php, footer.php, 404.php
│   ├── assets/src/js/               # main.js, single-cpt.js, single-post.js, single-case.js, cases-archive.js, cases-grid.js, blog-archive.js, components/ (smartHeader, headerAutoHide (cases archive slider), casesReel (title / description reels on /cases/), caseFilters (cases grid filters), contactDrawer, teamHoverLabel, cardReveal (problems/solutions cards), sectionCounter (case + post `section: NN/MM`), blogLoadMore, postRelatedSlider, testimonialsSlider, dashboardScale / dashboardReveal (services hero), serviceList, taskPicker, …), template-parts/blocks/
│   ├── assets/src/scss/             # main.scss + per-template/section entries, components/ (incl. _grid-lines, _clinic-dashboard, _task-chip, _callout (blog post + case content)), mixins/
│   ├── assets/dist/                 # Vite build output (gitignored)
│   ├── static/                      # fonts/ (Fixel, GruntGrotesk-Bold.woff2), images/home/*.svg (section icons), images/case-placeholder.webp (single case image placeholder), images/icons/arrow-{prev,next}.svg («Актуальні теми» slider), images/icons/arrow-more.svg (services list link row), images/icons/arrow-down.svg (cases archive «До контактів», inlined)
│   ├── vite.config.js, package.json, biome.json, .stylelintrc.json
│   └── composer.json, phpcs.xml.dist, phpstan.neon, phpstan-baseline.neon, phpstan-bootstrap.php
├── docs/                            # getting-started.md, page-sections.md
├── .ai-factory/                     # AI agent context and plans
├── .mcp.json
└── Makefile                         # docker compose -f docker/compose.yml shortcuts
```

## Key Entry Points
| File | Purpose |
|------|---------|
| `theme/vite-wordpress-starter-theme/functions.php` | Theme bootstrap — defines `WFB_THEME_*`, requires modules |
| `.../configure/js-css.php` | Vite integration (`VITE_BUILD` / `VITE_DEV`, manifest, register helpers) |
| `.../configure/section-blocks.php` | Section slugs, rendering, conditional assets |
| `.../configure/theme-hooks/enqueue-listing-templates-assets.php` | Per-template entries (archive, blog-archive, cases-archive / cases-grid (`starter_is_cases_grid()`), single-cpt, single-case, single-post) |
| `.../vite.config.js` | Flat SCSS/JS entries + `template-parts/blocks/` level |
| `.../assets/src/js/main.js`, `.../scss/main.scss` | Global entries |
| `docker/compose.yml` | Dev environment |

## Documentation
| Document | Path | Description |
|----------|------|-------------|
| README | README.md | Project landing page |
| Getting Started | docs/getting-started.md | Environment, commands, asset modes |
| Page Sections | docs/page-sections.md | `acf/section-*` blocks (front, about and services pages) and content scripts |
| Single Pages | docs/single-pages.md | Article layout for directions singles, blog post and blog listing, single case layout |
| AI Context | .ai-factory/DESCRIPTION.md | Project specification and tech stack |
| Architecture | .ai-factory/ARCHITECTURE.md | Layers, module layout, asset pipeline |
| Base Rules | .ai-factory/rules/base.md | Naming and coding conventions |

## AI Context Files
| File | Purpose |
|------|---------|
| AGENTS.md | This file — project map for AI agents |
| .ai-factory/DESCRIPTION.md | Full project description and tech stack |
| .ai-factory/ARCHITECTURE.md | Architecture guidelines and patterns |
| .ai-factory/config.yaml | AI Factory run configuration |
| .ai-factory/rules/base.md | Coding conventions |
| .ai-factory/plans/ | Implementation plans |

## Commands
- `docker compose -f docker/compose.yml up -d` (or `make up`) — start the environment (WP :8080, phpMyAdmin :8081, Mailpit :8025)
- `make wp cmd="…"` — WP-CLI (`wpcli` service); on Windows Git Bash prefix raw calls with `MSYS_NO_PATHCONV=1`
- `npm run dev` / `npm run build` / `npm run lint` (Biome + Stylelint) — in the theme directory; `npm run lint:css` / `format:css` for SCSS only
- `composer lint` — PHPCS + PHPStan

## Agent Rules
- Decompose multi-step shell commands into separate steps — do not chain with `&&` in a single command
  - Incorrect (combined): `git checkout main && git pull`
  - Correct (decomposed): First `git checkout main`, then `git pull origin main`
- When modifying theme PHP, check `functions.php` and the aggregator (`theme-hooks.php`, `utilities.php`, …) to see which files are loaded; new per-item files must be added to the aggregator array
- Vite asset paths differ between dev and prod — check `VITE_BUILD` / `VITE_DEV` before assuming asset URLs
- WordPress hooks must be registered at file scope (not inside conditionals) unless using `is_admin()` guards
- Use the `starter_` prefix and the `vite-starter` text domain; run `composer lint` and `npm run lint` before committing
- Page-specific styles/scripts depend on `main` and are enqueued at `wp_enqueue_scripts` priority 110
- Do not assemble single CPT / blog / archive templates from section blocks
- SCSS: mobile first only via `@include breakpoint(...)`, nesting ≤ 3 selector levels (at-rules don't count), BEM without `s-`/`l-`/`c-`/`svc-`/`br-` prefixes, `is-*` for JS states — see `.ai-factory/rules/base.md`
