<?php
/**
 * Fills the case card texts and clients that the migration left empty or with placeholders
 * (run after migrate-case-fields.php apply). Texts are written from each case's content.
 *
 * A field is written only when it is empty, holds a placeholder («Заголовок і опис буде
 * пізніше», test text) or — for the client — repeats the post title. Cases are matched by slug.
 * ICMed (draft, no confirmed facts yet) gets only the client.
 * «Галузь» terms are assigned only to cases that have none (Promedi — orthopaedics — fits no term).
 *
 * Args:
 *   (none)  dry run — logs what would change, writes nothing;
 *   apply   write the changes.
 *
 * Run: docker compose -f docker/compose.yml run --rm wpcli wp eval-file /scripts/fill-case-cards.php [apply]
 * (On Windows/Git Bash, prefix with MSYS_NO_PATHCONV=1.)
 *
 * @package Vite_Starter
 */

if ( ! defined( 'WP_CLI' ) ) {
	echo "This script must be run via WP-CLI (wp eval-file).\n";
	exit( 1 );
}

if ( ! function_exists( 'update_field' ) ) {
	WP_CLI::error( '[fill-cases] ACF / SCF is not active' );
}

$fc_args         = isset( $args ) && is_array( $args ) ? $args : array();
$fc_apply        = in_array( 'apply', $fc_args, true );
$fc_placeholders = array( 'Заголовок і опис буде пізніше', 'вкпрукп' );
$fc_count        = 0;

// slug => [ group => [ field => value ] ].
$fc_data = array(
	'lviv-medical-center'    => array(
		'case_card'    => array(
			'archive_description' => 'Редизайн головної сторінки багатопрофільного медичного центру: прибрали бар’єр із вибором клініки на вході, впорядкували меню й зробили зрозумілий перший екран.',
		),
		'case_details' => array( 'client' => 'Lviv Medical Center' ),
	),
	'compliment'             => array(
		'case_card'    => array(
			'archive_description' => 'Редизайн сайту естетичного медичного центру, створеного на початку 2010-х: повноцінна мобільна версія, окремі розділи процедур і обладнання, оновлений фірмовий стиль і українська мова.',
		),
		'case_details' => array( 'client' => 'Compliment' ),
	),
	'medics-care-analytics'  => array(
		'case_card'    => array(
			'short_description'   => 'Знайшли потрійний виклик Google Analytics і дані з тестових копій сайту, зв’язали GA4 із Search Console та Google Ads. Конверсії тепер збігаються з реальними заявками.',
			'archive_description' => 'Аудит аналітики двох сайтів клініки: прибрали дублювання тегів і тестовий трафік, зв’язали сервіси Google і зібрали звіт у Looker Studio зі сторінками, з яких надходять заявки.',
		),
		'case_details' => array( 'client' => 'MedicsCare' ),
	),
	'doctor-blago-local-seo' => array(
		'case_card' => array(
			'short_description'   => 'Перебудували структуру послуг під пошуковий попит, розвивали статті й посилання. На 9.10.2026 «кодировка одесса» та «кодировка от алкоголя в одессе» — у топ-3 Google.',
			'archive_description' => 'Тривале локальне SEO клініки лікування залежностей в Одесі: нова структура послуг, кластери інформаційних статей і зовнішні посилання. Низка комерційних запитів — у топ-10 Google.',
		),
	),
	'seo-rabizo-clinic'      => array(
		'case_card'    => array(
			'short_description'   => 'Технічний аудит, schema.org і Open Graph, вебаналітика та ставка на запити за назвами процедур і апаратів — щоб SEO приносило звернення, а не лише трафік.',
			'archive_description' => 'SEO для клініки естетичної медицини в Києві: технічний аудит, мікророзмітка, вебаналітика й просування за назвами процедур і апаратів, де перші звернення можна отримати швидше.',
		),
		'case_details' => array( 'client' => 'Rabizo Clinic' ),
	),
	'lada-clinic'            => array(
		'case_card' => array(
			'short_description'   => 'Підхопили недороблений сайт репродуктивної клініки після попереднього підрядника: MVP трьома мовами в стислі терміни, а згодом прайс із Google Таблиці — оновлення цін за 10 секунд.',
			'archive_description' => 'Довели до запуску сайт репродуктивної клініки, покинутий попереднім вебмайстром: mobile first, три мови, вимоги SEO, а після запуску — розвиток функціоналу та просування.',
		),
	),
	'icmed'                  => array(
		'case_details' => array( 'client' => 'ICMed' ),
	),
);

