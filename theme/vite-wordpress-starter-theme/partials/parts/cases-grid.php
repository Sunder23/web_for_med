<?php
/**
 * Cases archive (/cases/) in the grid mode (Theme Options → Cases → «Архів кейсів як блог»):
 * the blog listing hero with the /*CASE ARCHIVE*\/ label and H1, two filter rows
 * («Тип робіт» = case_deliverable, «Галузь» = case_industry; a sticky sidebar from tablet,
 * above the cards below it) and a 2-column grid of blog cards
 * (partials/parts/blog-card.php, no author line) with the industry tags floating over the cover.
 *
 * All cases are rendered (posts_per_page = -1, cases-archive-query.php); the filters are
 * client-side (assets/src/js/components/caseFilters.js): one choice per row, rows
 * combine with AND. The filter block stays `hidden` without JS, so every case is listed.
 * Chips come from the terms of the listed cases only; a row with < 2 terms is skipped.
 *
 * @package Vite_Starter
 */

$starter_items = array();
$starter_rows  = array(
	'type'     => array(
		'label' => __( 'Тип робіт', 'vite-starter' ),
		'terms' => array(),
	),
	'industry' => array(
		'label' => __( 'Галузь', 'vite-starter' ),
		'terms' => array(),
	),
);

while ( have_posts() ) {
	the_post();
	$starter_item = starter_get_case_archive_item( get_post() );
	if ( $starter_item ) {
		$starter_items[ get_the_ID() ]      = $starter_item;
		$starter_rows['type']['terms']     += $starter_item['types'];
		$starter_rows['industry']['terms'] += $starter_item['industries'];
	}
}
rewind_posts();

$starter_rows = array_filter( $starter_rows, static fn( $row ) => count( $row['terms'] ) > 1 );
foreach ( $starter_rows as $starter_group => $starter_row ) {
	natcasesort( $starter_rows[ $starter_group ]['terms'] );
}

if ( ! $starter_items ) {
	error_log( 'WARN [cases-grid] no cases on the archive' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
}
?>
<main class="blog-archive cases-grid" data-cases-grid>
	<section class="blog-archive__hero">
		<div class="container">
			<div class="frame blog-archive__hero-inner">
				<span class="blog-archive__label">/*CASE ARCHIVE*/</span>
				<div class="blog-archive__heading">
					<h1 class="blog-archive__title"><?php post_type_archive_title(); ?></h1>
				</div>
			</div>
		</div>
	</section>

	<section class="blog-archive__list">
		<div class="container blog-archive__container cases-grid__layout">
			<?php if ( $starter_items ) : ?>
				<?php if ( $starter_rows ) : ?>
					<div class="case-filters" data-case-filters hidden>
						<?php foreach ( $starter_rows as $starter_group => $starter_row ) : ?>
							<div class="case-filters__row" role="group" aria-label="<?php echo esc_attr( $starter_row['label'] ); ?>">
								<span class="case-filters__caption"><?php echo esc_html( $starter_row['label'] ); ?></span>
								<div class="case-filters__chips">
								<button class="task-chip case-filters__chip" type="button" data-filter-group="<?php echo esc_attr( $starter_group ); ?>" data-filter-value="" aria-pressed="true">
									<?php esc_html_e( 'Усі', 'vite-starter' ); ?>
								</button>
								<?php foreach ( $starter_row['terms'] as $starter_slug => $starter_name ) : ?>
									<button class="task-chip case-filters__chip" type="button" data-filter-group="<?php echo esc_attr( $starter_group ); ?>" data-filter-value="<?php echo esc_attr( (string) $starter_slug ); ?>" aria-pressed="false">
										<?php echo esc_html( $starter_name ); ?>
									</button>
								<?php endforeach; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<div class="cases-grid__main">
				<div class="blog-archive__grid cases-grid__cards">
					<?php
					while ( have_posts() ) :
						the_post();
						$starter_item = $starter_items[ get_the_ID() ] ?? null;
						if ( ! $starter_item ) {
							continue;
						}
						?>
						<div
							class="cases-grid__item"
							data-types="<?php echo esc_attr( implode( ' ', array_keys( $starter_item['types'] ) ) ); ?>"
							data-industries="<?php echo esc_attr( implode( ' ', array_keys( $starter_item['industries'] ) ) ); ?>"
						>
							<?php if ( $starter_item['industries'] ) : ?>
								<ul class="cases-grid__tags">
									<?php foreach ( $starter_item['industries'] as $starter_name ) : ?>
										<li class="tag cases-grid__tag"><?php echo esc_html( $starter_name ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
							<?php
							get_template_part(
								'partials/parts/blog-card',
								null,
								array(
									'title_tag' => 'h2',
									'author'    => false,
									'sizes'     => '(min-width: 1024px) 520px, (min-width: 766px) 50vw, 100vw',
								)
							);
							?>
						</div>
					<?php endwhile; ?>
				</div>
				<p class="cases-grid__empty" hidden aria-live="polite"><?php esc_html_e( 'Кейсів за цими фільтрами немає.', 'vite-starter' ); ?></p>
				</div>
				<?php wp_reset_postdata(); ?>
			<?php else : ?>
				<p class="blog-archive__empty"><?php esc_html_e( 'Кейсів поки немає.', 'vite-starter' ); ?></p>
			<?php endif; ?>
		</div>
	</section>
</main>
