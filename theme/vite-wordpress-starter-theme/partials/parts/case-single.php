<?php
/**
 * Single case body (Figma 3061:891 / 3402:462 desktop, 3124:1383 mobile): utility bar with
 * the /*CASE: client*\/ label and the "Section: NN/MM" counter, then the intro (H1 only),
 * the "project metadata" sidebar (incl. «Хто робив»: the case_team members with their roles) and the content.
 *
 * One sidebar in the DOM: the grid areas put it between the intro and the content on
 * mobile and into a left column (not sticky) from `tablet`. Uses the current loop post.
 *
 * @package Vite_Starter
 */

$case_data = starter_get_case_single_data( get_post() );

if ( ! $case_data ) {
	return;
}

$case_total = (int) $case_data['sections_total'];
?>
<div class="case-single__bar">
	<div class="case-single__bar-inner">
		<span class="case-single__label">/*CASE: <?php echo esc_html( $case_data['client'] ); ?> */</span>
		<?php if ( $case_total > 1 ) : ?>
			<p class="case-single__counter" data-section-counter>
				<?php esc_html_e( 'Section', 'vite-starter' ); ?>: <span data-section-current>01</span>/<span data-section-total><?php echo esc_html( str_pad( (string) $case_total, 2, '0', STR_PAD_LEFT ) ); ?></span>
			</p>
		<?php endif; ?>
	</div>
</div>

<div class="container case-single__container">
	<div class="frame case-single__grid">
		<header class="case-single__intro">
			<?php the_title( '<h1 class="case-single__title">', '</h1>' ); ?>
		</header>

		<?php if ( $case_data['details'] || $case_data['team'] ) : ?>
			<aside class="case-single__meta" aria-label="<?php esc_attr_e( 'Деталі проєкту', 'vite-starter' ); ?>">
				<dl class="case-single__details">
					<?php foreach ( $case_data['details'] as $case_detail ) : ?>
						<div class="case-single__detail case-single__detail--<?php echo esc_attr( sanitize_html_class( $case_detail['key'] ) ); ?>">
							<dt class="case-single__detail-label"><?php echo esc_html( $case_detail['label'] ); ?></dt>
							<dd class="case-single__detail-value">
								<?php if ( '' !== $case_detail['url'] ) : ?>
									<a class="case-single__detail-link" href="<?php echo esc_url( $case_detail['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $case_detail['value'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $case_detail['value'] ); ?>
								<?php endif; ?>
							</dd>
						</div>
					<?php endforeach; ?>
					<?php if ( $case_data['team'] ) : ?>
						<div class="case-single__detail case-single__detail--team">
							<dt class="case-single__detail-label"><?php esc_html_e( 'Хто робив', 'vite-starter' ); ?></dt>
							<dd class="case-single__detail-value">
								<ul class="case-single__team">
									<?php foreach ( $case_data['team'] as $case_member ) : ?>
										<li class="case-single__member">
											<?php
											get_template_part(
												'partials/parts/post-author',
												null,
												array(
													'author' => $case_member,
													'note' => $case_member['role'],
													'show_date' => false,
												)
											);
											?>
										</li>
									<?php endforeach; ?>
								</ul>
							</dd>
						</div>
					<?php endif; ?>
				</dl>
			</aside>
		<?php endif; ?>

		<div class="entry-content case-single__content">
			<?php the_content(); ?>
		</div>
	</div>
</div>
