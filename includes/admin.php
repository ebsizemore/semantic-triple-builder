<?php
/**
 * Settings > Semantic Triple Builder: a setup checklist, the settings form, and today's usage.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_options_page(
			__( 'Semantic Triple Builder', 'semantic-triple-builder' ),
			__( 'Semantic Triple Builder', 'semantic-triple-builder' ),
			'manage_options',
			'semantic-triple-builder',
			'stb_settings_page'
		);
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/semantic-triple-builder.php' ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=semantic-triple-builder' ) ) . '">' . esc_html__( 'Settings', 'semantic-triple-builder' ) . '</a>' );
		return $links;
	}
);

/** Remind admins on the Plugins screen until the tool is ready. */
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id || stb_is_ready() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . wp_kses_post(
			sprintf(
				/* translators: %s: link to the settings page */
				__( 'Semantic Triple Builder needs a little setup before it can run. See the checklist in %s.', 'semantic-triple-builder' ),
				'<a href="' . esc_url( admin_url( 'options-general.php?page=semantic-triple-builder' ) ) . '">' . esc_html__( 'Settings > Semantic Triple Builder', 'semantic-triple-builder' ) . '</a>'
			)
		) . '</p></div>';
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'stb',
			STB_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'stb_sanitize_settings',
				'default'           => array(),
			)
		);
	}
);

function stb_sanitize_settings( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$old = get_option( STB_OPTION, array() );
	$out = array();
	// A blank key field means "keep the saved key"; the checkbox below clears it.
	if ( ! empty( $in['clear_key'] ) ) {
		$out['api_key'] = '';
	} elseif ( isset( $in['api_key'] ) && '' !== trim( $in['api_key'] ) ) {
		$out['api_key'] = sanitize_text_field( $in['api_key'] );
	} else {
		$out['api_key'] = $old['api_key'] ?? '';
	}
	$out['model'] = isset( $in['model'] ) ? sanitize_text_field( $in['model'] ) : '';
	foreach ( array( 'per_visitor_daily', 'daily_runs' ) as $k ) {
		$out[ $k ] = isset( $in[ $k ] ) && '' !== $in[ $k ] ? (string) max( 0, (int) $in[ $k ] ) : '';
	}
	foreach ( array( 'daily_usd', 'price_input_mtok', 'price_output_mtok' ) as $k ) {
		$out[ $k ] = isset( $in[ $k ] ) && '' !== $in[ $k ] ? (string) max( 0, (float) $in[ $k ] ) : '';
	}
	foreach ( array( 'exempt_admins', 'keep_log', 'show_prompt' ) as $k ) {
		$out[ $k ] = empty( $in[ $k ] ) ? '0' : '1';
	}
	$headers          = array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );
	$out['ip_header'] = isset( $in['ip_header'] ) && in_array( $in['ip_header'], $headers, true ) ? $in['ip_header'] : 'REMOTE_ADDR';
	return $out;
}

/** True if any published page or post contains the shortcode. Returns the first one's URL, or ''. */
function stb_shortcode_page() {
	global $wpdb;
	$id = $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE '%[semantic\\_triple\\_builder%' LIMIT 1" ); // phpcs:ignore WordPress.DB
	return $id ? get_permalink( (int) $id ) : '';
}

