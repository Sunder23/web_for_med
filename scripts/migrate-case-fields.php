<?php
/**
 * Moves case data from the old Case Page fields to the new ones (December 2026 cleanup).
 *
 * Old meta (no longer registered in ACF) is read raw with get_post_meta() and never deleted:
 *   - case_card.archive_description ← case_archive_description → case_hero_subtitle;
 *   - case_card.short_description   ← case_done;
 *   - case_details.client           ← case_intro_project_name → case_intro_client;
 *   - featured image                ← case_archive_cover → case_intro_image (only without a thumbnail);
 *   - case_intro_text               → prepended to post_content as paragraph blocks
 *                                     (skipped when the text is already in the content).
 * New fields that are already filled are left alone. Also creates the «Галузь» terms.
 *
 * Args:
 *   (none)  dry run — logs what would change, writes nothing;
 *   apply   write the changes.
 *
 * Run: docker compose -f docker/compose.yml run --rm wpcli wp eval-file /scripts/migrate-case-fields.php [apply]
 * (On Windows/Git Bash, prefix with MSYS_NO_PATHCONV=1.) On production: deploy, dry run, then apply.
 *
 * @package Vite_Starter
 */

if ( ! defined( 'WP_CLI' ) ) {
	echo "This script must be run via WP-CLI (wp eval-file).\n";
	exit( 1 );
}

if ( ! function_exists( 'update_field' ) ) {
	WP_CLI::error( '[migrate-cases] ACF / SCF is not active' );
}

if ( ! taxonomy_exists( 'case_industry' ) ) {
	WP_CLI::error( '[migrate-cases] taxonomy case_industry is not registered — deploy the theme first' );
}

$mc_args  = isset( $args ) && is_array( $args ) ? $args : array();
$mc_apply = in_array( 'apply', $mc_args, true );
$mc_stats = array(
	'set'     => 0,
	'skip'    => 0,
	'failed'  => 0,
	'nothing' => 0,
);

WP_CLI::log( '[migrate-cases] ' . ( $mc_apply ? 'apply' : 'dry run' ) );

// 1. «Галузь» terms.
$mc_industries = array(
	'Стоматологія',
	'Репродуктологія',
	'Естетична медицина',
	'Лікування залежностей',
	'Реабілітаційні центри',
	'Багатопрофільні клініки',
	'Приватні кабінети',
);
foreach ( $mc_industries as $mc_industry ) {
	if ( term_exists( $mc_industry, 'case_industry' ) ) {
		WP_CLI::log( "[migrate-cases] term «{$mc_industry}»: exists" );
		continue;
	}
	if ( ! $mc_apply ) {
		WP_CLI::log( "[migrate-cases] term «{$mc_industry}»: would create" );
		continue;
	}
	$mc_term = wp_insert_term( $mc_industry, 'case_industry' );
	if ( is_wp_error( $mc_term ) ) {
		WP_CLI::warning( "[migrate-cases] term «{$mc_industry}»: " . $mc_term->get_error_message() );
	} else {
		WP_CLI::log( "[migrate-cases] term «{$mc_industry}»: created" );
	}
}

/**
 * First non-empty trimmed raw meta value of a post.
 *
 * @param int      $post_id Post ID.
 * @param string[] $keys    Meta keys in priority order.
 * @return string Value, or '' when all are empty.
 */
function mc_first_meta( $post_id, $keys ) {
	foreach ( $keys as $key ) {
		$value = trim( (string) get_post_meta( $post_id, $key, true ) );
		if ( '' !== $value ) {
			return $value;
		}
	}
	return '';
}

/**
 * Turns the old intro text (plain or HTML) into paragraph blocks.
 *
 * @param string $text Intro text.
 * @return string Block markup.
 */
function mc_intro_blocks( $text ) {
	$html = false !== stripos( $text, '<p' ) ? $text : wpautop( $text );
	preg_match_all( '#<p[^>]*>(.*?)</p>#is', $html, $matches );
	$parts = $matches[1] ? $matches[1] : array( $html );

	$blocks = '';
	foreach ( $parts as $part ) {
		$part = trim( wp_kses_post( $part ) );
		if ( '' !== $part ) {
			$blocks .= "<!-- wp:paragraph -->\n<p>{$part}</p>\n<!-- /wp:paragraph -->\n\n";
		}
	}
	return $blocks;
}

// 2. Cases (any status).
$mc_posts = get_posts(
	array(
		'post_type'      => 'cases',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'orderby'        => 'ID',
		'order'          => 'ASC',
	)
);