WP_CLI::log( '[fill-cases] ' . ( $fc_apply ? 'apply' : 'dry run' ) );

foreach ( $fc_data as $fc_slug => $fc_groups ) {
	$fc_post = get_page_by_path( $fc_slug, OBJECT, 'cases' );
	if ( ! $fc_post ) {
		WP_CLI::warning( "[fill-cases] {$fc_slug}: case not found" );
		continue;
	}

	foreach ( $fc_groups as $fc_group => $fc_fields ) {
		$fc_current = get_field( $fc_group, $fc_post->ID );
		$fc_current = is_array( $fc_current ) ? $fc_current : array();
		$fc_new     = $fc_current;

		foreach ( $fc_fields as $fc_field => $fc_value ) {
			$fc_old      = trim( (string) ( $fc_current[ $fc_field ] ?? '' ) );
			$fc_writable = '' === $fc_old
				|| in_array( $fc_old, $fc_placeholders, true )
				|| ( 'client' === $fc_field && $fc_old === $fc_post->post_title );
			if ( ! $fc_writable ) {
				WP_CLI::log( "[fill-cases] #{$fc_post->ID} {$fc_slug} {$fc_group}.{$fc_field}: skip (filled)" );
				continue;
			}
			$fc_new[ $fc_field ] = $fc_value;
			++$fc_count;
			WP_CLI::log( "[fill-cases] #{$fc_post->ID} {$fc_slug} {$fc_group}.{$fc_field}: " . ( $fc_apply ? 'set' : 'would set' ) . ' «' . mb_substr( $fc_value, 0, 60 ) . '»' );
		}

		if ( $fc_apply && $fc_new !== $fc_current ) {
			update_field( $fc_group, $fc_new, $fc_post->ID );
			// update_field() returns false when some sub-fields keep their value: check by reading back.
			$fc_saved = get_field( $fc_group, $fc_post->ID );
			if ( ! is_array( $fc_saved ) || array_intersect_key( $fc_saved, $fc_new ) != $fc_new ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
				WP_CLI::warning( "[fill-cases] #{$fc_post->ID} {$fc_slug} {$fc_group}: write failed" );
			}
		}
	}
}

// «Галузь» (terms come from migrate-case-fields.php).
$fc_industries = array(
	'khmilclinic-redesign'   => 'Репродуктологія',
	'lada-clinic'            => 'Репродуктологія',
	'compliment'             => 'Естетична медицина',
	'seo-rabizo-clinic'      => 'Естетична медицина',
	'doctor-blago-local-seo' => 'Лікування залежностей',
	'lviv-medical-center'    => 'Багатопрофільні клініки',
);
foreach ( $fc_industries as $fc_slug => $fc_term_name ) {
	$fc_post = get_page_by_path( $fc_slug, OBJECT, 'cases' );
	$fc_term = get_term_by( 'name', $fc_term_name, 'case_industry' );
	if ( ! $fc_post || ! $fc_term ) {
		WP_CLI::warning( "[fill-cases] {$fc_slug}: " . ( $fc_post ? "term «{$fc_term_name}» not found — run migrate-case-fields.php apply first" : 'case not found' ) );
		continue;
	}
	if ( has_term( '', 'case_industry', $fc_post ) ) {
		WP_CLI::log( "[fill-cases] #{$fc_post->ID} {$fc_slug} case_industry: skip (filled)" );
		continue;
	}
	++$fc_count;
	WP_CLI::log( "[fill-cases] #{$fc_post->ID} {$fc_slug} case_industry: " . ( $fc_apply ? 'set' : 'would set' ) . " «{$fc_term_name}»" );
	if ( $fc_apply ) {
		$fc_result = wp_set_object_terms( $fc_post->ID, (int) $fc_term->term_id, 'case_industry' );
		if ( is_wp_error( $fc_result ) ) {
			WP_CLI::warning( "[fill-cases] #{$fc_post->ID} {$fc_slug} case_industry: " . $fc_result->get_error_message() );
		}
	}
}

WP_CLI::log( "[fill-cases] done: {$fc_count} fields " . ( $fc_apply ? 'set' : 'to set' ) );
