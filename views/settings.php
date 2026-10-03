<?php
/**
 * Settings → Formcrier.
 *
 * @package Formcrier
 *
 * @var bool                                                          $formcrier_has_key
 * @var array<string, mixed>|null                                     $formcrier_connection
 * @var array<string, mixed>|null                                     $formcrier_site
 * @var array<string, array{id: string, name: string, enabled: bool}> $formcrier_known
 * @var list<array{label: string, forms: list<array{ref: string, name: string, fields: array<mixed>}>}> $formcrier_groups
 * @var array{type: string, message: string}|null                     $formcrier_notice
 * @var list<array{form: string, status: string, detail: string, at: int}> $formcrier_log
 * @var int                                                           $formcrier_waiting
 */

use Formcrier\WP\Connection;
use Formcrier\WP\Settings;

defined( 'ABSPATH' ) || exit;

$formcrier_blocked   = Connection::blocked();
$formcrier_connected = $formcrier_has_key && ! empty( $formcrier_connection['ok'] );
$formcrier_sites     = $formcrier_connected ? (array) ( $formcrier_connection['sites'] ?? array() ) : array();
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Formcrier', 'formcrier' ); ?></h1>
	<p><?php esc_html_e( 'Sends your form submissions to WhatsApp, SMS, Telegram, Slack, Teams or email within seconds.', 'formcrier' ); ?></p>

	<?php if ( $formcrier_notice ) : ?>
		<div class="notice notice-<?php echo esc_attr( 'error' === $formcrier_notice['type'] ? 'error' : 'success' ); ?> is-dismissible"><p><?php echo esc_html( $formcrier_notice['message'] ); ?></p></div>
	<?php endif; ?>

	<?php if ( $formcrier_blocked ) : ?>
		<div class="notice notice-error"><p><strong><?php esc_html_e( 'Submissions aren\'t being sent.', 'formcrier' ); ?></strong> <?php echo esc_html( $formcrier_blocked['message'] ); ?></p></div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Connection', 'formcrier' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="formcrier_save">
		<?php wp_nonce_field( 'formcrier_save' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="formcrier-key"><?php esc_html_e( 'Secret key', 'formcrier' ); ?></label></th>
				<td>
					<?php if ( Settings::key_from_constant() ) : ?>
						<input type="text" id="formcrier-key" class="regular-text code" value="<?php echo esc_attr( substr( Settings::api_key(), 0, 12 ) . '…' ); ?>" disabled>
						<p class="description"><?php esc_html_e( 'Set by FORMCRIER_API_KEY in wp-config.php.', 'formcrier' ); ?></p>
					<?php else : ?>
						<input type="password" id="formcrier-key" name="api_key" class="regular-text code" autocomplete="off" spellcheck="false"
							placeholder="<?php echo esc_attr( $formcrier_has_key ? substr( Settings::api_key(), 0, 12 ) . '… ' . __( '(saved)', 'formcrier' ) : 'sk_live_…' ); ?>">
						<p class="description">
							<?php
							printf(
								/* translators: 1: link to API keys, 2: link to sign up */
								esc_html__( 'Make a secret key in Formcrier under %1$s, and paste it here. The plugin works on every plan, including Free. No account yet? %2$s.', 'formcrier' ),
								'<a href="https://formcrier.com/app/developers" target="_blank" rel="noopener">' . esc_html__( 'Integrations & API keys', 'formcrier' ) . '</a>',
								'<a href="https://formcrier.com/register?utm_source=wordpress-plugin&amp;utm_medium=plugin&amp;utm_campaign=settings" target="_blank" rel="noopener">' . esc_html__( 'Create one free', 'formcrier' ) . '</a>'
							);
							?>
						</p>
						<?php if ( $formcrier_has_key ) : ?>
							<label><input type="checkbox" name="remove_key" value="1"> <?php esc_html_e( 'Remove the saved key', 'formcrier' ); ?></label>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>

			<?php if ( $formcrier_has_key ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'formcrier' ); ?></th>
					<td>
						<?php if ( $formcrier_connected ) : ?>
							<p>
								<span class="dashicons dashicons-yes-alt formcrier-ok" aria-hidden="true"></span>
								<?php
								printf(
									/* translators: 1: workspace name, 2: plan */
									esc_html__( 'Connected to %1$s (%2$s plan).', 'formcrier' ),
									'<strong>' . esc_html( (string) ( $formcrier_connection['workspace']['name'] ?? '' ) ) . '</strong>',
									esc_html( ucfirst( (string) ( $formcrier_connection['workspace']['plan'] ?? '' ) ) )
								);
								?>
							</p>
						<?php else : ?>
							<p><span class="dashicons dashicons-warning formcrier-warning" aria-hidden="true"></span> <?php echo esc_html( (string) ( $formcrier_connection['message'] ?? '' ) ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endif; ?>

			<?php if ( count( $formcrier_sites ) > 1 ) : ?>
				<tr>
					<th scope="row"><label for="formcrier-site"><?php esc_html_e( 'Formcrier site', 'formcrier' ); ?></label></th>
					<td>
						<select id="formcrier-site" name="site_id">
							<?php foreach ( $formcrier_sites as $formcrier_option ) : ?>
								<option value="<?php echo esc_attr( (string) $formcrier_option['id'] ); ?>" <?php selected( $formcrier_site && $formcrier_site['id'] === $formcrier_option['id'] ); ?>><?php echo esc_html( (string) $formcrier_option['domain'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Which of your Formcrier sites this WordPress site is.', 'formcrier' ); ?></p>
					</td>
				</tr>
			<?php elseif ( $formcrier_site ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Formcrier site', 'formcrier' ); ?></th>
					<td><code><?php echo esc_html( (string) $formcrier_site['domain'] ); ?></code><input type="hidden" name="site_id" value="<?php echo esc_attr( (string) $formcrier_site['id'] ); ?>"></td>
				</tr>
			<?php endif; ?>

			<tr>
				<th scope="row"><?php esc_html_e( 'Formcrier script', 'formcrier' ); ?></th>
				<td>
					<label><input type="checkbox" name="script_also" value="1" <?php checked( Settings::script_also_installed() ); ?>> <?php esc_html_e( 'The Formcrier script is also on this site', 'formcrier' ); ?></label>
					<p class="description"><?php esc_html_e( 'Tells the script to leave these forms to the plugin, so you don\'t get two alerts. Better still, remove the script tag.', 'formcrier' ); ?></p>
					<?php if ( $formcrier_site && ! empty( $formcrier_site['script_seen_recently'] ) && ! Settings::script_also_installed() ) : ?>
						<p class="notice notice-warning inline formcrier-inline-notice"><?php esc_html_e( 'The Formcrier script was seen on this site in the last day. Tick this, or remove the script, to avoid double alerts.', 'formcrier' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save and check', 'formcrier' ) ); ?>
	</form>

	<?php if ( $formcrier_connected ) : ?>
		<hr>
		<h2><?php esc_html_e( 'Forms', 'formcrier' ); ?></h2>
		<p><?php esc_html_e( 'Switch on the forms you want alerts for. New forms start switched off, unless the site listens to all forms in Formcrier.', 'formcrier' ); ?></p>

		<?php if ( array() === $formcrier_groups ) : ?>
			<p><em><?php esc_html_e( 'No supported form plugin is active. Formcrier works with Contact Form 7, Gravity Forms, Ninja Forms, WPForms, Fluent Forms, Elementor Pro forms and Formidable Forms.', 'formcrier' ); ?></em></p>
		<?php endif; ?>

		<?php foreach ( $formcrier_groups as $formcrier_group ) : ?>
			<h3><?php echo esc_html( $formcrier_group['label'] ); ?></h3>
			<table class="widefat striped formcrier-table">
				<thead><tr><th><?php esc_html_e( 'Form', 'formcrier' ); ?></th><th class="formcrier-switch-column"><?php esc_html_e( 'Alerts', 'formcrier' ); ?></th></tr></thead>
				<tbody>
				<?php if ( array() === $formcrier_group['forms'] ) : ?>
					<tr><td colspan="2"><em><?php esc_html_e( 'No forms yet.', 'formcrier' ); ?></em></td></tr>
				<?php endif; ?>
				<?php foreach ( $formcrier_group['forms'] as $formcrier_form ) : ?>
					<?php $formcrier_on = isset( $formcrier_known[ $formcrier_form['ref'] ] ) && $formcrier_known[ $formcrier_form['ref'] ]['enabled']; ?>
					<tr>
						<td><?php echo esc_html( '' !== $formcrier_form['name'] ? $formcrier_form['name'] : $formcrier_form['ref'] ); ?> <code class="formcrier-ref"><?php echo esc_html( $formcrier_form['ref'] ); ?></code></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="formcrier_toggle">
								<input type="hidden" name="ref" value="<?php echo esc_attr( $formcrier_form['ref'] ); ?>">
								<input type="hidden" name="enabled" value="<?php echo $formcrier_on ? '' : '1'; ?>">
								<?php wp_nonce_field( 'formcrier_toggle' ); ?>
								<button type="submit" class="button <?php echo $formcrier_on ? 'button-primary' : ''; ?>" aria-pressed="<?php echo $formcrier_on ? 'true' : 'false'; ?>">
									<?php echo $formcrier_on ? esc_html__( 'On', 'formcrier' ) : esc_html__( 'Off', 'formcrier' ); ?>
								</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>

		<div class="formcrier-actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="formcrier_sync">
				<?php wp_nonce_field( 'formcrier_sync' ); ?>
				<?php submit_button( __( 'Sync forms', 'formcrier' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="formcrier_test">
				<?php wp_nonce_field( 'formcrier_test' ); ?>
				<?php submit_button( __( 'Send test alert', 'formcrier' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>

		<hr>
		<h2><?php esc_html_e( 'Recent sends', 'formcrier' ); ?></h2>
		<?php if ( $formcrier_waiting > 0 ) : ?>
			<p>
				<?php
				/* translators: %d: number of submissions */
				echo esc_html( sprintf( _n( '%d submission is waiting to be sent again.', '%d submissions are waiting to be sent again.', $formcrier_waiting, 'formcrier' ), $formcrier_waiting ) );
				?>
			</p>
		<?php endif; ?>
		<?php if ( array() === $formcrier_log ) : ?>
			<p><em><?php esc_html_e( 'Nothing sent yet.', 'formcrier' ); ?></em></p>
		<?php else : ?>
			<table class="widefat striped formcrier-table">
				<thead><tr><th><?php esc_html_e( 'Form', 'formcrier' ); ?></th><th><?php esc_html_e( 'Result', 'formcrier' ); ?></th><th><?php esc_html_e( 'When', 'formcrier' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $formcrier_log as $formcrier_entry ) : ?>
					<tr>
						<td><?php echo esc_html( $formcrier_entry['form'] ); ?></td>
						<td><?php echo 'sent' === $formcrier_entry['status'] ? esc_html__( 'Sent', 'formcrier' ) : esc_html__( 'Not sent', 'formcrier' ) . ': ' . esc_html( $formcrier_entry['detail'] ); ?></td>
						<td>
							<?php
							/* translators: %s: time ago */
							echo esc_html( sprintf( __( '%s ago', 'formcrier' ), human_time_diff( $formcrier_entry['at'] ) ) );
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	<?php endif; ?>
</div>
