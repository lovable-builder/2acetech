<?php
/**
 * The Occasions screen in wp-admin.
 *
 * @package 2ace-seasons
 */

defined( 'ABSPATH' ) || exit;

class ACEASEAS_Admin {

	const CAP = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_aceseas_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function menu() {
		add_menu_page( __( 'Occasions', '2ace-seasons' ), __( 'Occasions', '2ace-seasons' ), self::CAP, 'aceseas', array( __CLASS__, 'page' ), 'dashicons-calendar-alt', 58 );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_aceseas' !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'aceseas-admin', ACEASEAS_URL . 'assets/admin.js', array( 'jquery', 'wp-color-picker' ), ACEASEAS_VERSION, true );
		wp_add_inline_style( 'wp-color-picker', '.aceseas-pack{background:#fff;border:1px solid #dcdcde;border-radius:8px;margin:0 0 12px;padding:0}.aceseas-pack>summary{cursor:pointer;padding:12px 16px;font-weight:600;display:flex;align-items:center;gap:10px;list-style:none}.aceseas-pack>summary::-webkit-details-marker{display:none}.aceseas-pack[open]>summary{border-bottom:1px solid #dcdcde}.aceseas-pack__body{padding:14px 16px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 24px}.aceseas-pack__body .full{grid-column:1/-1}.aceseas-pack label{font-weight:600;display:block;margin-bottom:4px}.aceseas-chip{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600;background:#f0f0f1;color:#50575e}.aceseas-chip.on{background:#d1f0dc;color:#0a5d2b}.aceseas-swatch{width:14px;height:14px;border-radius:50%;display:inline-block;border:1px solid rgba(0,0,0,.2)}.aceseas-thumbs{display:flex;gap:10px;flex-wrap:wrap;margin:8px 0}.aceseas-thumbs img{height:84px;width:auto;background:#222;border-radius:6px;padding:4px}.aceseas-mascot img{max-height:90px;width:auto;display:block;margin:6px 0;background:#222;border-radius:6px}@media(max-width:900px){.aceseas-pack__body{grid-template-columns:1fr}}' );
	}

