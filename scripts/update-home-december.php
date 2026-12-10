<?php
/**
 * Move the front page to the December 2026 redesign (Figma huDLClWg3dIpXyzLMuVHEs,
 * desktop 3674:757, testimonials mobile 3691:1265).
 *
 * - New hero and services images (scripts/data/home-december/).
 * - Clinics items link to their direction pages (CPT `directions`, by slug).
 * - Blocks: `quote` removed, `problems-solutions` moved above `services`,
 *   `testimonials` added after `why`; leftover `problems_*` and cases
 *   `bg_image` data dropped (those fields no longer exist).
 * - Cases slider: all published cases, cards link to the case (option
 *   `cases_links_enabled`); Promedi, Khmilclinic, Doctor Blago get their card
 *   backgrounds from the mock-up as featured images.
 *
 * Media is sideloaded once and tagged with `_starter_source`
 * (`home-december/<file>`), so re-running reuses the attachment.
 *
 * Args:
 *   (none)  dry run — logs what would change, writes nothing;
 *   apply   upload media and write the changes.
 *
 * Run: docker compose -f docker/compose.yml run --rm wpcli wp eval-file /scripts/update-home-december.php [apply]
 * (On Windows/Git Bash, prefix with MSYS_NO_PATHCONV=1.)
 *
 * @package Vite_Starter
 */

if ( ! defined( 'WP_CLI' ) ) {
	echo "This script must be run via WP-CLI (wp eval-file).\n";
	exit( 1 );
}

$hd_args  = isset( $args ) && is_array( $args ) ? $args : array();
$hd_apply = in_array( 'apply', $hd_args, true );
$hd_dir   = __DIR__ . '/data/home-december/';
$hd_warn  = 0;
$hd_log   = static function ( $msg ) {
	WP_CLI::log( '[home-december] ' . $msg );
};

/**
 * Attachment for $file: a tagged one, or (apply mode) a fresh sideload.
 *
 * @param string $file Absolute path.
 * @return int Attachment ID, -1 when it would be uploaded (dry run), 0 on failure.
 */
$hd_media = static function ( $file ) use ( $hd_apply, $hd_log, &$hd_warn ) {
	$source = 'home-december/' . basename( $file );
	$found  = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_starter_source', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off CLI script.
			'meta_value'     => $source, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One-off CLI script.
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	if ( ! file_exists( $file ) ) {
		WP_CLI::warning( "[home-december] source file missing: {$file}" );
		++$hd_warn;
		return 0;
	}
	if ( ! $hd_apply ) {
		$hd_log( "would upload {$source}" );
		return -1;
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	// media_handle_sideload() moves the file, so hand it a temp copy.
	$tmp = wp_tempnam( basename( $file ) );
	if ( ! $tmp || ! copy( $file, $tmp ) ) {
		WP_CLI::warning( "[home-december] cannot copy {$file} to a temp file" );
		++$hd_warn;
		return 0;
	}
	$id = media_handle_sideload(
		array(
			'name'     => basename( $file ),
			'tmp_name' => $tmp,
		),
		0
	);
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		WP_CLI::warning( "[home-december] upload failed for {$source}: " . $id->get_error_message() );
		++$hd_warn;
		return 0;
	}
	update_post_meta( $id, '_starter_source', $source );
	update_post_meta( $id, '_wp_attachment_image_alt', '' );
	$hd_log( "uploaded {$source} → #{$id}" );
	return (int) $id;
};

// --- Front page ----------------------------------------------------------

$hd_page_id = (int) get_option( 'page_on_front' );
$hd_page    = $hd_page_id ? get_post( $hd_page_id ) : null;
if ( ! $hd_page ) {
	WP_CLI::error( '[home-december] no static front page (page_on_front) is set.' );
}
$hd_log( sprintf( 'front page #%d "%s"%s', $hd_page_id, $hd_page->post_title, $hd_apply ? '' : ' (dry run)' ) );

// Named blocks only; whitespace between them is rebuilt on save.
$hd_blocks = array();
foreach ( parse_blocks( $hd_page->post_content ) as $hd_block ) {
	if ( ! empty( $hd_block['blockName'] ) ) {
		$hd_blocks[ $hd_block['blockName'] ] = $hd_block;
	}
}