foreach ( $mc_posts as $mc_post ) {
	$mc_id      = (int) $mc_post->ID;
	$mc_label   = "#{$mc_id} {$mc_post->post_name} ({$mc_post->post_status})";
	$mc_changed = false;

	$mc_log = static function ( $field, $state, $value = '' ) use ( $mc_label, &$mc_stats ) {
		$state_key = 0 === strpos( $state, 'skip' ) ? 'skip' : ( 'failed' === $state ? 'failed' : 'set' );
		++$mc_stats[ $state_key ];
		$line = "[migrate-cases] {$mc_label} {$field}: {$state}" . ( '' !== $value ? ' «' . mb_substr( $value, 0, 60 ) . '»' : '' );
		if ( 'failed' === $state ) {
			WP_CLI::warning( $line );
		} else {
			WP_CLI::log( $line );
		}
	};
	$mc_done = $mc_apply ? 'set' : 'would set';

	// Card texts.
	$mc_card     = get_field( 'case_card', $mc_id );
	$mc_card     = is_array( $mc_card ) ? $mc_card : array();
	$mc_card_new = $mc_card;
	$mc_sources  = array(
		'archive_description' => mc_first_meta( $mc_id, array( 'case_archive_description', 'case_hero_subtitle' ) ),
		'short_description'   => mc_first_meta( $mc_id, array( 'case_done' ) ),
	);
	foreach ( $mc_sources as $mc_field => $mc_value ) {
		if ( '' === $mc_value ) {
			continue;
		}
		if ( '' !== trim( (string) ( $mc_card[ $mc_field ] ?? '' ) ) ) {
			$mc_log( "case_card.{$mc_field}", 'skip (filled)' );
			continue;
		}
		$mc_card_new[ $mc_field ] = $mc_value;
		$mc_log( "case_card.{$mc_field}", $mc_done, $mc_value );
	}
	if ( $mc_card_new !== $mc_card ) {
		$mc_changed = true;
		// update_field() returns false when some sub-fields keep their value: check by reading back.
		if ( $mc_apply ) {
			update_field( 'case_card', $mc_card_new, $mc_id );
			if ( get_field( 'case_card', $mc_id ) != $mc_card_new ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
				$mc_log( 'case_card', 'failed' );
			}
		}
	}

	// Client.
	$mc_client = mc_first_meta( $mc_id, array( 'case_intro_project_name', 'case_intro_client' ) );
	if ( '' !== $mc_client ) {
		$mc_details = get_field( 'case_details', $mc_id );
		$mc_details = is_array( $mc_details ) ? $mc_details : array();
		if ( '' !== trim( (string) ( $mc_details['client'] ?? '' ) ) ) {
			$mc_log( 'case_details.client', 'skip (filled)' );
		} else {
			$mc_changed = true;
			$mc_log( 'case_details.client', $mc_done, $mc_client );
			$mc_details['client'] = $mc_client;
			if ( $mc_apply ) {
				update_field( 'case_details', $mc_details, $mc_id );
				if ( get_field( 'case_details', $mc_id ) != $mc_details ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
					$mc_log( 'case_details', 'failed' );
				}
			}
		}
	}

	// Featured image.
	if ( ! has_post_thumbnail( $mc_id ) ) {
		foreach ( array( 'case_archive_cover', 'case_intro_image' ) as $mc_key ) {
			$mc_image = (int) get_post_meta( $mc_id, $mc_key, true );
			if ( ! $mc_image || ! wp_attachment_is_image( $mc_image ) ) {
				continue;
			}
			$mc_changed = true;
			$mc_log( 'featured image', $mc_done, "{$mc_key} → {$mc_image}" );
			if ( $mc_apply && ! set_post_thumbnail( $mc_id, $mc_image ) ) {
				$mc_log( 'featured image', 'failed' );
			}
			break;
		}
	}

	// Intro text → start of the content.
	$mc_intro = trim( (string) get_post_meta( $mc_id, 'case_intro_text', true ) );
	if ( '' !== $mc_intro ) {
		$mc_needle  = mb_substr( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $mc_intro ) ) ), 0, 80 );
		$mc_content = preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $mc_post->post_content ) );
		if ( '' === $mc_needle || false !== mb_strpos( $mc_content, $mc_needle ) ) {
			$mc_log( 'post_content intro', 'skip (already in content)' );
		} else {
			$mc_changed = true;
			$mc_log( 'post_content intro', $mc_apply ? 'prepended' : 'would prepend', $mc_needle );
			if ( $mc_apply ) {
				$mc_result = wp_update_post(
					array(
						'ID'           => $mc_id,
						'post_content' => mc_intro_blocks( $mc_intro ) . $mc_post->post_content,
					),
					true
				);
				if ( is_wp_error( $mc_result ) ) {
					$mc_log( 'post_content intro', 'failed', $mc_result->get_error_message() );
				}
			}
		}
	}

	if ( ! $mc_changed ) {
		++$mc_stats['nothing'];
		WP_CLI::log( "[migrate-cases] {$mc_label}: nothing to migrate" );
	}

	// Report what is still missing after the migration.
	$mc_has_text   = '' !== trim( (string) ( $mc_card_new['short_description'] ?? '' ) ) || '' !== trim( (string) ( $mc_card_new['archive_description'] ?? '' ) );
	$mc_has_client = '' !== $mc_client || '' !== trim( (string) ( get_field( 'case_details', $mc_id )['client'] ?? '' ) );
	if ( ! $mc_has_text ) {
		WP_CLI::warning( "[migrate-cases] {$mc_label}: no card text — fill «Картка кейсу»" );
	}
	if ( ! $mc_has_client ) {
		WP_CLI::warning( "[migrate-cases] {$mc_label}: no client — the label falls back to the title" );
	}
}

WP_CLI::log(
	sprintf(
		'[migrate-cases] done (%s): %d cases, %d fields %s, %d skipped, %d failed, %d with nothing to migrate',
		$mc_apply ? 'apply' : 'dry run',
		count( $mc_posts ),
		$mc_stats['set'],
		$mc_apply ? 'set' : 'to set',
		$mc_stats['skip'],
		$mc_stats['failed'],
		$mc_stats['nothing']
	)
);
