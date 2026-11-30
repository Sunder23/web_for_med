# Правки дизайна: главная, кейсы, «До контактів», блог, статья, кейс (мобайл)

- **Branch:** `feature/mobile-design-fixes` (от `main`)
- **Created:** 2026-11-30
- **Figma file:** `huDLClWg3dIpXyzLMuVHEs` (страница с финальными мобильными макетами)

## Settings
- **Testing:** no (визуальная проверка через Claude in Chrome + `npm run lint`, `composer lint`)
- **Logging:** verbose — в JS через `logDebug('[module] …', {...})`, в PHP только `WARN`/`error_log` для пустых данных (как в существующих секциях)
- **Docs:** yes — обязательный docs checkpoint в конце (`docs/page-sections.md`, `docs/single-pages.md`, AGENTS.md при новых файлах)

## Roadmap Linkage
Milestone: "none"
Rationale: ROADMAP.md отсутствует.

## Контекст и решения

| # | Что | Где | Источник |
|---|-----|-----|----------|
| 1 | Боковые паддинги `.banner__inner` на мобайле «как у всех» | `section-problems-solutions.scss` | `screens/image copy 9.png` |
| 2 | Анимация заголовков «Кейси цифрового…» и «Чому з нами співпрацюють…» | `section-cases.php`, `section-why.php` | как у `services__title` / `process__title` |
| 3 | В `cases-slide__card` выводить описание из архива кейсов | `section-cases.php` | `screens/image copy 10.png`, `image copy 11.png` |
| 4 | Мобильный архив кейсов: отступы, кликабельный заголовок | `_cases-archive.scss`, `cases-archive.php` | Figma `3589:6184` |
| 5 | Кнопка «До контактів»: всегда видна, в потоке, hover | `cases-archive.php`, `_cases-archive.scss`, `casesArchive.js` | Figma `3632:1146`, hover `3637:1326`, `screens/image copy 12.png` |
| 6 | Шапка блога (мобайл) | `_blog-archive.scss` | Figma `3589:6290` |
| 7 | Размеры заголовков статьи и кейса (мобайл) | `_post-single.scss`, `_case-single.scss`, `_post-related.scss` | Figma `3589:6370`, `3589:6018` |

**Значения из Figma (375px):**

- **Архив кейсов, мобайл (3589:6184):** область кейса `padding: 40px 10px 40px 25px` (от края экрана; рамка 15px + 10px), вертикальный `gap: 22px` между блоками (CLIENT + заголовок → лента обложек → FINAL PRODUCT + текст → кнопка). Подпись → текст: **12px** (сейчас 4px). Подпись: Fixel SemiBold 12px / 16.3px, `letter-spacing: 0.52px`, `#73777b`. Заголовок: Grunt Bold 26px / 1.05, `#2e2f30`. Описание: Fixel Regular 16px / 1.55, `#3b3e41`. Обложки 236×180, gap 10. Кнопка «Читати кейс» h 50, `padding: 0 24px`, 16px.
- **«До контактів», обычное состояние (3632:1146):** полоса во всю ширину, высота 40px, `border-top: var(--border)`, по центру текст Fixel Medium 16px, `letter-spacing: 0.16px`, `var(--c-blue)` + иконка `keyboard_arrow_down` 24×8, gap 4px, фон прозрачный.
- **«До контактів», hover (3637:1326):** внутри полосы блок шириной рамки страницы (`.container` → внутренняя рамка с `--pad-x`) с фоном `var(--c-blue)`, текст и стрелка `var(--c-white)` (`#f8f9f9`). Вид должен совпадать с `screens/image copy 12.png`.
- **Блог, мобайл (3589:6290):** hero `padding: 40px 10px` (внутри рамки 15px), `gap: 24px`; лейбл `/*blog*/` Fixel Medium **12px**, `letter-spacing: 0.48px`, `line-height: 1.25`, `var(--c-blue-light)`; заголовок Grunt Bold **26px / 1.05**; бордеров в шапке нет (без линий рамки/разделителя вокруг hero); сетка карточек начинается сразу (`gap` карточек 24px, `padding-bottom: 40px`).
- **Статья, мобайл (3589:6370):** h1 Grunt Bold **26px / 1.05**; h2 в контенте Grunt Bold **20px / 1.25** (сейчас 26px); заголовок callout-а «Допоможемо визначити…» 20px / 1.25; «Актуальні теми» 20px / 1.25; заголовки карточек «Актуальні теми» Fixel SemiBold 20px / 1.25; pull quote Fixel Medium 20px / 1.25, `letter-spacing: -0.4px`; «ЗМІСТ» Fixel Medium 14px uppercase. Отступы: intro `padding: 40px 20px 35px`, `gap: 20px`; заголовок секции → текст 20px; абзацы gap 16px, 16px / 25px.
- **Кейс, мобайл (3589:6018):** h1 Grunt Bold **26px / 1.05**; h2 **20px / 1.25**; глава (`h2.is-style-chapter`, «Що залишилося за лаштунками дизайну») **24px / 1.25**; h3 после главы («Сайт із готових блоків») 20px / 1.25; заголовок секции → текст 24px; итоговый абзац (lead) Fixel Medium 18px / 23px; основной текст 16px / 23px.