function stb_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$sdk      = stb_sdk_installed();
	$key_src  = stb_setting_source( 'api_key' );
	$has_key  = '' !== stb_setting( 'api_key' );
	$page_url = stb_shortcode_page();
	$runs     = (int) get_option( 'stb_count_' . gmdate( 'Ymd' ), 0 );
	$spend    = (float) get_option( 'stb_spend_' . gmdate( 'Ymd' ), 0 );
	$key_from = array(
		'constant' => __( 'set in wp-config.php (STB_ANTHROPIC_API_KEY)', 'semantic-triple-builder' ),
		'env'      => __( 'set by the ANTHROPIC_API_KEY environment variable', 'semantic-triple-builder' ),
		'saved'    => __( 'saved on this page', 'semantic-triple-builder' ),
		'default'  => __( 'not set', 'semantic-triple-builder' ),
	);
	$tick = function ( $ok ) {
		return $ok ? '<span style="color:#1a7f37;font-weight:700">&#10003;</span>' : '<span style="color:#b32d2e;font-weight:700">&#10007;</span>';
	};
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Semantic Triple Builder', 'semantic-triple-builder' ); ?></h1>

		<h2><?php esc_html_e( 'Setup checklist', 'semantic-triple-builder' ); ?></h2>
		<table class="widefat striped" style="max-width:900px">
			<tbody>
				<tr>
					<td style="width:28px"><?php echo $tick( $sdk ); // phpcs:ignore ?></td>
					<td><strong><?php esc_html_e( 'Anthropic PHP SDK installed', 'semantic-triple-builder' ); ?></strong><br>
						<?php
						echo $sdk ? esc_html__( 'Found vendor/autoload.php.', 'semantic-triple-builder' )
							: esc_html__( 'Missing. Run "composer install --no-dev" in the plugin folder, or install a release zip that already includes the vendor folder. See README.md.', 'semantic-triple-builder' );
						?>
					</td>
				</tr>
				<tr>
					<td><?php echo $tick( $has_key ); // phpcs:ignore ?></td>
					<td><strong><?php esc_html_e( 'Anthropic API key', 'semantic-triple-builder' ); ?></strong><br>
						<?php echo esc_html( ucfirst( $key_from[ $key_src ] ) . '.' ); ?>
						<?php if ( ! $has_key ) : ?>
							<?php esc_html_e( 'Create a key at console.anthropic.com (Settings > API keys), then add it to wp-config.php (recommended) or the field below.', 'semantic-triple-builder' ); ?>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td><?php echo $tick( (bool) $page_url ); // phpcs:ignore ?></td>
					<td><strong><?php esc_html_e( 'Shortcode on a published page', 'semantic-triple-builder' ); ?></strong><br>
						<?php if ( $page_url ) : ?>
							<a href="<?php echo esc_url( $page_url ); ?>"><?php echo esc_html( $page_url ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'Add [semantic_triple_builder] to a page (a Shortcode block works) and publish it.', 'semantic-triple-builder' ); ?>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td><?php echo $tick( true ); // phpcs:ignore ?></td>
					<td><strong><?php esc_html_e( 'Spending limits', 'semantic-triple-builder' ); ?></strong><br>
						<?php
						printf(
							/* translators: 1: runs per day, 2: dollars per day, 3: reports per visitor */
							esc_html__( 'Up to %1$d runs and $%2$s a day across the site, %3$s per visitor. Also set a monthly limit in the Anthropic Console (Settings > Limits) as a backstop.', 'semantic-triple-builder' ),
							(int) stb_setting( 'daily_runs' ),
							esc_html( number_format( stb_setting( 'daily_usd' ), 2 ) ),
							0 === stb_setting( 'per_visitor_daily' ) ? esc_html__( 'no limit', 'semantic-triple-builder' ) : (int) stb_setting( 'per_visitor_daily' )
						);
						?>
					</td>
				</tr>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Today', 'semantic-triple-builder' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: 1: runs today, 2: runs allowed, 3: estimated spend, 4: spend cap */
				esc_html__( '%1$d of %2$d runs used. Estimated spend $%3$s of $%4$s. (Days reset at midnight UTC.)', 'semantic-triple-builder' ),
				(int) $runs,
				(int) stb_setting( 'daily_runs' ),
				esc_html( number_format( $spend, 2 ) ),
				esc_html( number_format( stb_setting( 'daily_usd' ), 2 ) )
			);
			?>
		</p>

		<h2><?php esc_html_e( 'Settings', 'semantic-triple-builder' ); ?></h2>
		<p><?php esc_html_e( 'A setting defined as a constant in wp-config.php always wins and is shown here as locked. Leave a field blank to use the default.', 'semantic-triple-builder' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'stb' ); ?>
			<table class="form-table" role="presentation">
				<?php
				stb_field_key( $key_src );
				stb_field_text( 'model', __( 'Claude model', 'semantic-triple-builder' ), __( 'Default claude-sonnet-5-5. If you change it, update the prices below to match.', 'semantic-triple-builder' ) );
				stb_field_text( 'per_visitor_daily', __( 'Reports per visitor per day', 'semantic-triple-builder' ), __( 'Default 1. Use 0 for no per-visitor limit (the daily caps still apply).', 'semantic-triple-builder' ), 'number' );
				stb_field_text( 'daily_runs', __( 'Runs per day, whole site', 'semantic-triple-builder' ), __( 'Default 50. When reached, the tool tells visitors to come back tomorrow.', 'semantic-triple-builder' ), 'number' );
				stb_field_text( 'daily_usd', __( 'Spend cap per day, US dollars', 'semantic-triple-builder' ), __( 'Default 5. Estimated from the tokens each run uses. A run usually costs 5 to 15 cents with the default model, depending on the size of the pages read.', 'semantic-triple-builder' ), 'number', '0.01' );
				stb_field_text( 'price_input_mtok', __( 'Input price per million tokens', 'semantic-triple-builder' ), __( 'Default 2 (Claude Sonnet 5.5). Used only to estimate spend. Check anthropic.com/pricing for your model.', 'semantic-triple-builder' ), 'number', '0.01' );
				stb_field_text( 'price_output_mtok', __( 'Output price per million tokens', 'semantic-triple-builder' ), __( 'Default 10 (Claude Sonnet 5.5).', 'semantic-triple-builder' ), 'number', '0.01' );
				stb_field_select(
					'ip_header',
					__( 'Visitor IP comes from', 'semantic-triple-builder' ),
					array(
						'REMOTE_ADDR'           => __( 'REMOTE_ADDR (default: no proxy or CDN)', 'semantic-triple-builder' ),
						'HTTP_CF_CONNECTING_IP' => __( 'CF-Connecting-IP (site behind Cloudflare)', 'semantic-triple-builder' ),
						'HTTP_X_FORWARDED_FOR'  => __( 'X-Forwarded-For (site behind another proxy or managed host)', 'semantic-triple-builder' ),
						'HTTP_X_REAL_IP'        => __( 'X-Real-IP', 'semantic-triple-builder' ),
					),
					__( 'Used for the per-visitor limit. Behind a proxy or CDN every visitor can look like the same IP, so pick the header your host sets. Ask your host if unsure.', 'semantic-triple-builder' )
				);
				stb_field_check( 'exempt_admins', __( 'Admins skip the per-visitor limit', 'semantic-triple-builder' ), __( 'Handy for testing. Admin runs still count toward the daily caps.', 'semantic-triple-builder' ) );
				stb_field_check( 'keep_log', __( 'Keep a log of the last 300 runs', 'semantic-triple-builder' ), __( 'Brand name, domain, tokens, cost and outcome, stored in the stb_log option. The privacy note under the form changes to match.', 'semantic-triple-builder' ) );
				stb_field_check( 'show_prompt', __( 'Show the "use your own AI assistant" prompt', 'semantic-triple-builder' ), __( 'Step 3 of the tool.', 'semantic-triple-builder' ) );
				?>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/** Shared bits for a settings row. */
