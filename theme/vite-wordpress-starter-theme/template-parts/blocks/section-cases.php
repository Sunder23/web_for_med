<?php
/**
 * Theme file.
 *
 * Section: cases (Figma desktop 3061:1592, mobile 3025:351).
 *
 * @package Vite_Starter
 */

if ( empty( $args ) || ! is_array( $args ) ) {
	return;
}

// Real cases: the ones picked in the block, or all published ones (newest first).
$case_ids = ! empty( $args['cases'] ) && is_array( $args['cases'] ) ? array_map( 'absint', $args['cases'] ) : array();
if ( ! $case_ids ) {
	$case_ids = get_posts(
		array(
			'post_type'      => 'cases',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
}

// Cards link to the case only when Theme Options → Cases → "Посилання на кейси" is on.
$cases_linked = (bool) starter_get_option( 'cases_links_enabled' );

// Card: short description (falls back to the archive one), results, Галузь tags.
$items = array();
foreach ( $case_ids as $case_id ) {
	if ( 'publish' !== get_post_status( $case_id ) ) {
		continue;
	}
	$case_card = starter_get_case_card( $case_id );
	$case_text = $case_card ? $case_card['short'] : '';
	if ( '' === $case_text ) {
		error_log( 'WARN [section-cases] no description for case ' . $case_id ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
	// Card background: the case's featured image.
	$bg_id = (int) get_post_thumbnail_id( $case_id );
	if ( ! $bg_id ) {
		error_log( 'WARN [section-cases] no featured image for case ' . $case_id ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
	$items[] = array(
		'title'      => get_the_title( $case_id ),
		'url'        => $cases_linked ? (string) get_permalink( $case_id ) : '',
		'text'       => $case_text,
		'results'    => $case_card ? $case_card['results'] : array(),
		'industries' => $case_card ? $case_card['industries'] : array(),
		'bg_id'      => $bg_id,
	);
}

if ( ! $items ) {
	return;
}
?>
<section class="cases" id="cases">
	<div class="cases__wrap container">
		<div class="cases__header frame">
			<h2 class="section-title cases__title" data-aos="fade-in" data-aos-duration="600"><?php echo esc_html( $args['title'] ); ?></h2>
			<div class="cases__nav">
				<button type="button" class="cases__button" id="casePrev" aria-label="<?php esc_attr_e( 'Стрілка вліво', 'vite-starter' ); ?>">
					<svg width="31" height="33" viewBox="0 0 31 33" fill="none" xmlns="http://www.w3.org/2000/svg">
						<path d="M13.6757 16.5L23 6.91667L20.1622 4L8 16.5L20.1622 29L23 26.0833L13.6757 16.5Z" fill="#AEBBC4" />
					</svg>
				</button>
				<button type="button" class="cases__button" id="caseNext" aria-label="<?php esc_attr_e( 'Стрілка вправо', 'vite-starter' ); ?>">
					<svg width="31" height="33" viewBox="0 0 31 33" fill="none" xmlns="http://www.w3.org/2000/svg">
						<path d="M17.3243 16.5L8 6.91667L10.8378 4L23 16.5L10.8378 29L8 26.0833L17.3243 16.5Z" fill="#AEBBC4" />
					</svg>
				</button>
			</div>
		</div>
		<div class="cases-slider swiper" id="casesSlider">
			<div class="cases-slider__track swiper-wrapper">

				<?php foreach ( $items as $item ) : ?>
					<div class="cases-slide swiper-slide">
						<?php if ( $cases_linked ) : ?>
							<a class="cases-slide__inner" href="<?php echo esc_url( $item['url'] ); ?>">
						<?php else : ?>
							<div class="cases-slide__inner">
						<?php endif; ?>
							<div class="cases-slide__desc">
								<h3 class="cases-slide__title"><?php echo esc_html( $item['title'] ); ?></h3>
							</div>
							<div class="cases-slide__visual">
								<?php
								if ( $item['bg_id'] ) {
									echo wp_get_attachment_image(
										$item['bg_id'],
										'large',
										false,
										array(
											'class'   => 'cases-slide__bg',
											'alt'     => '',
											'loading' => 'lazy',
											'sizes'   => '(min-width: 1024px) 450px, (min-width: 766px) 50vw, 100vw',
										)
									);
								}
								?>
								<?php if ( $item['industries'] ) : ?>
									<ul class="cases-slide__tags">
										<?php foreach ( $item['industries'] as $industry ) : ?>
											<li class="tag cases-slide__tag"><?php echo esc_html( $industry ); ?></li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
								<?php if ( $item['text'] || $item['results'] ) : ?>
									<div class="cases-slide__card">
										<?php if ( $item['text'] ) : ?>
											<p class="cases-slide__text"><?php echo esc_html( $item['text'] ); ?></p>
										<?php endif; ?>
										<?php foreach ( $item['results'] as $result ) : ?>
											<p class="cases-slide__result"><?php echo esc_html( $result ); ?></p>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							</div>
						<?php if ( $cases_linked ) : ?>
							</a>
						<?php else : ?>
							</div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="cases__dots" id="casesDots"></div>
	</div>
</section>