**Решения:**
- п.2 — на главной заголовки `services__title`, `process__title`, `quote__text` анимируются через AOS `data-aos="fade-in" data-aos-duration="600"`; у `cases__title` и `why-reasons__title` атрибутов нет. Добавить те же атрибуты (проверить в браузере, что это и есть «анимация как у всех»; если на главной используется другой эффект — взять его).
- п.3 — источник текста карточки = `starter_get_case_archive_item()['description']` (ACF `case_archive.description` → фолбэк `case_hero.subtitle`), тот же, что `.cases-archive__description`. Поле `case_done` больше не используется для карточки.
- п.4 — заголовок кейса кликабелен на всех ширинах (ссылка на активный кейс), не только на мобайле; на десктопе стиль не меняется (цвет наследуется, без подчёркивания, `:hover` — `var(--c-blue)`).
- п.5 — режим слайдера (`@include slider`, ≥1024px и ≥520px высоты). На мобайле (лента) кнопки нет — в мобильном макете 3589:6184 её нет (подтверждено пользователем). Невидимая нижняя зона (`$footer-zone`, 15svh) остаётся: мышь в зоне → колесо скроллит к футеру и кнопка показывается в hover-состоянии (класс `is-footer-hint`); градиент оверлея убирается (прозрачный). Клик по кнопке — тоже скролл к футеру.

## Tasks

### Phase 1 — Главная

#### [x] Task 1: Боковые паддинги баннера на мобайле
- **Файл:** `theme/vite-wordpress-starter-theme/assets/src/scss/template-parts/blocks/section-problems-solutions.scss` (`.banner__inner`).
- Сейчас `padding: 60px 35px` до `mobile` — боковые 35px шире, чем у соседних секций. Сделать боковые отступы такими же, как у текста соседних секций (problem/solution карточек) на телефоне: разметка `banner__inner container`, поэтому взять `var(--pad-x)` + внутренний отступ карточек (сверить в браузере на 375px: левый край текста баннера = левый край текста `.problem-card` / `.solution-card`, см. красную линию на `screens/image copy 9.png`). Вертикальные 60px не трогать; брейкпоинты `mobile`/`tablet` не менять.
- **Логи:** не нужны (только CSS).

#### [x] Task 2: Анимация заголовков «Кейси…» и «Чому з нами…»
- **Файлы:** `theme/vite-wordpress-starter-theme/template-parts/blocks/section-cases.php` (`h2.cases__title`), `.../template-parts/blocks/section-why.php` (`h2.why-reasons__title`).
- Добавить `data-aos="fade-in" data-aos-duration="600"` как у `section-services.php` / `section-process.php`. Проверить, что в `section-why.scss` / `section-cases.scss` нет стилей, ломающих AOS (`opacity`, `transition` на заголовке), и что `whySection.js` не перезаписывает `opacity` заголовка.
- **Логи:** не нужны (AOS глобальный, `initAos` уже есть).

#### [x] Task 3: Описание кейса в `cases-slide__card`
- **Файл:** `theme/vite-wordpress-starter-theme/template-parts/blocks/section-cases.php`.
- Вместо `case_done` → `case_hero.subtitle` брать `starter_get_case_archive_item( get_post( $case_id ) )['description']` (хелпер в `configure/helpers/get-case-archive-item.php`, уже загружен через `utilities.php`). Заголовок слайда оставить `get_the_title()` (или `title` из того же хелпера — сверить с тем, что сейчас на главной, не менять видимый заголовок без причины).
- Карточка теперь должна появиться у всех кейсов с описанием (Doctor Blago, Promedi, Khmilclinic). Проверить в браузере, что `.cases-slide__card` у каждого слайда помещается в `.cases-slide__visual` (desktop hover + mobile), длинный текст не вылезает.
- Обновить docblock секции (комментарий «Card text: …»).
- **Логи:** `error_log( 'WARN [section-cases] no description for case ' . $case_id )` при пустом описании (минимальная политика PHP, как в других секциях).

