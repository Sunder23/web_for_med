<?php
/**
 * Team members as WP users, so cases can list them in «Хто робив» (ACF repeater case_team).
 *
 * For each member: creates the user if the login is missing (role author, random password,
 * no e-mail sent) and, when the user ACF field `user_avatar` is empty, sets it to the team
 * photo from the About page (attachment with `_starter_source = about/team-*.png`, uploaded
 * by update-about-page.php). Existing users and avatars are left alone.
 *
 * Args:
 *   (none)  dry run — logs what would change, writes nothing;
 *   apply   create the users and set the avatars.
 *
 * Run: docker compose -f docker/compose.yml run --rm wpcli wp eval-file /scripts/add-team-users.php [apply]
 * (On Windows/Git Bash, prefix with MSYS_NO_PATHCONV=1.)
 *
 * @package Vite_Starter
 */

if ( ! defined( 'WP_CLI' ) ) {
	echo "This script must be run via WP-CLI (wp eval-file).\n";
	exit( 1 );
}

if ( ! function_exists( 'update_field' ) ) {
	WP_CLI::error( '[team-users] ACF / SCF is not active' );
}

$tu_args  = isset( $args ) && is_array( $args ) ? $args : array();
$tu_apply = in_array( 'apply', $tu_args, true );

// login => [ first name, last name, About page photo ].
$tu_members = array(
	'valerii-syshchuk' => array( 'Валерій', 'Сищук', 'about/team-syschuk-2x.png' ),
	'iryna-buhutska'   => array( 'Іра', 'Бугуцька', 'about/team-buhutska-2x.png' ),
	'olha-unhurian'    => array( 'Оля', 'Унгурян', 'about/team-unhurian-2x.png' ),
	'max-kravchuk'     => array( 'Макс', 'Кравчук', 'about/team-kravchuk-2x.png' ),
);

WP_CLI::log( '[team-users] ' . ( $tu_apply ? 'apply' : 'dry run' ) );

foreach ( $tu_members as $tu_login => $tu_member ) {
	list( $tu_first, $tu_last, $tu_source ) = $tu_member;
	$tu_name                                = "{$tu_first} {$tu_last}";

	$tu_user    = get_user_by( 'login', $tu_login );
	$tu_user_id = $tu_user ? (int) $tu_user->ID : 0;
	if ( $tu_user_id ) {
		WP_CLI::log( "[team-users] {$tu_login}: exists (#{$tu_user_id})" );
	} elseif ( ! $tu_apply ) {
		WP_CLI::log( "[team-users] {$tu_login}: would create «{$tu_name}»" );
	} else {
		$tu_result = wp_insert_user(
			array(
				'user_login'   => $tu_login,
				'user_pass'    => wp_generate_password( 24 ),
				'user_email'   => $tu_login . '@example.invalid',
				'display_name' => $tu_name,
				'nickname'     => $tu_name,
				'first_name'   => $tu_first,
				'last_name'    => $tu_last,
				'role'         => 'author',
			)
		);
		if ( is_wp_error( $tu_result ) ) {
			WP_CLI::warning( "[team-users] {$tu_login}: cannot create — " . $tu_result->get_error_message() );
			continue;
		}
		$tu_user_id = (int) $tu_result;
		WP_CLI::log( "[team-users] {$tu_login}: created «{$tu_name}» → #{$tu_user_id}" );
	}

	if ( $tu_user_id && (int) get_field( 'user_avatar', 'user_' . $tu_user_id, false ) ) {
		WP_CLI::log( "[team-users] {$tu_login}: avatar already set" );
		continue;
	}

	$tu_found = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_starter_source', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off CLI script.
			'meta_value'     => $tu_source, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One-off CLI script.
		)
	);
	if ( ! $tu_found ) {
		WP_CLI::warning( "[team-users] {$tu_login}: photo {$tu_source} not in the media library — run update-about-page.php apply first" );
		continue;
	}

	$tu_avatar_id = (int) $tu_found[0];
	if ( ! $tu_apply ) {
		WP_CLI::log( "[team-users] {$tu_login}: would set avatar #{$tu_avatar_id}" );
		continue;
	}
	update_field( 'field_starter_user_profile_avatar', $tu_avatar_id, 'user_' . $tu_user_id );
	WP_CLI::log( "[team-users] {$tu_login}: avatar set to #{$tu_avatar_id}" );
}
