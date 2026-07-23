<?php
/**
 * Tabbed settings page: renders + saves from the SettingsFields schema.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Generic tabbed settings UI driven by the field schema.
 */
class SettingsPage {

	/**
	 * Render (and handle save).
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'cart-rescue' ) );
		}

		$schema = SettingsFields::schema();
		$tabs   = array_keys( $schema );
		$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $tabs[0]; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $schema[ $active ] ) ) {
			$active = $tabs[0];
		}

		if ( isset( $_POST['cr_save_settings'] ) ) {
			check_admin_referer( 'cr_save_settings' );
			$this->save( $schema[ $active ]['fields'] );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'cart-rescue' ) . '</p></div>';
		}

		$values = Settings::all();
		?>
		<div class="wrap cr-settings">
			<h1><?php esc_html_e( 'Cart Rescue Settings', 'cart-rescue' ); ?></h1>

			<h2 class="nav-tab-wrapper">
				<?php foreach ( $schema as $key => $tab ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'cart-rescue-settings', 'tab' => $key ), admin_url( 'admin.php' ) ) ); ?>" class="nav-tab <?php echo $active === $key ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $tab['label'] ); ?></a>
				<?php endforeach; ?>
			</h2>

			<form method="post">
				<?php wp_nonce_field( 'cr_save_settings' ); ?>
				<input type="hidden" name="cr_save_settings" value="1" />
				<input type="hidden" name="tab" value="<?php echo esc_attr( $active ); ?>" />
				<table class="form-table">
					<?php foreach ( $schema[ $active ]['fields'] as $key => $field ) : ?>
						<tr>
							<th scope="row"><label for="cr-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
							<td><?php $this->render_field( $key, $field, $values[ $key ] ?? '' ); ?>
								<?php if ( ! empty( $field['desc'] ) ) : ?><p class="description"><?php echo esc_html( $field['desc'] ); ?></p><?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>

				<?php if ( 'webhooks' === $active ) : ?>
					<p class="description">
						<?php esc_html_e( 'Signing secret:', 'cart-rescue' ); ?>
						<code><?php echo esc_html( get_option( 'cr_webhook_secret', '' ) ); ?></code>
						&mdash; <?php esc_html_e( 'sent as the X-CR-Signature: sha256=HMAC(body) header.', 'cart-rescue' ); ?>
					</p>
				<?php endif; ?>

				<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'cart-rescue' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Render a single field control.
	 *
	 * @param string $key   Setting key.
	 * @param array  $field Field def.
	 * @param mixed  $value Current value.
	 * @return void
	 */
	private function render_field( $key, $field, $value ) {
		$id   = 'cr-' . $key;
		$name = 'cr_settings[' . $key . ']';

		switch ( $field['type'] ) {
			case 'checkbox':
				printf(
					'<label><input type="checkbox" id="%s" name="%s" value="yes" %s /> %s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( 'yes', $value, false ),
					esc_html__( 'Enable', 'cart-rescue' )
				);
				break;
			case 'textarea':
				printf( '<textarea id="%s" name="%s" rows="6" class="large-text code">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
				break;
			case 'number':
				printf(
					'<input type="number" id="%s" name="%s" value="%s" %s %s %s class="regular-text" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value ),
					isset( $field['min'] ) ? 'min="' . esc_attr( $field['min'] ) . '"' : '',
					isset( $field['max'] ) ? 'max="' . esc_attr( $field['max'] ) . '"' : '',
					isset( $field['step'] ) ? 'step="' . esc_attr( $field['step'] ) . '"' : ''
				);
				break;
			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( $field['options'] as $ov => $ol ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $ov ), selected( $ov, $value, false ), esc_html( $ol ) );
				}
				echo '</select>';
				break;
			case 'roles':
				$roles    = wp_roles()->get_names();
				$selected = (array) $value;
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '[]" multiple size="5" class="regular-text">';
				foreach ( $roles as $rk => $rl ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $rk ), in_array( $rk, $selected, true ) ? 'selected' : '', esc_html( $rl ) );
				}
				echo '</select>';
				break;
			case 'color':
				printf( '<input type="text" id="%s" name="%s" value="%s" class="cr-color-field" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
				break;
			case 'media':
				printf( '<input type="text" id="%s" name="%s" value="%s" class="regular-text cr-media-field" /> <button type="button" class="button cr-media-btn">%s</button>', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), esc_html__( 'Choose', 'cart-rescue' ) );
				break;
			case 'text':
			default:
				printf( '<input type="text" id="%s" name="%s" value="%s" class="regular-text" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
		}
	}

	/**
	 * Save the fields belonging to one tab.
	 *
	 * @param array $fields Field defs.
	 * @return void
	 */
	private function save( $fields ) {
		$posted = isset( $_POST['cr_settings'] ) ? wp_unslash( $_POST['cr_settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$out    = array();

		foreach ( $fields as $key => $field ) {
			switch ( $field['type'] ) {
				case 'checkbox':
					$out[ $key ] = ( isset( $posted[ $key ] ) && 'yes' === $posted[ $key ] ) ? 'yes' : 'no';
					break;
				case 'number':
					$val = isset( $posted[ $key ] ) ? (float) $posted[ $key ] : 0;
					if ( isset( $field['min'] ) ) {
						$val = max( (float) $field['min'], $val );
					}
					if ( isset( $field['max'] ) ) {
						$val = min( (float) $field['max'], $val );
					}
					$out[ $key ] = $val;
					break;
				case 'textarea':
					$out[ $key ] = isset( $posted[ $key ] ) ? sanitize_textarea_field( $posted[ $key ] ) : '';
					break;
				case 'select':
					$val         = isset( $posted[ $key ] ) ? sanitize_key( $posted[ $key ] ) : '';
					$out[ $key ] = isset( $field['options'][ $val ] ) ? $val : array_key_first( $field['options'] );
					break;
				case 'roles':
					$out[ $key ] = isset( $posted[ $key ] ) ? array_map( 'sanitize_key', (array) $posted[ $key ] ) : array();
					break;
				case 'color':
					$out[ $key ] = isset( $posted[ $key ] ) ? sanitize_hex_color( $posted[ $key ] ) : '';
					break;
				case 'media':
					$out[ $key ] = isset( $posted[ $key ] ) ? esc_url_raw( $posted[ $key ] ) : '';
					break;
				case 'text':
				default:
					$out[ $key ] = isset( $posted[ $key ] ) ? sanitize_text_field( $posted[ $key ] ) : '';
			}
		}

		Settings::update( $out );
	}
}