### Phase 2 — Архив кейсов

#### [x] Task 4: Мобильные отступы архива кейсов по Figma 3589:6184
- **Файл:** `theme/vite-wordpress-starter-theme/assets/src/scss/components/_cases-archive.scss` (мобильные правила до `@include slider`: `&__stage`, `&__heads`, `&__details`, `&__caption`, `&__case-title`, `&__description`, `&__link`).
- Привести к значениям из раздела «Значения из Figma»: подпись → текст 12px (`&__heads`/`&__details` gap 4 → 12 на мобайле), отступ от верхнего края (под баром) 40px, левый 25px от края экрана, `gap` 22px между группами, нижний 40px. Типографику подписи/заголовка/описания сверить и поправить при расхождении.
- Учесть, что подписи/заголовок/описание — «рилы» (`casesReel.js` выставляет `--reel-h`): gap ставить на контейнеры, не на `__reel-item`.
- Десктоп (`@include slider`) не менять.
- **Логи:** не нужны (CSS).

#### [x] Task 5: Кликабельный заголовок кейса
- **Файлы:** `theme/vite-wordpress-starter-theme/partials/parts/cases-archive.php`, `.../assets/src/js/components/casesArchive.js`, `_cases-archive.scss`.
- Обернуть текст каждого `h2.cases-archive__case-title` в `<a class="cases-archive__case-link" href="…">` (URL кейса уже есть в `data-url`). Неактивные элементы рила: `tabindex="-1"` + `aria-hidden` (как сейчас у неактивных обложек — сверить логику фокуса в `render()`), активный — в табе.
- `casesArchive.js`: в `render()` переключать `tabindex` у ссылок заголовков вместе с `is-active` (не дублировать обработчики; клик — обычная навигация по ссылке). В режиме слайдера убедиться, что клик по заголовку не перехватывается wheel/pointer-гейтами.
- Стиль ссылки: `color: inherit; text-decoration: none;`, `:hover`/`:focus-visible` — `var(--c-blue)`.
- **Логи:** `logDebug('[casesArchive] title link', { index, url })` в `render()` при смене активной ссылки.

#### [x] Task 6: Кнопка «До контактів» — всегда видимая, в потоке, с hover
- **Файлы:** `theme/vite-wordpress-starter-theme/partials/parts/cases-archive.php`, `.../assets/src/scss/components/_cases-archive.scss`, `.../assets/src/js/components/casesArchive.js`; новый ассет `.../static/images/icons/arrow-down.svg` (скачать `keyboard_arrow_down` из Figma `3632:1146`, узел `3634:1324`, 24×8; сохранить root width/height).
- **Разметка:** текст «До футера» → «До контактів», `↓` → `<img src=".../arrow-down.svg" width="24" height="8" alt="">` (путь через `WFB_THEME_URI`/хелпер статики, как у `arrow-more.svg`). Структура: внешняя полоса `.cases-archive__footer-hint` (на всю ширину, `border-top`, 40px) + внутренний `.cases-archive__footer-hint-inner` (ширина рамки страницы, как `.container`/`.frame`) — фон hover-состояния рисуется на внутреннем.
- **CSS (только `@include slider`):** убрать `position: absolute`, градиент, `opacity: 0`, `pointer-events: none` — кнопка всегда видна и стоит в потоке под `__wrap` (под сценой), высота 40px. Пересчитать высоту сцены так, чтобы «один экран» = header + bar + stage + 40px полосы (сейчас под сцену оставлен 40px gap — проверить, что полоса занимает именно его, а не добавляет скролл). Hover (`:hover`, `:focus-visible` и `.cases-archive.is-footer-hint`): внутренний блок `background: var(--c-blue)`, текст/иконка белые (иконку перекрашивать через `filter` или inline SVG с `currentColor` — предпочтительно inline SVG с `fill="currentColor"`). Анимация `cases-archive-hint-bob` — на стрелке в hover-состоянии, с `prefers-reduced-motion`. Убрать правило `.is-scrolled …{opacity:0}` (кнопка не прячется) и ветку `@media not ((hover: hover) and (pointer: fine))` с `translateX(-50%)` (кнопка одинаковая для всех указателей).
- **JS:** логика зоны не меняется — `FOOTER_ZONE`, `inFooterZone`, wheel-гейт и `is-footer-hint` остаются; зона прозрачная (никакого визуального оверлея). Клик по кнопке → `scrollToFooter('button')` для любых указателей (сейчас кнопка-клик только для coarse pointer — снять ограничение, если оно есть в `bindGates`). Обновить docblock (`«До футера ↓»` → `«До контактів»`).
- Мобайл/лента: кнопка скрыта, как сейчас (`display: none` вне `slider`).
- Сверить с `screens/image copy 12.png` и hover-макетом 3637:1326.
- **Логи:** существующие `logDebug('[casesArchive] footer zone' …)` / `scroll to footer` сохранить; добавить `logDebug('[casesArchive] footer button', { pointerType })` в `onHintClick`.