function stb_field_meta( $name ) {
	$locked = 'constant' === stb_setting_source( $name );
	$saved  = get_option( STB_OPTION, array() );
	return array( $locked, is_array( $saved ) && isset( $saved[ $name ] ) ? $saved[ $name ] : '' );
}

function stb_locked_note( $name ) {
	/* translators: %s: constant name */
	echo '<p class="description"><strong>' . esc_html( sprintf( __( 'Locked: set by %s in wp-config.php.', 'semantic-triple-builder' ), stb_setting_defs()[ $name ][0] ) ) . '</strong></p>';
}

function stb_field_key( $src ) {
	echo '<tr><th scope="row"><label for="stb-api-key">' . esc_html__( 'Anthropic API key', 'semantic-triple-builder' ) . '</label></th><td>';
	if ( in_array( $src, array( 'constant', 'env' ), true ) ) {
		echo '<p>' . esc_html__( 'Set in wp-config.php or the server environment, so it isn\'t shown or editable here.', 'semantic-triple-builder' ) . '</p>';
	} else {
		$placeholder = 'saved' === $src ? __( 'A key is saved. Leave blank to keep it.', 'semantic-triple-builder' ) : 'sk-ant-...';
		echo '<input type="password" id="stb-api-key" name="' . esc_attr( STB_OPTION ) . '[api_key]" value="" class="regular-text" autocomplete="off" placeholder="' . esc_attr( $placeholder ) . '">';
		if ( 'saved' === $src ) {
			echo ' <label><input type="checkbox" name="' . esc_attr( STB_OPTION ) . '[clear_key]" value="1"> ' . esc_html__( 'Remove the saved key', 'semantic-triple-builder' ) . '</label>';
		}
		echo '<p class="description">' . esc_html__( 'Recommended instead: add define( \'STB_ANTHROPIC_API_KEY\', \'your key\' ); to wp-config.php, so the key isn\'t stored in the database. Never put the key in the plugin\'s files or in Git.', 'semantic-triple-builder' ) . '</p>';
	}
	echo '</td></tr>';
}

