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
 * Types / industries (case_deliverable / case_industry) are slug => name maps: slugs are
 * the grid filter values, names the tags and chip labels (partials/parts/cases-grid.php).
 *
 * @param int|WP_Post $post Case post or ID.
 * @return array{id:int,url:string,title:string,description:string,cover_id:int,types:array<string,string>,industries:array<string,string>}|null Item data, or null for an invalid post.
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
		'types'       => starter_get_case_term_map( $post, 'case_deliverable' ),
		'industries'  => starter_get_case_term_map( $post, 'case_industry' ),
	);
}

/**
 * Terms of a case as a slug => name map (cases archive grid filters).
 *
 * @param WP_Post $post     Case post.
 * @param string  $taxonomy Taxonomy name.
 * @return array<string,string> Slug => name, empty on error.
 */
function starter_get_case_term_map( WP_Post $post, $taxonomy ) {
	$terms = wp_get_post_terms( $post->ID, $taxonomy );

	if ( is_wp_error( $terms ) ) {
		error_log( 'WARN [cases-grid] term lookup failed for case ' . $post->ID . ': ' . $taxonomy ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return array();
	}

	return wp_list_pluck( $terms, 'name', 'slug' );
}
