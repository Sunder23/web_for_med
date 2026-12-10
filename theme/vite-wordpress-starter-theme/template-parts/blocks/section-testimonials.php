<?php
/**
 * Theme file.
 *
 * Section: testimonials «Співпраця очима клієнтів» (Figma desktop 3674:1605,
 * mobile 3691:1265). Review cards slide over the decorative grid (Swiper):
 * 3 per view from `tablet` with arrows, 2 from `mobile`, 1 on phones; dots
 * below `tablet` only.
 *
 * @package Vite_Starter
 */

if ( empty( $args ) || ! is_array( $args ) ) {
	return;
}

$section_title = (string) starter_get_array_value( $args, 'title', '' );
$items         = array();

foreach ( (array) starter_get_array_value( $args, 'items', array() ) as $index => $item ) {
	$text = is_array( $item ) ? trim( (string) ( $item['text'] ?? '' ) ) : '';
	if ( '' === $text ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional WARN-level diagnostic (minimal logging policy).
		error_log( 'WARN [section-testimonials] review ' . ( $index + 1 ) . ' has no text, skipped' );
		continue;
	}
	$items[] = $item;
}

if ( ! $items ) {
	return;
}
?>
<section class="testimonials">
	<div class="testimonials__wrap container">
		<div class="testimonials__header frame">
			<?php if ( '' !== $section_title ) : ?>
				<h2 class="section-title testimonials__title" data-aos="fade-in" data-aos-duration="600"><?php echo esc_html( $section_title ); ?></h2>
			<?php endif; ?>
			<div class="testimonials__nav">
				<button type="button" class="testimonials__button" data-testimonials-prev aria-label="<?php esc_attr_e( 'Попередній відгук', 'vite-starter' ); ?>">
					<svg width="31" height="33" viewBox="0 0 31 33" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
						<path d="M13.6757 16.5L23 6.91667L20.1622 4L8 16.5L20.1622 29L23 26.0833L13.6757 16.5Z" fill="#AEBBC4" />
					</svg>
				</button>
				<button type="button" class="testimonials__button" data-testimonials-next aria-label="<?php esc_attr_e( 'Наступний відгук', 'vite-starter' ); ?>">
					<svg width="31" height="33" viewBox="0 0 31 33" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
						<path d="M17.3243 16.5L8 6.91667L10.8378 4L23 16.5L10.8378 29L8 26.0833L17.3243 16.5Z" fill="#AEBBC4" />
					</svg>
				</button>
			</div>
		</div>
		<div class="testimonials__body grid-lines">
			<div class="testimonials__slider swiper" data-testimonials-slider>
				<div class="testimonials__track swiper-wrapper">
					<?php foreach ( $items as $item ) : ?>
						<div class="testimonials__slide swiper-slide">
							<figure class="testimonial">
								<?php if ( ! empty( $item['company'] ) ) : ?>
									<p class="testimonial__company"><?php echo esc_html( $item['company'] ); ?></p>
								<?php endif; ?>
								<blockquote class="testimonial__text">
									<p><?php echo esc_html( $item['text'] ); ?></p>
								</blockquote>
								<?php if ( ! empty( $item['name'] ) || ! empty( $item['avatar'] ) ) : ?>
									<figcaption class="testimonial__author">
										<?php
										if ( ! empty( $item['avatar'] ) ) {
											echo wp_get_attachment_image(
												(int) $item['avatar'],
												'thumbnail',
												false,
												array(
													'class' => 'testimonial__avatar',
													'alt' => '',
													'loading' => 'lazy',
												)
											);
										}
										?>
										<span class="testimonial__person">
											<span class="testimonial__name"><?php echo esc_html( $item['name'] ?? '' ); ?></span>
											<?php if ( ! empty( $item['role'] ) ) : ?>
												<span class="testimonial__role"><?php echo esc_html( $item['role'] ); ?></span>
											<?php endif; ?>
										</span>
									</figcaption>
								<?php endif; ?>
							</figure>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="testimonials__dots" data-testimonials-dots></div>
		</div>
	</div>
</section>
