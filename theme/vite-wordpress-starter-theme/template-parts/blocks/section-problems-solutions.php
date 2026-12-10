<?php
/**
 * Theme file.
 *
 * Section: problems-solutions — banner + solutions (Figma desktop 3674:812 →
 * 03_3 / 03_4, mobile 3180:3596). The problems row was dropped in the
 * December 2026 redesign. Solution icons are 50px stroke icons from
 * static/images/home/solution-*.svg, attached to the ACF `image` sub-field.
 *
 * @package Vite_Starter
 */

if ( empty( $args ) || ! is_array( $args ) ) {
	return;
}
$solutions   = isset( $args['solutions'] ) && is_array( $args['solutions'] ) ? $args['solutions'] : array();
$banner_text = isset( $args['banner_text'] ) ? (string) $args['banner_text'] : '';

if ( ! $solutions ) {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional WARN-level diagnostic (minimal logging policy).
	error_log( 'WARN [section-problems-solutions] solutions are empty' );
}
?>
<div class="problems-solutions">
	<div class="problems-solutions__inner">
		<?php if ( '' !== $banner_text ) : ?>
			<section class="banner">
				<div class="banner__wrap container">
					<div class="banner__inner frame">
						<h2 class="banner__text"><?php echo esc_html( $banner_text ); ?></h2>
					</div>
				</div>
			</section>
		<?php endif; ?>

		<section class="solutions" id="about">
			<div class="solutions__wrap container">
				<div class="solutions__inner">
					<?php foreach ( $solutions as $item ) : ?>
						<div class="solution-card info-card">
							<?php if ( ! empty( $item['image'] ) ) : ?>
								<div class="solution-card__media">
									<?php
									echo wp_get_attachment_image(
										(int) $item['image'],
										'full',
										false,
										array(
											'class' => 'solution-card__icon',
											'alt'   => '',
										)
									);
									?>
								</div>
							<?php endif; ?>
							<div class="solution-card__body info-card__body">
								<h3 class="solution-card__title card-title"><?php echo esc_html( $item['title'] ?? '' ); ?></h3>
								<p class="solution-card__text card-text"><?php echo esc_html( $item['text'] ?? '' ); ?></p>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	</div>
</div>