	/**
	 * "24.11 – 30.11" for a pack this year.
	 *
	 * @param array $pack Pack.
	 * @return string
	 */
	private static function dates_label( $pack ) {
		if ( $pack['custom_start'] && $pack['custom_end'] ) {
			return wp_date( 'j.m.Y', strtotime( $pack['custom_start'] ) ) . ' – ' . wp_date( 'j.m.Y', strtotime( $pack['custom_end'] ) );
		}
		$year = (int) substr( aceseas_today(), 0, 4 );
		$r    = call_user_func( $pack['range'], $year );
		return wp_date( 'j.m', strtotime( $r[0] ) ) . ' – ' . wp_date( 'j.m', strtotime( $r[1] ) );
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$s       = aceseas_settings();
		$presets = aceseas_presets();
		$active  = aceseas_active();
		$effects = array(
			'none'     => __( 'None', '2ace-seasons' ),
			'snow'     => __( 'Snow', '2ace-seasons' ),
			'confetti' => __( 'Confetti', '2ace-seasons' ),
			'leaves'   => __( 'Leaves', '2ace-seasons' ),
			'hearts'   => __( 'Hearts', '2ace-seasons' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Occasions', '2ace-seasons' ); ?></h1>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved. The shop cache was emptied, so the change is live.', '2ace-seasons' ); ?></p></div>
			<?php endif; ?>

			<p>
				<strong><?php esc_html_e( 'On the shop right now:', '2ace-seasons' ); ?></strong>
				<?php if ( $active ) : ?>
					<span class="aceseas-chip on"><?php echo esc_html( $active['name'] ); ?></span>
					<?php if ( ! empty( $active['active_range'] ) ) : ?>
						<span class="description"><?php echo esc_html( sprintf( /* translators: 1: start date, 2: end date */ __( 'until %s', '2ace-seasons' ), wp_date( 'j.m.Y', strtotime( $active['active_range'][1] ) ) ) ); ?></span>
					<?php endif; ?>
				<?php else : ?>
					<span class="aceseas-chip"><?php esc_html_e( 'Normal look (no occasion)', '2ace-seasons' ); ?></span>
				<?php endif; ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="aceseas_save">
				<?php wp_nonce_field( 'aceseas_save' ); ?>

				<h2><?php esc_html_e( 'The switch', '2ace-seasons' ); ?></h2>
				<fieldset>
					<p><label><input type="radio" name="mode" value="auto" <?php checked( $s['mode'], 'auto' ); ?>> <strong><?php esc_html_e( 'Automatic', '2ace-seasons' ); ?></strong> — <?php esc_html_e( 'each occasion turns on and off by itself on its dates (below). Turn an occasion off with its checkbox if you do not want it.', '2ace-seasons' ); ?></label></p>
					<p><label><input type="radio" name="mode" value="manual" <?php checked( $s['mode'], 'manual' ); ?>> <strong><?php esc_html_e( 'Manual', '2ace-seasons' ); ?></strong> — <?php esc_html_e( 'show this one now, whatever the date, until you switch it off:', '2ace-seasons' ); ?></label>
						<select name="manual">
							<?php foreach ( $presets as $id => $p ) : ?>
								<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $s['manual'], $id ); ?>><?php echo esc_html( $p['name'] ); ?></option>
							<?php endforeach; ?>
						</select></p>
					<p><label><input type="radio" name="mode" value="off" <?php checked( $s['mode'], 'off' ); ?>> <strong><?php esc_html_e( 'Off', '2ace-seasons' ); ?></strong> — <?php esc_html_e( 'always the normal look.', '2ace-seasons' ); ?></label></p>
				</fieldset>

				<h2><?php esc_html_e( 'Occasions', '2ace-seasons' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Open one to change its banner text, colours, effect, dates and mascot. Use Preview to see it on the shop (only you see the preview).', '2ace-seasons' ); ?></p>

				<?php
				foreach ( array_keys( $presets ) as $id ) :
					$pack = aceseas_pack( $id );
					$name = 'packs[' . $id . ']';
					$img  = $pack['mascot'] ? wp_get_attachment_image_url( $pack['mascot'], 'medium' ) : '';
					?>
					<details class="aceseas-pack">
						<summary>
							<span class="aceseas-swatch" style="background:<?php echo esc_attr( $pack['accent'] ); ?>"></span>
							<?php echo esc_html( $pack['name'] ); ?>
							<span class="description" style="font-weight:400"><?php echo esc_html( self::dates_label( $pack ) ); ?></span>
							<?php if ( $active && $active['id'] === $id ) : ?><span class="aceseas-chip on"><?php esc_html_e( 'on now', '2ace-seasons' ); ?></span><?php endif; ?>
						</summary>
						<div class="aceseas-pack__body">
							<p class="full">
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $pack['enabled'] ); ?>> <?php esc_html_e( 'Use this occasion (in Automatic mode)', '2ace-seasons' ); ?></label>
								<a class="button" href="<?php echo esc_url( add_query_arg( 'ace_season', $id, home_url( '/' ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview on the shop', '2ace-seasons' ); ?></a>
							</p>
							<p class="full"><label><?php esc_html_e( 'Banner text', '2ace-seasons' ); ?></label>
								<input type="text" class="large-text" name="<?php echo esc_attr( $name ); ?>[text]" value="<?php echo esc_attr( $pack['text'] ); ?>"></p>
							<p><label><?php esc_html_e( 'Banner link (optional)', '2ace-seasons' ); ?></label>
								<input type="url" class="regular-text" name="<?php echo esc_attr( $name ); ?>[link]" value="<?php echo esc_attr( $pack['link'] ); ?>" placeholder="https://2acetech.pl/sklep/"></p>
							<p><label><?php esc_html_e( 'Falling effect', '2ace-seasons' ); ?></label>
								<select name="<?php echo esc_attr( $name ); ?>[effect]">
									<?php foreach ( $effects as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $pack['effect'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select></p>
							<p><label><?php esc_html_e( 'Accent colour (buttons, highlights)', '2ace-seasons' ); ?></label>
								<input type="text" class="aceseas-color" name="<?php echo esc_attr( $name ); ?>[accent]" value="<?php echo esc_attr( $pack['accent'] ); ?>"></p>
							<p><label><?php esc_html_e( 'Accent colour, darker (hover)', '2ace-seasons' ); ?></label>
								<input type="text" class="aceseas-color" name="<?php echo esc_attr( $name ); ?>[accent_dark]" value="<?php echo esc_attr( $pack['accent_dark'] ); ?>"></p>
							<p><label><?php esc_html_e( 'Banner background', '2ace-seasons' ); ?></label>
								<input type="text" class="aceseas-color" name="<?php echo esc_attr( $name ); ?>[bar_bg]" value="<?php echo esc_attr( $pack['bar_bg'] ); ?>"></p>
							<p><label><?php esc_html_e( 'Banner text colour', '2ace-seasons' ); ?></label>
								<input type="text" class="aceseas-color" name="<?php echo esc_attr( $name ); ?>[bar_fg]" value="<?php echo esc_attr( $pack['bar_fg'] ); ?>"></p>
							<p><label><?php esc_html_e( 'Coupon colour (home page "Niespodzianka dnia" coupon)', '2ace-seasons' ); ?></label>
								<input type="text" class="aceseas-color" name="<?php echo esc_attr( $name ); ?>[coupon]" value="<?php echo esc_attr( $pack['coupon'] ); ?>"></p>
							<p><label><?php esc_html_e( 'Picture background (home page panda greeting)', '2ace-seasons' ); ?></label>
								<input type="text" class="aceseas-color" name="<?php echo esc_attr( $name ); ?>[scene]" value="<?php echo esc_attr( $pack['scene'] ); ?>"></p>
							<p><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[countdown]" value="1" <?php checked( $pack['countdown'] ); ?>> <?php esc_html_e( 'Show a countdown to the last day', '2ace-seasons' ); ?></label></p>
							<p><label><?php esc_html_e( 'Own dates (optional, replace the built-in ones)', '2ace-seasons' ); ?></label>
								<input type="date" name="<?php echo esc_attr( $name ); ?>[custom_start]" value="<?php echo esc_attr( $pack['custom_start'] ); ?>">
								–
								<input type="date" name="<?php echo esc_attr( $name ); ?>[custom_end]" value="<?php echo esc_attr( $pack['custom_end'] ); ?>"></p>
							<div class="full">
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[decor_on]" value="1" <?php checked( $pack['decor_on'] ); ?> <?php disabled( empty( $pack['art']['decor'] ) ); ?>> <?php esc_html_e( 'Characters and decorations at the sides of the page', '2ace-seasons' ); ?></label>
								<p class="description"><?php esc_html_e( 'Small pictures in the margins beside the content. They never cover the shop. On wide screens they are full size; on laptops (about 1340 px and up) they are smaller and peek in from the edge; phones and small windows do not show them.', '2ace-seasons' ); ?></p>
								<?php if ( ! empty( $pack['art']['decor'] ) ) : ?>
									<p class="aceseas-thumbs"><?php foreach ( $pack['art']['decor'] as $item ) : ?><img src="<?php echo esc_url( $item['url'] ); ?>" alt=""><?php endforeach; ?></p>
								<?php endif; ?>
							</div>
							<div class="full aceseas-mascot">
								<label><?php esc_html_e( 'Footer mascot', '2ace-seasons' ); ?></label>
								<p>
									<label style="display:inline;font-weight:400"><input type="radio" name="<?php echo esc_attr( $name ); ?>[mascot_mode]" value="preset" <?php checked( $pack['mascot_mode'], 'preset' ); ?> <?php disabled( empty( $pack['art']['mascot'] ) ); ?>> <?php esc_html_e( 'Built-in costume', '2ace-seasons' ); ?></label> &nbsp;
									<label style="display:inline;font-weight:400"><input type="radio" name="<?php echo esc_attr( $name ); ?>[mascot_mode]" value="default" <?php checked( $pack['mascot_mode'], 'default' ); ?>> <?php esc_html_e( 'Normal panda', '2ace-seasons' ); ?></label> &nbsp;
									<label style="display:inline;font-weight:400"><input type="radio" name="<?php echo esc_attr( $name ); ?>[mascot_mode]" value="custom" <?php checked( $pack['mascot_mode'], 'custom' ); ?>> <?php esc_html_e( 'My own picture', '2ace-seasons' ); ?></label>
								</p>
								<?php if ( ! empty( $pack['art']['mascot'] ) ) : ?>
									<p class="aceseas-thumbs"><img src="<?php echo esc_url( $pack['art']['mascot'] ); ?>" alt=""></p>
								<?php endif; ?>
								<input type="hidden" class="aceseas-mascot-id" name="<?php echo esc_attr( $name ); ?>[mascot]" value="<?php echo esc_attr( (string) $pack['mascot'] ); ?>">
								<span class="aceseas-mascot-preview"><?php if ( $img ) : ?><img src="<?php echo esc_url( $img ); ?>" alt=""><?php endif; ?></span>
								<button type="button" class="button aceseas-pick"><?php esc_html_e( 'Choose my picture', '2ace-seasons' ); ?></button>
								<button type="button" class="button-link aceseas-clear"><?php esc_html_e( 'Remove', '2ace-seasons' ); ?></button>
								<p class="description"><?php esc_html_e( 'Shown in the footer while this occasion is on. For your own picture use a transparent or dark background, about 270 × 400 px.', '2ace-seasons' ); ?></p>
							</div>
						</div>
					</details>
				<?php endforeach; ?>

				<?php submit_button( __( 'Save', '2ace-seasons' ) ); ?>
			</form>
		</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', '2ace-seasons' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aceseas_save' );

		$presets = aceseas_presets();
		$mode    = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'auto';
		$mode    = in_array( $mode, array( 'auto', 'manual', 'off' ), true ) ? $mode : 'auto';
		$manual  = isset( $_POST['manual'] ) ? sanitize_key( wp_unslash( $_POST['manual'] ) ) : '';
		$manual  = isset( $presets[ $manual ] ) ? $manual : '';
		if ( 'manual' === $mode && '' === $manual ) {
			$mode = 'auto';
		}

		$in    = isset( $_POST['packs'] ) && is_array( $_POST['packs'] ) ? wp_unslash( $_POST['packs'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$packs = array();
		foreach ( $presets as $id => $def ) {
			$row  = isset( $in[ $id ] ) && is_array( $in[ $id ] ) ? $in[ $id ] : array();
			$mine = array();

			if ( empty( $row['enabled'] ) ) {
				$mine['enabled'] = 0;
			}
			$text = isset( $row['text'] ) ? sanitize_text_field( $row['text'] ) : '';
			if ( $text !== $def['text'] ) {
				$mine['text'] = $text; // May be empty on purpose: that hides the strip.
			}
			foreach ( array( 'accent', 'accent_dark', 'bar_bg', 'bar_fg', 'coupon', 'scene' ) as $k ) {
				$c = isset( $row[ $k ] ) ? sanitize_hex_color( $row[ $k ] ) : '';
				if ( $c && strtolower( $c ) !== strtolower( $def[ $k ] ) ) {
					$mine[ $k ] = $c;
				}
			}
			$effect = isset( $row['effect'] ) ? sanitize_key( $row['effect'] ) : $def['effect'];
			if ( in_array( $effect, array( 'none', 'snow', 'confetti', 'leaves', 'hearts' ), true ) && $effect !== $def['effect'] ) {
				$mine['effect'] = $effect;
			}
			$cd = empty( $row['countdown'] ) ? 0 : 1;
			if ( $cd !== (int) $def['countdown'] ) {
				$mine['countdown'] = $cd;
			}
			$link = isset( $row['link'] ) ? esc_url_raw( $row['link'] ) : '';
			if ( $link ) {
				$mine['link'] = $link;
			}
			$mascot = isset( $row['mascot'] ) ? absint( $row['mascot'] ) : 0;
			if ( $mascot && wp_attachment_is_image( $mascot ) ) {
				$mine['mascot'] = $mascot;
			}
			$mascot_mode = isset( $row['mascot_mode'] ) ? sanitize_key( $row['mascot_mode'] ) : 'preset';
			if ( 'custom' === $mascot_mode && empty( $mine['mascot'] ) ) {
				$mascot_mode = 'preset'; // Nothing chosen yet.
			}
			if ( in_array( $mascot_mode, array( 'default', 'custom' ), true ) ) {
				$mine['mascot_mode'] = $mascot_mode;
			}
			$has_decor = ! empty( aceseas_art_for( $id )['decor'] );
			if ( $has_decor && empty( $row['decor_on'] ) ) {
				$mine['decor_on'] = 0;
			}
			foreach ( array( 'custom_start', 'custom_end' ) as $k ) {
				$d = isset( $row[ $k ] ) ? sanitize_text_field( $row[ $k ] ) : '';
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
					$mine[ $k ] = $d;
				}
			}
			if ( empty( $mine['custom_start'] ) || empty( $mine['custom_end'] ) || $mine['custom_start'] > $mine['custom_end'] ) {
				unset( $mine['custom_start'], $mine['custom_end'] ); // Both dates, in the right order, or neither.
			}
			if ( $mine ) {
				$packs[ $id ] = $mine;
			}
		}

		update_option( 'aceseas_settings', array( 'mode' => $mode, 'manual' => $manual, 'packs' => $packs ), false );
		$act = aceseas_active();
		update_option( 'aceseas_last', $act ? $act['id'] : '', false );
		ACEASEAS_Front::purge_cache();

		wp_safe_redirect( add_query_arg( array( 'page' => 'aceseas', 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
