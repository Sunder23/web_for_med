<?php
/** WebForMed calculator. Active only on /calculator/. */
defined( 'ABSPATH' ) || exit;
$wm_assets = array( 'wm-calculator.css', 'wm-matrix.js', 'wm-calculator.js' );
foreach ( $wm_assets as $wm_file ) {
    if ( ! is_readable( get_theme_file_path( $wm_file ) ) ) {
        require get_theme_file_path( 'page.php' );
        return;
    }
}
$wm_version = static function ( $file ) {
    return (string) filemtime( get_theme_file_path( $file ) );
};
wp_enqueue_style( 'wm-calculator', get_theme_file_uri( 'wm-calculator.css' ), array(), $wm_version( 'wm-calculator.css' ) );
wp_enqueue_script( 'wm-matrix', get_theme_file_uri( 'wm-matrix.js' ), array(), $wm_version( 'wm-matrix.js' ), true );
wp_enqueue_script( 'wm-calculator', get_theme_file_uri( 'wm-calculator.js' ), array( 'wm-matrix' ), $wm_version( 'wm-calculator.js' ), true );
get_header();
?>
<main id="main" class="site-main">
<?php while ( have_posts() ) : the_post(); ?>
<section id="wm" aria-label="Підбір інструментів просування"><div id="wm-panel"><noscript>Увімкніть JavaScript для підбору інструментів.</noscript></div><div id="wm-mail" hidden><h3>Отримайте детальний план на email</h3><p>У листі ви знайдете поради щодо кожного інструмента, додаткову рекомендацію та підказки для запису пацієнтів.</p></div><div class="wm-end" hidden><a href="mailto:sales@webformed.agency?subject=Стратегія%20просування">Отримати індивідуальну стратегію просування →</a></div></section>
<?php
// The original inline calculator remains in the editor for fallback on theme switch.
foreach ( parse_blocks( get_the_content() ) as $wm_block ) {
    if ( 'core/shortcode' === $wm_block['blockName'] && has_shortcode( $wm_block['innerHTML'], 'contact-form-7' ) ) {
        echo do_shortcode( $wm_block['innerHTML'] );
        break;
    }
}
endwhile;
?>
</main>
<?php get_footer();
