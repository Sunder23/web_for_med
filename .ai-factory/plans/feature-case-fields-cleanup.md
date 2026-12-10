# Plan: Case fields cleanup + single case page

**Branch:** `feature/case-fields-cleanup` (created from the current `main` working tree, uncommitted home-december work included)
**Created:** 2026-12-10
**Source:** `.ai-factory/RESEARCH.md` → Active Summary, PLAN 1

## Settings
- **Testing:** no (checks: migration dry run, `composer lint`, `npm run lint`, `npm run build`, visual check in Claude in Chrome)
- **Logging:** verbose — `error_log( 'WARN [area] …' )` in theme PHP, `WP_CLI::log()` / `WP_CLI::warning()` in the script; JS only via `utils/logDebug.js`
- **Docs:** yes — mandatory docs checkpoint (`/aif-docs`) at the end

## Research Context
Topic: Web4Med — case fields cleanup, single case page (PLAN 1 of the Dec 2026 client list).
Goal: one clear set of case fields, each labelled with where it is shown; single case = H1 + sidebar + content; home case cards with optional results and industry.
Constraints:
- ACF JSON lives in `configure/acf/acf-json` (`theme/acf-json/` is NOT a load point — leave that untracked copy alone).
- Existing case data must survive: WP-CLI migration script, dry run by default, `apply` writes; run the dry run on prod first.
- Front page (December redesign) is done: only add results + industry to the case cards.
Decisions:
- Tab «Картка кейсу»: Короткий опис → home card; Опис для архіву → /cases/. Mutual fallback; both empty → nothing. Результат 1 / 2 → home card only, bold, separate lines.
- Tab «Сторінка»: Клієнт (merges Клієнт + Назва проєкту) → `/*CASE: …*/` label; Тривалість; Посилання + текст посилання.
- New taxonomy «Галузь» (`case_industry`, several terms): Стоматологія, Репродуктологія, Естетична медицина, Лікування залежностей, Реабілітаційні центри, Багатопрофільні клініки, Приватні кабінети → home card tags + single sidebar row (archive tags come with PLAN 2 grid mode; the current slider has no place for them).
- Image = featured image only, previews only (home, archive with its placeholder). No image / placeholder on the single.
- Every field gets instructions «Виводиться: …».
- Delete: tab «Архів» (title, description, cover), Hero, Анонс (`case_done`), FAQ, CTA, Інтро (text, image), Назва проєкту.
- Migration: `case_archive.description` → `case_hero.subtitle` → Опис для архіву; `case_done` → Короткий опис; `case_intro.project_name` → `case_intro.client` → Клієнт; `case_archive.cover` / `case_intro.image` → featured image when the case has none; `case_intro.text` → prepended to `post_content` (user choice). Old meta is never deleted.
- Single: H1 only, then content. Sidebar: Deliverables / Technology / Duration / Status / Live Project + Галузь + «Хто робив» (author avatar + name via `partials/parts/post-author.php`; `author` support on the CPT).
- Callout blocks (`core/group` `is-style-callout`) must be styled in `.case-single__content` too (now only under `.post-single__content`, `_post-single.scss:331`). The drawer trigger already works.
- «Помилка валідації» on publish: `case_details.live_url` is an ACF `url` field → make it `text`, prepend `https://` on output.

## Field map (new)

| Tab | Field (meta via ACF group) | Type | «Виводиться» |
|-----|---------------------------|------|--------------|
| Картка кейсу | `case_card.short_description` | textarea, 2 rows | Головна, картка кейсу. Порожньо → «Опис для архіву» |
| Картка кейсу | `case_card.archive_description` | textarea, 4 rows | /cases/, блок FINAL PRODUCT. Порожньо → «Короткий опис» |
| Картка кейсу | `case_card.result_1`, `case_card.result_2` | text | Тільки головна, жирним під описом. Порожньо → не виводиться |
| Сторінка | `case_details.client` | text | Сторінка кейсу, мітка `/*CASE: … */`. Порожньо → назва запису |
| Сторінка | `case_details.duration` | text (existing key `field_c7d41e32`) | Сторінка кейсу, бокова панель «Duration» |
| Сторінка | `case_details.live_url` | **text** (existing key `field_c7d41e33`, was `url`) | Бокова панель «Live Project»; можна без https:// |
| Сторінка | `case_details.live_label` | text (existing key `field_c7d41e34`) | Текст посилання; порожньо → «View Website» |

`case_details` keeps its name so duration / link need no migration. Taxonomies (Deliverables, Technology, Status, Галузь) stay in the editor sidebar.

## Tasks

### Phase 1 — Data model