$hd_hero     = $hd_media( $hd_dir . 'hero.webp' );
$hd_services = $hd_media( $hd_dir . 'services.webp' );
$hd_avatar   = $hd_media( $hd_dir . 'testimonial-avatar.webp' );

$hd_set = static function ( $name, $key, $value ) use ( &$hd_blocks, $hd_log, &$hd_warn ) {
	if ( ! isset( $hd_blocks[ $name ] ) ) {
		WP_CLI::warning( "[home-december] block {$name} not found" );
		++$hd_warn;
		return;
	}
	$hd_blocks[ $name ]['attrs']['data'][ $key ] = $value;
	$hd_log( "{$name}: {$key} → " . ( is_scalar( $value ) ? $value : wp_json_encode( $value, JSON_UNESCAPED_UNICODE ) ) );
};

// Hero and services images (one image for both hero breakpoints).
// 0 = upload failed (already warned): keep the current image.
if ( $hd_hero ) {
	$hd_set( 'acf/section-home-hero', 'image', $hd_hero );
	$hd_set( 'acf/section-home-hero', 'image_mobile', $hd_hero );
}
if ( $hd_services ) {
	$hd_set( 'acf/section-services', 'image', $hd_services );
}

// Clinics → direction pages (items in the order of the clinics grid).
$hd_directions = array( 'dentistry', 'aesthetic-medicine', 'reproductology', 'rehabilitation', 'multi-clinic', 'private-cabinet' );
foreach ( $hd_directions as $hd_i => $hd_slug ) {
	$hd_direction = get_page_by_path( $hd_slug, OBJECT, 'directions' );
	if ( ! $hd_direction ) {
		WP_CLI::warning( "[home-december] direction \"{$hd_slug}\" not found, clinics item {$hd_i} left without a link" );
		++$hd_warn;
		continue;
	}
	$hd_set(
		'acf/section-clinics',
		"items_{$hd_i}_link",
		array(
			'title'  => (string) ( $hd_blocks['acf/section-clinics']['attrs']['data'][ "items_{$hd_i}_title" ] ?? '' ),
			'url'    => (string) get_permalink( $hd_direction ),
			'target' => '',
		)
	);
	$hd_set( 'acf/section-clinics', "_items_{$hd_i}_link", 'field_starter_section_clinics_items_link' );
}

// Fields that no longer exist.
$hd_obsolete = array(
	'acf/section-problems-solutions' => '/^_?problems(_|$)/',
	'acf/section-cases'              => '/^_?bg_image$/',
);
foreach ( $hd_obsolete as $hd_name => $hd_pattern ) {
	foreach ( array_keys( $hd_blocks[ $hd_name ]['attrs']['data'] ?? array() ) as $hd_key ) {
		if ( preg_match( $hd_pattern, $hd_key ) ) {
			unset( $hd_blocks[ $hd_name ]['attrs']['data'][ $hd_key ] );
			$hd_log( "{$hd_name}: dropped {$hd_key}" );
		}
	}
}

// Card backgrounds (featured images) of the cases shown in the mock-up; the
// slider itself lists all published cases (empty `cases`).
$hd_cases = array(
	566 => 'case-promedi.webp',
	275 => 'case-khmilclinic.webp',
	579 => 'case-doctor-blago.webp',
);
$hd_set( 'acf/section-cases', 'cases', '' );

// Slider cards link to their cases (Theme Options → Cases).
if ( ! starter_get_option( 'cases_links_enabled' ) ) {
	$hd_log( 'option cases_links_enabled → 1' );
	if ( $hd_apply ) {
		update_field( 'cases_links_enabled', 1, 'options' );
	}
}

// Testimonials (Figma 3674:1605; names 2 and 3 are placeholders in the mock-up).
$hd_reviews = array(
	array( 'Медичний центр “Клініка професора Стефана Хміля”', 'Співпрацюємо вже не перший рік. Цінуємо, що команда самостійно вирішує технічні питання, пропонує покращення та завжди на зв’язку. Можемо спокійно зосередитися на роботі клініки.', 'Олена Парік' ),
	array( 'Медичний центр “Promedi”', 'Брав активну участь у створенні сайту: разом обговорювали структуру, дизайн і наповнення. Сподобалося, що команда враховувала мої побажання та аргументовано пропонувала власні рішення. Окреме дякую за можливість самостійно оновлювати інформацію на сайті.', 'Імя Прізвище' ),
	array( 'Клініка “Доктор Благо”', 'Працюємо разом вже кілька років. За цей час оновили сайт, додали нові послуги, займаємося просуванням у Google. На всі наші запити реагують оперативно, з бюджетом також допомагають визначитися. Співпрацею задоволені.', 'Імя Прізвище' ),
);

