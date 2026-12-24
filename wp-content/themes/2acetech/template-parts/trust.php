<?php
/**
 * Trust strip under the hero.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

$items = ace_trust_items();
if ( ! $items ) {
	return;
}
// Short labels for phones, used only while an item keeps its default title.
$defaults = array();
foreach ( ace_trust_defaults() as $d ) {
	$defaults[ $d[0] ] = $d[1];
}
$short = array(
	'truck'  => 'Darmowa dostawa',
	'shield' => 'Bezpieczne zakupy',
	'clock'  => 'Wysyłka w 3 dni',
);
?>
<section class="trust" aria-label="<?php esc_attr_e( 'Why shop with us', '2acetech' ); ?>">
	<ul class="container trust__list">
		<?php foreach ( $items as $item ) : ?>
			<li class="trust__item">
				<span class="trust__icon"><?php echo ace_icon( $item[0], 26 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<?php $s = ( isset( $short[ $item[0] ], $defaults[ $item[0] ] ) && $defaults[ $item[0] ] === $item[1] ) ? $short[ $item[0] ] : ''; ?>
				<span>
					<strong<?php echo $s ? ' class="trust__long"' : ''; ?>><?php echo esc_html( $item[1] ); ?></strong>
					<?php if ( $s ) : ?><strong class="trust__short" aria-hidden="true"><?php echo esc_html( $s ); ?></strong><?php endif; ?>
					<small><?php echo esc_html( $item[2] ); ?></small>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
