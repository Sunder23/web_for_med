<?php
/**
 * Theme file.
 *
 * @package Vite_Starter
 */

/**
 * Card data of a case (ACF group "case_card" + Галузь terms).
 *
 * Fallbacks: short ↔ archive description (each falls back to the other);
 * both empty → empty strings and a WARN.
 *
 * @param int|WP_Post $post Case post or ID.
 * @return array{short:string,archive:string,results:string[],industries:string[]}|null Card data, or null for an invalid post.
 */
function starter_get_case_card( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return null;
	}

	$card = starter_get_field( 'case_card', $post->ID, array() );
	$card = is_array( $card ) ? $card : array();

	$short   = trim( (string) starter_get_array_value( $card, 'short_description', '' ) );
	$archive = trim( (string) starter_get_array_value( $card, 'archive_description', '' ) );

	if ( '' === $short && '' === $archive ) {
		error_log( 'WARN [case-card] no description for case ' . $post->ID ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	$results = array();
	foreach ( array( 'result_1', 'result_2' ) as $result_key ) {
		$result = trim( (string) starter_get_array_value( $card, $result_key, '' ) );
		if ( '' !== $result ) {
			$results[] = $result;
		}
	}

	return array(
		'short'      => '' !== $short ? $short : $archive,
		'archive'    => '' !== $archive ? $archive : $short,
		'results'    => $results,
		'industries' => starter_get_case_term_names( $post, 'case_industry' ),
	);
}

/**
 * Builds the data for one case on the cases archive page.
 *
 * Description = card "archive" text (see starter_get_case_card()); cover = featured
 * image, otherwise 0 (the template renders starter_get_case_placeholder_image()).
 *
 * @param int|WP_Post $post Case post or ID.
 * @return array{id:int,url:string,title:string,description:string,cover_id:int}|null Item data, or null for an invalid post.
 */
function starter_get_case_archive_item( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return null;
	}

	$card     = starter_get_case_card( $post );
	$cover_id = (int) get_post_thumbnail_id( $post );

	if ( ! $cover_id ) {
		error_log( 'WARN [cases-archive] no cover for case ' . $post->ID . ', using placeholder' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	return array(
		'id'          => (int) $post->ID,
		'url'         => (string) get_permalink( $post ),
		'title'       => get_the_title( $post ),
		'description' => $card ? $card['archive'] : '',
		'cover_id'    => $cover_id,
	);
}