$hd_fk   = 'field_starter_section_testimonials_';
$hd_data = array(
	'title'  => 'Співпраця очима клієнтів',
	'_title' => $hd_fk . 'title',
	'items'  => count( $hd_reviews ),
	'_items' => $hd_fk . 'items',
);
foreach ( $hd_reviews as $hd_i => $hd_review ) {
	$hd_row = array(
		'company' => $hd_review[0],
		'text'    => $hd_review[1],
		'avatar'  => $hd_avatar,
		'name'    => $hd_review[2],
		'role'    => 'маркетолог',
	);
	foreach ( $hd_row as $hd_key => $hd_value ) {
		$hd_data[ "items_{$hd_i}_{$hd_key}" ]  = $hd_value;
		$hd_data[ "_items_{$hd_i}_{$hd_key}" ] = $hd_fk . 'items_' . $hd_key;
	}
}
if ( isset( $hd_blocks['acf/section-testimonials'] ) ) {
	$hd_log( 'acf/section-testimonials already on the page, content left as is' );
} else {
	$hd_blocks['acf/section-testimonials'] = array(
		'blockName'    => 'acf/section-testimonials',
		'attrs'        => array(
			'name' => 'acf/section-testimonials',
			'data' => $hd_data,
			'mode' => 'preview',
		),
		'innerBlocks'  => array(),
		'innerHTML'    => '',
		'innerContent' => array(),
	);
	$hd_log( 'acf/section-testimonials added (3 reviews)' );
}

// New order; `quote` is left out.
$hd_order = array( 'home-hero', 'clinics', 'problems-solutions', 'services', 'cases', 'process', 'why', 'testimonials' );
$hd_out   = array();
foreach ( $hd_order as $hd_slug ) {
	if ( isset( $hd_blocks[ 'acf/section-' . $hd_slug ] ) ) {
		$hd_out[] = $hd_blocks[ 'acf/section-' . $hd_slug ];
	}
}
$hd_rest = array_diff( array_keys( $hd_blocks ), array_map( static fn( $s ) => 'acf/section-' . $s, $hd_order ) );
foreach ( $hd_rest as $hd_name ) {
	$hd_log( "{$hd_name}: removed from the page" );
}
$hd_log( 'order: ' . implode( ', ', array_map( static fn( $b ) => $b['blockName'], $hd_out ) ) );

if ( $hd_apply ) {
	$hd_content = implode( "\n\n", array_map( 'serialize_block', $hd_out ) );
	$hd_result  = wp_update_post(
		array(
			'ID'           => $hd_page_id,
			'post_content' => wp_slash( $hd_content ),
		),
		true
	);
	if ( is_wp_error( $hd_result ) ) {
		WP_CLI::warning( '[home-december] wp_update_post failed — ' . $hd_result->get_error_message() );
		++$hd_warn;
	} else {
		$hd_log( "front page #{$hd_page_id} saved" );
	}
}

// --- Case featured images ------------------------------------------------

foreach ( $hd_cases as $hd_case_id => $hd_file ) {
	if ( 'cases' !== get_post_type( $hd_case_id ) ) {
		WP_CLI::warning( "[home-december] case #{$hd_case_id} not found" );
		++$hd_warn;
		continue;
	}
	$hd_image = $hd_media( $hd_dir . $hd_file );
	if ( $hd_image > 0 && (int) get_post_thumbnail_id( $hd_case_id ) === $hd_image ) {
		continue;
	}
	$hd_log( "case #{$hd_case_id}: featured image → {$hd_file}" );
	if ( $hd_apply && $hd_image > 0 ) {
		set_post_thumbnail( $hd_case_id, $hd_image );
	}
}

WP_CLI::success( sprintf( '[home-december] %s, %d warning(s).', $hd_apply ? 'applied' : 'dry run', $hd_warn ) );