function stb_field_text( $name, $label, $help, $type = 'text', $step = '1' ) {
	list( $locked, $value ) = stb_field_meta( $name );
	$id = 'stb-' . $name;
	echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
	if ( $locked ) {
		echo '<code>' . esc_html( (string) stb_setting( $name ) ) . '</code>';
		stb_locked_note( $name );
	} else {
		$default = stb_setting_defs()[ $name ][1];
		echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( STB_OPTION . '[' . $name . ']' ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( (string) $default ) . '" class="' . ( 'number' === $type ? 'small-text' : 'regular-text' ) . '"' . ( 'number' === $type ? ' min="0" step="' . esc_attr( $step ) . '"' : '' ) . '>';
	}
	echo '<p class="description">' . esc_html( $help ) . '</p></td></tr>';
}

function stb_field_select( $name, $label, $choices, $help ) {
	list( $locked ) = stb_field_meta( $name );
	$current        = stb_setting( $name );
	echo '<tr><th scope="row"><label for="stb-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
	if ( $locked ) {
		echo '<code>' . esc_html( $current ) . '</code>';
		stb_locked_note( $name );
	} else {
		echo '<select id="stb-' . esc_attr( $name ) . '" name="' . esc_attr( STB_OPTION . '[' . $name . ']' ) . '">';
		foreach ( $choices as $v => $text ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $current, $v, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
	}
	echo '<p class="description">' . esc_html( $help ) . '</p></td></tr>';
}

function stb_field_check( $name, $label, $help ) {
	list( $locked ) = stb_field_meta( $name );
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
	if ( $locked ) {
		echo '<code>' . ( stb_setting( $name ) ? 'true' : 'false' ) . '</code>';
		stb_locked_note( $name );
	} else {
		echo '<label><input type="hidden" name="' . esc_attr( STB_OPTION . '[' . $name . ']' ) . '" value="0"><input type="checkbox" name="' . esc_attr( STB_OPTION . '[' . $name . ']' ) . '" value="1"' . checked( stb_setting( $name ), true, false ) . '> ' . esc_html__( 'Yes', 'semantic-triple-builder' ) . '</label>';
	}
	echo '<p class="description">' . esc_html( $help ) . '</p></td></tr>';
}
