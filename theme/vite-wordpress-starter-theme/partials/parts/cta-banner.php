<?php
/**
 * Final navy CTA banner at the end of a single post, case or direction. The button opens
 * the contact drawer (partials/parts/contact-drawer.php) instead of navigating.
 * Each empty value falls back to Theme Options → CTA (`cta_default`) on its own.
 *
 * @param array $args {
 *     @type string $title        Optional heading.
 *     @type string $text         Optional paragraph.
 *     @type string $button_label Optional button caption.
 * }
 *
 * @package Vite_Starter
 */

$cta_args    = is_array( $args ?? null ) ? $args : array();
$cta_default = (array) starter_get_option( 'cta_default', array() );

$cta_value = static function ( $key ) use ( $cta_args, $cta_default ) {
	$value = trim( (string) ( $cta_args[ $key ] ?? '' ) );

	return '' !== $value ? $value : trim( (string) ( $cta_default[ $key ] ?? '' ) );
};

$cta_title        = $cta_value( 'title' );
$cta_text         = $cta_value( 'text' );
$cta_button_label = $cta_value( 'button_label' );

if ( '' === $cta_text && '' === $cta_button_label ) {
	error_log( 'WARN [cta-banner] empty text and default, not rendered' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Project WARN logging.
	return;
}
?>
<section class="cta-banner">
	<div class="container cta-banner__container">
		<div class="frame cta-banner__frame">
			<div class="cta-banner__inner">
				<div class="cta-banner__content">
					<?php if ( '' !== $cta_title ) : ?>
						<h2 class="cta-banner__title"><?php echo esc_html( $cta_title ); ?></h2>
					<?php endif; ?>
					<?php if ( '' !== $cta_text ) : ?>
						<p class="cta-banner__text"><?php echo esc_html( $cta_text ); ?></p>
					<?php endif; ?>
				</div>
				<?php if ( '' !== $cta_button_label ) : ?>
					<a href="#contact-form" class="button button--primary cta-banner__button" data-contact-open><?php echo esc_html( $cta_button_label ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	</div>
</section>
