<?php
/**
 * Theme file.
 *
 * @package Vite_Starter
 */

get_header();
get_template_part( starter_is_cases_grid() ? 'partials/parts/cases-grid' : 'partials/parts/cases-archive' );
get_footer();