- [x] **Task 1: Rewrite the Case Page field group**
  File: `theme/vite-wordpress-starter-theme/configure/acf/acf-json/group_6ba8f99a.json`.
  - Fields exactly as in the field map: tab «Картка кейсу» + group `case_card` (new keys `field_c7d41e4x`), tab «Сторінка» + group `case_details` (keep keys `field_c7d41e31..34`, add `client` sub-field first, change `live_url` type `url` → `text` with placeholder `example.com`). Remove tabs/groups `case_intro`, `case_hero`, `case_faq`, `case_cta`, `case_done`, `case_archive`.
  - Each field `instructions` starts with «Виводиться: …» (text from the table). Group descriptions short. Bump `modified`.
  - No `required` anywhere (drafts and publishes behave the same).
  - Logging: none (JSON). Verify in wp-admin that the edit screen shows only the two tabs and publishing a case with `live_url = example.com` succeeds.

- [x] **Task 2: «Галузь» taxonomy + author support**
  Files: `configure/taxonomies/case-industry.php` (new, copy of `case-deliverable.php` pattern: `case_industry`, labels «Галузі / Галузь», hierarchical for the checkbox UI, `public => false`, `show_in_rest`, `show_admin_column`), add `'case-industry.php'` to `configure/taxonomies.php`; `configure/post-types/cases.php`: add `'author'` to `supports`.
  - Terms are created by the migration script (Task 6), not on `init`.
  - Logging: none needed (registration only). PLAN 2 will need it queryable for the archive filter — leave `public => false` now.

- [x] **Task 3: Case data helpers**
  Files: `configure/helpers/get-case-archive-item.php`, `configure/helpers/get-case-single-data.php`.
  - New `starter_get_case_card( $post )` in `get-case-archive-item.php` (no new file): reads `case_card`, returns `short`, `archive` with the mutual fallback (`short ?: archive`, `archive ?: short`), `results` (non-empty `result_1`, `result_2`), `industries` (`starter_get_case_term_names( $post, 'case_industry' )`). Log `WARN [case-card] no description for case <ID>` when both are empty.
  - `starter_get_case_archive_item()`: `title` = post title, `description` = card `archive`, `cover_id` = featured image (0 → template placeholder as now); drop `case_archive` / `case_hero` reads. Keep the return shape (cases-archive.php unchanged).
  - `starter_get_case_single_data()`: `client` = `case_details.client` → post title (WARN when falling back); drop `project_name`, `intro_html`, `image_id`, `placeholder`; normalise `live_url` (`preg_match( '#^[a-z][a-z0-9+.-]*://#i' )` else `'https://' . ltrim( $url, '/' )`); sidebar rows in order deliverables, technology, **industry** («Галузь», joined term names), duration, status, live. Author is rendered by the template (Task 4), not a data row. Update the PHPDoc array shape.
  - Move `starter_get_case_term_names()` usage only; the function stays where it is (loaded via `utilities.php`).
  - Logging: WARN for client fallback, empty card text, terms errors (existing).

### Phase 2 — Templates and styles

- [x] **Task 4: Single case = H1 + sidebar + content**
  Files: `partials/parts/case-single.php`, `partials/parts/post-author.php`, `assets/src/scss/components/_case-single.scss`, `assets/src/scss/components/_post-single.scss`, new `assets/src/scss/components/_callout.scss`, `assets/src/scss/single-case.scss`, `assets/src/scss/single-post.scss`.
  - Label `/*CASE: <client> */`. Intro = only `the_title()` H1: remove the lead, image and placeholder markup and their SCSS (`case-single__lead`, `__image`, `__img`, `--placeholder`). Section counter stays (`01` = intro).
  - Sidebar: after the data rows add a «Хто робив» row (`dt` label, `dd` with `get_template_part( 'partials/parts/post-author', null, array( 'post' => get_post(), 'show_date' => false ) )`). `post-author.php`: new optional `show_date` arg (default `true`), skip `<time>` when false. `single-case.scss` → `@use "components/post-author"`. If the case has no author the partial renders an empty wrapper — skip the row when `starter_get_post_author()` returns null.
  - Callout: move the `.wp-block-group.is-style-callout` box rules and the inner `.is-style-callout` rules from `_post-single.scss` into `_callout.scss` scoped as `:is(.post-single__content, .case-single__content) > .is-style-callout` and `… .is-style-callout h3/p/.wp-block-buttons` (nesting ≤ 3); `@use "components/callout"` in both `single-post.scss` and `single-case.scss`. `$panel-bg` — import from where `_post-single.scss` gets it.
  - Check `register-block-styles.php` doc comment (callout is no longer post-only) and the editor canvas (`js-css.php` editor assets) so the style also previews for cases if posts already have it.
  - Logging: none new (helper logs cover it).

