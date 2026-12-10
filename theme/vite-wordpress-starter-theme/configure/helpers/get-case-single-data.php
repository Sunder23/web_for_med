<?php
/**
 * Theme file.
 *
 * @package Vite_Starter
 */

/**
 * Term names of a case taxonomy, sorted by name.
 *
 * @param WP_Post $post     Case post.
 * @param string  $taxonomy Taxonomy name.
 * @return string[] Term names (empty on error or when nothing is assigned).
 */
function starter_get_case_term_names( $post, $taxonomy ) {
	$terms = get_the_terms( $post, $taxonomy );

	if ( is_wp_error( $terms ) ) {
		error_log( 'WARN [case-single] terms error for case ' . $post->ID . ' (' . $taxonomy . '): ' . $terms->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return array();
	}

	if ( ! is_array( $terms ) ) {
		return array();
	}

	$names = wp_list_pluck( $terms, 'name' );
	natcasesort( $names );

	return array_values( $names );
}

/**
 * Builds the data for the single case page: /*CASE*\/ label, sidebar details,
 * the «Хто робив» team (repeater case_team) and the number of sections for the "Section: NN/MM" counter.
 *
 * Fallbacks: client (case_details.client) → post title. live_url without a scheme
 * gets https:// (the field is plain text so editors can type "example.com").
 *
 * @param int|WP_Post $post Case post or ID.
 * @return array{client:string,details:array<int,array{key:string,label:string,value:string,url:string}>,team:array<int,array{id:int,name:string,url:string,avatar_id:int,role:string}>,sections_total:int}|null Page data, or null for an invalid post.
 */
function starter_get_case_single_data( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return null;
	}

	$details = starter_get_field( 'case_details', $post->ID, array() );
	$details = is_array( $details ) ? $details : array();

	$client = trim( (string) starter_get_array_value( $details, 'client', '' ) );
	if ( '' === $client ) {
		$client = get_the_title( $post );
		error_log( 'WARN [case-single] no client for case ' . $post->ID . ', using title' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	$statuses = starter_get_case_term_names( $post, 'case_status' );
	if ( count( $statuses ) > 1 ) {
		error_log( 'WARN [case-single] multiple statuses for case ' . $post->ID ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	$live_url = trim( (string) starter_get_array_value( $details, 'live_url', '' ) );
	if ( '' !== $live_url && ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $live_url ) ) {
		$live_url = 'https://' . ltrim( $live_url, '/' );
	}
	$live_label = trim( (string) starter_get_array_value( $details, 'live_label', '' ) );

	// Sidebar order as in the design; empty rows are dropped below. The key becomes a
	// BEM modifier (the status row is hidden on phones, Figma 3124:1416).
	$rows = array(
		'deliverables' => array( __( 'Deliverables', 'vite-starter' ), implode( ', ', starter_get_case_term_names( $post, 'case_deliverable' ) ), '' ),
		'technology'   => array( __( 'Technology', 'vite-starter' ), implode( ', ', starter_get_case_term_names( $post, 'case_technology' ) ), '' ),
		'industry'     => array( __( 'Галузь', 'vite-starter' ), implode( ', ', starter_get_case_term_names( $post, 'case_industry' ) ), '' ),
		'duration'     => array( __( 'Duration', 'vite-starter' ), trim( (string) starter_get_array_value( $details, 'duration', '' ) ), '' ),
		'status'       => array( __( 'Status', 'vite-starter' ), $statuses ? $statuses[0] : '', '' ),
		'live'         => array( __( 'Live Project', 'vite-starter' ), $live_url ? ( $live_label ? $live_label : __( 'View Website', 'vite-starter' ) ) : '', $live_url ),
	);

	$details_rows = array();
	foreach ( $rows as $row_key => $row ) {
		if ( '' === $row[1] ) {
			continue;
		}
		$details_rows[] = array(
			'key'   => $row_key,
			'label' => $row[0],
			'value' => $row[1],
			'url'   => $row[2],
		);
	}

	// «Хто робив»: rows without an existing user are skipped.
	$team      = array();
	$team_rows = starter_get_field( 'case_team', $post->ID, array() );
	foreach ( is_array( $team_rows ) ? $team_rows : array() as $team_row ) {
		$member = get_userdata( (int) starter_get_array_value( $team_row, 'member', 0 ) );
		if ( ! $member instanceof WP_User ) {
			error_log( 'WARN [case-single] case_team row without a user in case ' . $post->ID ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			continue;
		}
		$team[] = starter_get_user_card( $member ) + array( 'role' => trim( (string) starter_get_array_value( $team_row, 'role', '' ) ) );
	}

	// Section 01 is the intro, then one section per h2 of the content (JS re-counts from the DOM).
	$sections_total = 1 + count( starter_collect_headings( (string) $post->post_content ) );

	return array(
		'client'         => $client,
		'details'        => $details_rows,
		'team'           => $team,
		'sections_total' => $sections_total,
	);
}
