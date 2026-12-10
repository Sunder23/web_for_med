<?php
/**
 * Theme file.
 *
 * @package Vite_Starter
 */

/**
 * Registers the "case_industry" taxonomy (Галузь: home case card tags, case sidebar).
 *
 * Hierarchical only for the checkbox UI; no public term pages.
 * Terms are created by scripts/migrate-case-fields.php.
 *
 * @return void
 */
function starter_register_case_industry_taxonomy() {
	register_taxonomy(
		'case_industry',
		array( 'cases' ),
		array(
			'labels'             => array(
				'name'          => __( 'Галузі', 'vite-starter' ),
				'singular_name' => __( 'Галузь', 'vite-starter' ),
				'menu_name'     => __( 'Галузі', 'vite-starter' ),
				'all_items'     => __( 'Всі галузі', 'vite-starter' ),
				'edit_item'     => __( 'Редагувати галузь', 'vite-starter' ),
				'add_new_item'  => __( 'Додати галузь', 'vite-starter' ),
				'new_item_name' => __( 'Назва галузі', 'vite-starter' ),
				'search_items'  => __( 'Шукати галузі', 'vite-starter' ),
				'not_found'     => __( 'Галузей не знайдено', 'vite-starter' ),
			),
			'description'        => __( 'Галузь клініки: стоматологія, репродуктологія… Виводиться: головна (теги картки), сторінка кейсу (бокова панель), архів кейсів (теги та фільтр).', 'vite-starter' ),
			'hierarchical'       => true,
			'public'             => false,
			'publicly_queryable' => false,
			'rewrite'            => false,
			'show_ui'            => true,
			'show_in_rest'       => true,
			'show_admin_column'  => true,
		)
	);
}
add_action( 'init', 'starter_register_case_industry_taxonomy' );