- [x] **Task 5: Home case cards — description, results, industry**
  Files: `template-parts/blocks/section-cases.php`, `assets/src/scss/template-parts/blocks/section-cases.scss`.
  - Card text = `starter_get_case_card( $case_id )['short']` (replaces the archive-item read; keep the existing WARN tag `[section-cases]`).
  - Under the text inside `.cases-slide__card`: results as `<p class="cases-slide__result">` (bold, each on its own line), nothing when empty. Industry tags: `<ul class="cases-slide__tags">` with the existing `.tag` component, placed where they don't fight the title (over the visual, top). Render the card box when text, results or tags exist.
  - Mobile first, BEM, nesting ≤ 3. Check the slider heights (cards equal height in Swiper) on phone / tablet / desktop.
  - Do not touch the rest of the December front page.

### Phase 3 — Migration, cleanup, docs

- [ ] **Task 6: WP-CLI migration script**
  Files: `scripts/migrate-case-fields.php` (new), `AGENTS.md` scripts list.
  - Header like `scripts/remove-services-cpt.php`: no arg = dry run, `apply` writes. Run: `docker compose -f docker/compose.yml run --rm wpcli wp eval-file /scripts/migrate-case-fields.php [apply]`.
  - Terms: create the 7 «Галузь» terms if missing (`term_exists` / `wp_insert_term`).
  - For every `cases` post (any status), reading raw meta with `get_post_meta` (old fields are no longer registered):
    - `case_card.archive_description` ← `case_archive_description` → `case_hero_subtitle` (only when the new field is empty);
    - `case_card.short_description` ← `case_done` (only when empty);
    - `case_details.client` ← `case_intro_project_name` → `case_intro_client` (only when empty);
    - featured image ← `case_archive_cover` → `case_intro_image` when the post has no thumbnail;
    - `case_intro_text` non-empty and not already in `post_content` → prepend as a `core/paragraph` / `core/html`-free block (`<!-- wp:paragraph --><p>…</p><!-- /wp:paragraph -->` per paragraph, `wp_kses_post`) via `wp_update_post`.
  - Write through `update_field( 'case_card', array(...), $id )` / `update_field( 'case_details', … )` so the `_field_key` refs are right (same as `update-cases-archive.php`).
  - Never delete old meta. Log one line per post and field: `would set` / `set` / `skip (filled)` / `nothing to migrate`, plus totals; `WP_CLI::warning()` on failures; report cases left with no card text and no client.
  - Run the dry run locally (cases 611, 579, 566, 565, 276, 275, 612, 613, 277), then `apply`, then check the home, /cases/ and two singles.

- [ ] **Task 7: Remove stale readers + docs**
  Files: `partials/parts/post-card.php` (drop the `'cases' => array( 'case_hero', 'subtitle' )` entry), `template-parts/archive-cpt.php` (same entry; file looks unused — check with grep and delete it if nothing loads it), `scripts/update-cases-archive.php`, `scripts/update-khmilclinic-case.php`, `scripts/update-promedi-case.php` (they write old fields: add a header note «superseded by migrate-case-fields.php», no logic changes), `docs/single-pages.md` (single case table: label = `case_details.client`, no lead/image, sidebar rows incl. Галузь and «Хто робив», callout), `docs/page-sections.md` (cases card: short description + results + industry), `AGENTS.md` (taxonomies list `case_industry`, `_callout.scss`, migration script).
  - Grep the whole repo for `case_hero|case_archive|case_intro|case_done|project_name` afterwards: only the migration script and old one-off scripts may mention them.
  - Run `composer lint`, `npm run lint`, `npm run build`; visual check in Claude in Chrome (single case desktop + phone, home cases slider, /cases/).

## Commit Plan
- After Tasks 1–3: `feat(cases): new case fields, industry taxonomy and data helpers`
- After Tasks 4–5: `feat(cases): single case without lead, author and industry in the sidebar, home card results`
- After Tasks 6–7: `chore(cases): case fields migration script, remove old field readers, docs`

## Risks / notes
- Order on prod: deploy code → run the dry run → `apply`. Between deploy and `apply` the home cards and archive lose their text (old fields are no longer read) — run `apply` right after the deploy.
- The validation error was not reproduced locally; if it persists after Task 1, reproduce on prod with the failing case and read the ACF error message.
- `theme/acf-json/` (untracked) is a stale copy and not a load point; ignored by this plan.
