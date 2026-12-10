<?php
/**
 * Theme file.
 *
 * @package Vite_Starter
 */

/**
 * Enqueues a per-template stylesheet (and optional script) on top of the global "main" bundle.
 *
 * @param string      $handle Style/script handle.
 * @param string      $style  scss entry file name under assets/src/scss.
 * @param string|null $script Optional js entry file name under assets/src/js.
 * @param array       $script_deps Optional script dependency handles.
 * @return void
 */
function starter_enqueue_template_assets( $handle, $style, $script = null, array $script_deps = array() ) {
	$style_handle = starter_vite_register_style( $handle, $style, array( 'main' ) );
	if ( $style_handle ) {
		wp_enqueue_style( $style_handle );
	}

	if ( $script ) {
		$script_handle = starter_vite_register_script( $handle, $script, $script_deps );
		if ( $script_handle ) {
			wp_enqueue_script( $script_handle );
		}
	}
}

/**
 * Whether the current view is the blog listing: the posts page or a post archive
 * (category, tag, author, date) — partials/parts/blog-archive.php.
 *
 * @return bool
 */
function starter_is_blog_listing() {
	return is_home() || is_category() || is_tag() || is_author() || is_date();
}

/**
 * Whether /cases/ renders as the card grid with filters (partials/parts/cases-grid.php)
 * instead of the slider: Theme Options → Cases → «Архів кейсів як блог».
 *
 * @return bool
 */
function starter_is_cases_grid() {
	return is_post_type_archive( 'cases' ) && (bool) starter_get_option( 'cases_archive_grid' );
}

/**
 * Enqueues assets for CPT archives (the blog listing and /cases/ have their own).
 *
 * @return void
 */
function starter_enqueue_archive_assets() {
	if ( ! is_archive() || starter_is_blog_listing() || is_post_type_archive( 'cases' ) ) {
		return;
	}

	starter_enqueue_template_assets( 'starter-archive', 'archive.scss' );
}
add_action( 'wp_enqueue_scripts', 'starter_enqueue_archive_assets', 110 );

/**
 * Enqueues assets for the blog listing (cards, «Показати ще»).
 *
 * @return void
 */
function starter_enqueue_blog_archive_assets() {
	if ( ! starter_is_blog_listing() ) {
		return;
	}

	starter_enqueue_template_assets( 'starter-blog-archive', 'blog-archive.scss', 'blog-archive.js' );
}
add_action( 'wp_enqueue_scripts', 'starter_enqueue_blog_archive_assets', 110 );

/**
 * Enqueues assets for the cases archive: the card grid with filters or the vertical case slider.
 *
 * @return void
 */
function starter_enqueue_cases_archive_assets() {
	if ( ! is_post_type_archive( 'cases' ) ) {
		return;
	}

	if ( starter_is_cases_grid() ) {
		starter_enqueue_template_assets( 'starter-cases-grid', 'cases-grid.scss', 'cases-grid.js' );
		return;
	}

	starter_enqueue_template_assets( 'starter-cases-archive', 'cases-archive.scss', 'cases-archive.js' );
}
add_action( 'wp_enqueue_scripts', 'starter_enqueue_cases_archive_assets', 110 );

/**
 * Marks the slider cases archive on <body> (one-screen layout, no Lenis); the grid mode scrolls normally.
 *
 * @param string[] $classes Body classes.
 * @return string[] Modified body classes.
 */
function starter_cases_archive_body_class( $classes ) {
	if ( is_post_type_archive( 'cases' ) && ! starter_is_cases_grid() ) {
		$classes[] = 'is-cases-archive';
	}

	return $classes;
}
add_filter( 'body_class', 'starter_cases_archive_body_class' );

/**
 * Enqueues assets for the single directions template.
 *
 * @return void
 */
function starter_enqueue_single_cpt_assets() {
	if ( ! is_singular( 'directions' ) ) {
		return;
	}

	starter_enqueue_template_assets( 'starter-single-cpt', 'single-cpt.scss', 'single-cpt.js', array( 'jquery' ) );
}
add_action( 'wp_enqueue_scripts', 'starter_enqueue_single_cpt_assets', 110 );

/**
 * Enqueues assets for the single case template (layout, section counter).
 *
 * @return void
 */
function starter_enqueue_single_case_assets() {
	if ( ! is_singular( 'cases' ) ) {
		return;
	}

	starter_enqueue_template_assets( 'starter-single-case', 'single-case.scss', 'single-case.js' );
}
add_action( 'wp_enqueue_scripts', 'starter_enqueue_single_case_assets', 110 );

/**
 * Enqueues assets for the single blog post template.
 *
 * @return void
 */
function starter_enqueue_single_post_assets() {
	if ( ! is_singular( 'post' ) ) {
		return;
	}

	starter_enqueue_template_assets( 'starter-single-post', 'single-post.scss', 'single-post.js' );
}
add_action( 'wp_enqueue_scripts', 'starter_enqueue_single_post_assets', 110 );

/**
 * Enqueues assets for the 404 template.
 *
 * @return void
 */
function starter_enqueue_404_assets() {
	if ( ! is_404() ) {
		return;
	}

	starter_enqueue_template_assets( 'starter-error-404', 'error-404.scss' );
}
add_action( 'wp_enqueue_scripts', 'starter_enqueue_404_assets', 110 );