### Phase 3 — Блог, статья, кейс (мобайл)

#### [x] Task 7: Шапка блога на мобайле
- **Файл:** `theme/vite-wordpress-starter-theme/assets/src/scss/components/_blog-archive.scss` (+ при необходимости `partials/parts/blog-archive.php`, если бордеры приходят из классов разметки вроде `frame`).
- До `tablet`: `&__hero-inner` `padding: 40px 10px`, `gap: 24px`; `&__label` 12px, `font-weight: 500`, `letter-spacing: 0.04em` (0.48px), `line-height: 1.25`; `&__title` 26px / 1.05 (промежуточный `mobile` 30px → проверить, нужен ли; Figma даёт только 375 — оставить 26 до `mobile`, далее как было). Убрать бордеры шапки на мобайле (рамочные линии hero и `border-top` у `&__list`/сетки, если они видны над первой карточкой — сверить с Figma 3589:6290, где линий нет ни вокруг hero, ни над сеткой). Десктоп не трогать.
- **Логи:** не нужны.

#### [x] Task 8: Размеры заголовков статьи на мобайле
- **Файлы:** `theme/vite-wordpress-starter-theme/assets/src/scss/components/_post-single.scss`, `_post-related.scss` (и `_toc.scss`, если «ЗМІСТ» стилизуется там).
- До первого брейкпоинта: `.post-single__title` 30 → **26px / 1.05**; контентные `> h2` 26 → **20px / 1.25**; `> h3` **не трогать** (в макете h3 нет — вопрос передан дизайнеру, решено пользователем 2026-11-30); callout-заголовок, «Актуальні теми» и заголовки карточек — 20px / 1.25; pull quote 20px / 1.25, `letter-spacing: -0.02em`. Сверить отступы intro (40/20/35, gap 20) и «заголовок секции → текст» 20px. Десктопные размеры не трогать.
- **Логи:** не нужны.

#### [x] Task 9: Размеры заголовков кейса на мобайле
- **Файл:** `theme/vite-wordpress-starter-theme/assets/src/scss/components/_case-single.scss`.
- Сверить по Figma 3589:6018 и поправить: `.case-single__title` 26px / 1.05; `> h2` 20px / 1.25; `> h2.is-style-chapter` 24px / 1.25; `> h3` (в т.ч. `h2.is-style-chapter + h3`) 20px / 1.25; отступ заголовок → текст 24px; lead 18px / 23px; текст 16px / 23px. Проверить на кейсах Promedi и Khmilclinic (у них блок-стили `chapter` / `lead`). Десктоп не трогать.
- **Логи:** не нужны.

### Phase 4 — Проверка и документация

#### Task 10: Визуальная проверка и линтеры
- Claude in Chrome: главная (375 и 1440; баннер, анимации заголовков, карточки кейсов), `/cases/` (375 — отступы, клик по заголовку; 1440/1920 — кнопка обычная/hover, мышь в нижней зоне → hover + колесо к футеру, клик → футер, вернуться наверх — слайдер работает), `/blog/` (375), статья (375), кейс Promedi (375). Сравнить со скриншотами Figma.
- `npm run lint` и `npm run build` в теме, `composer lint`.
- **Логи:** проверить консоль на `[casesArchive]` debug-сообщения и отсутствие ошибок.

#### [x] Task 11: Docs checkpoint
- `docs/page-sections.md` — текст карточки секции cases (описание из архива).
- `docs/single-pages.md` — кнопка «До контактів» на `/cases/`, кликабельный заголовок, мобильные размеры заголовков статьи/кейса.
- AGENTS.md — `static/images/icons/arrow-down.svg` в списке статики.

## Commit Plan
1. После Tasks 1–3: `fix(home): banner mobile padding, section title animations, case card description`
2. После Tasks 4–6: `feat(cases-archive): mobile spacing, clickable title, always-visible contacts button`
3. После Tasks 7–9: `fix(blog): mobile blog header, article and case heading sizes`
4. После Tasks 10–11: `docs: cases archive contacts button and mobile typography`
