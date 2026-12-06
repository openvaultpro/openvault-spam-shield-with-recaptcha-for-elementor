<?php
/**
 * Plugin Name: OpenVault Spam Shield with reCAPTCHA for Elementor Forms
 * Description: Google reCAPTCHA (v2 checkbox / v2 invisible / v3) protection for Elementor v4 (atomic) forms. Server-side verification via the elementor_pro/atomic_forms/spam_check filter.
 * Version:     1.4.3
 * Author:      OpenVault
 * Author URI:  https://openvault.pro
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: openvault-spam-shield-with-recaptcha-for-elementor
 * Requires Plugins: elementor
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class OV_Recaptcha_E4 {

	const OPTION     = 'ov_recaptcha_e4';
	const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';
	const VERSION    = '1.4.3';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'action_links' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'settings_script' ) );
		add_filter( 'elementor_pro/atomic_forms/spam_check', array( $this, 'spam_check' ), 10, 4 );
	}

	public function get_options() {
		$defaults = array(
			'version'      => 'v3',
			'site_key'     => '',
			'secret_key'   => '',
			'v3_threshold' => 0.5,
			'v3_action'    => 'elementor_form',
			'theme'        => 'light',
			'size'         => 'normal',
		);
		return wp_parse_args( (array) get_option( self::OPTION, array() ), $defaults );
	}

	private function is_configured() {
		$o = $this->get_options();
		return ! empty( $o['site_key'] ) && ! empty( $o['secret_key'] );
	}

	/* -------------------------------------------------- Frontend */

	public function enqueue_frontend() {
		if ( is_admin() || ! $this->is_configured() ) {
			return;
		}
		// Do not load inside the Elementor editor/preview.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check that skips the Elementor preview; nothing is processed.
		if ( isset( $_GET['elementor-preview'] ) || ( function_exists( 'elementor_pro_load_elementor' ) && false ) ) {
			return;
		}

		$o = $this->get_options();

		// Explicit rendering for every version, v3 included: it is the only mode
		// that honours the badge position. Auto-render (?render=<sitekey>) ignores
		// all presentation params and pins the badge to Google's default corner.
		$api = 'https://www.google.com/recaptcha/api.js?render=explicit&onload=ovRecaptchaE4Onload';

		// Only frontend.js is enqueued. api.js is requested by it, on demand, the first time
		// somebody focuses or touches a form.
		//
		// Google's api.js is 343 KB and executing it costs hundreds of milliseconds of main
		// thread. Enqueuing it here charged that to every page load for the sake of a form that
		// is usually far below the fold, and it was the single largest contributor to Total
		// Blocking Time on drmegreli.com — 1,297ms of it on the contact page alone. The
		// protection is unchanged: the token is still required server-side, and getToken() waits
		// for the load if a submit somehow gets there first.
		wp_enqueue_script( 'ov-recaptcha-e4', plugins_url( 'assets/frontend.js', __FILE__ ), array(), self::VERSION, true );
		wp_localize_script( 'ov-recaptcha-e4', 'OVRecaptchaE4', array(
			'version' => $o['version'],
			'siteKey' => $o['site_key'],
			'action'  => $o['v3_action'],
			'theme'   => $o['theme'],
			'size'    => $o['size'],
			'notice'  => 'v2_checkbox' === $o['version'] ? '' : $this->notice_html(),
			'apiUrl'  => $api,
		) );

		// With an invisible captcha Google lets the badge be hidden only if its notice is shown
		// next to the form. Hence :has(): on a page without that notice the badge stays. And
		// visibility, never display:none, which breaks v3.
		wp_register_style( 'ov-recaptcha-e4', false, array(), self::VERSION );
		wp_enqueue_style( 'ov-recaptcha-e4' );
		wp_add_inline_style(
			'ov-recaptcha-e4',
			'body:has(.ov-recaptcha-e4-notice) .grecaptcha-badge{visibility:hidden!important}'
			. '.ov-recaptcha-e4-notice{flex-basis:100%;width:100%;margin:8px 0 0;font-size:var(--openvault-recaptcha-notice-size,11px);line-height:1.4;opacity:var(--openvault-recaptcha-notice-opacity,.75);color:var(--openvault-recaptcha-notice-color,inherit)}'
			. '.ov-recaptcha-e4-notice a{color:inherit;text-decoration:underline}'
		);
	}

	/**
	 * Google's required notice, in the language of the page being rendered.
	 * Filter ov_recaptcha_e4_notice_html to change it, or return '' to print none.
	 */
	private function notice_html() {
		$texts = array(
			'es' => array( 'Este sitio está protegido por reCAPTCHA y se aplican la %1$s y las %2$s de Google.', 'Política de privacidad', 'Condiciones del servicio' ),
			'ca' => array( 'Aquest lloc està protegit per reCAPTCHA i s\'hi apliquen la %1$s i les %2$s de Google.', 'Política de privadesa', 'Condicions del servei' ),
			'en' => array( 'This site is protected by reCAPTCHA and the Google %1$s and %2$s apply.', 'Privacy Policy', 'Terms of Service' ),
			'fr' => array( 'Ce site est protégé par reCAPTCHA ; les %1$s et les %2$s de Google s\'appliquent.', 'Règles de confidentialité', 'Conditions d\'utilisation' ),
			'de' => array( 'Diese Website ist durch reCAPTCHA geschützt; es gelten die %1$s und die %2$s von Google.', 'Datenschutzerklärung', 'Nutzungsbedingungen' ),
			'it' => array( 'Questo sito è protetto da reCAPTCHA e si applicano le %1$s e i %2$s di Google.', 'Norme sulla privacy', 'Termini di servizio' ),
			'pt' => array( 'Este site está protegido por reCAPTCHA e aplicam-se a %1$s e os %2$s da Google.', 'Política de Privacidade', 'Termos de Serviço' ),
		);
		$lang = strtolower( substr( determine_locale(), 0, 2 ) );
		$text = isset( $texts[ $lang ] ) ? $texts[ $lang ] : $texts['en'];
		$hl   = isset( $texts[ $lang ] ) ? $lang : 'en';
		$link = function ( $url, $label ) use ( $hl ) {
			return sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( add_query_arg( 'hl', $hl, $url ) ), esc_html( $label ) );
		};
		$html = sprintf(
			esc_html( $text[0] ),
			$link( 'https://policies.google.com/privacy', $text[1] ),
			$link( 'https://policies.google.com/terms', $text[2] )
		);
		return (string) apply_filters( 'ov_recaptcha_e4_notice_html', $html, $hl );
	}

	/* -------------------------------------------------- Verification */

	/**
	 * Hooked on elementor_pro/atomic_forms/spam_check.
	 * Return TRUE to flag the submission as spam (blocks it).
	 */
	public function spam_check( $is_spam, $form_fields = array(), $widget_settings = array(), $post_id = 0 ) {
		if ( $is_spam ) {
			return $is_spam; // Already flagged elsewhere (e.g. Akismet).
		}
		if ( ! $this->is_configured() ) {
			return $is_spam; // Not set up yet: do not block.
		}

		$o     = $this->get_options();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- runs inside Elementor Pro's form submission, which verifies its own request; the token is checked against the provider below.
		$token = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : '';

		$result = $this->verify( $token, $o );

		// ok => not spam (false); failure => spam (true) => blocked.
		return ! $result['ok'];
	}

	private function verify( $token, $o ) {
		if ( '' === $token ) {
			return array( 'ok' => false, 'reason' => 'missing_token' );
		}

		$resp = wp_remote_post( self::VERIFY_URL, array(
			'timeout' => 15,
			'body'    => array(
				'secret'   => $o['secret_key'],
				'response' => $token,
				'remoteip' => $this->client_ip(),
			),
		) );

		if ( is_wp_error( $resp ) ) {
			return array( 'ok' => false, 'reason' => 'http_error' );
		}

		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( empty( $data['success'] ) ) {
			return array( 'ok' => false, 'reason' => 'verify_failed', 'data' => $data );
		}

		if ( 'v3' === $o['version'] ) {
			$score = isset( $data['score'] ) ? (float) $data['score'] : 0.0;
			if ( $score < (float) $o['v3_threshold'] ) {
				return array( 'ok' => false, 'reason' => 'low_score', 'score' => $score );
			}
			if ( ! empty( $o['v3_action'] ) && ! empty( $data['action'] ) && $data['action'] !== $o['v3_action'] ) {
				return array( 'ok' => false, 'reason' => 'action_mismatch' );
			}
		}

		return array( 'ok' => true );
	}

	private function client_ip() {
		$keys = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' );
		foreach ( $keys as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$ip = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $k ] ) ) )[0];
				$ip = trim( $ip );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}
		return '';
	}

	/* -------------------------------------------------- Admin */

	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=ov-recaptcha-e4' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'openvault-spam-shield-with-recaptcha-for-elementor' ) . '</a>' );
		return $links;
	}

	public function add_settings_page() {
		add_options_page(
			__( 'OpenVault Spam Shield', 'openvault-spam-shield-with-recaptcha-for-elementor' ),
			__( 'Spam Shield', 'openvault-spam-shield-with-recaptcha-for-elementor' ),
			'manage_options',
			'ov-recaptcha-e4',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting( 'ov_recaptcha_e4_group', self::OPTION, array( $this, 'sanitize' ) );
	}

	public function sanitize( $in ) {
		$o   = $this->get_options();
		$out = $o;

		$out['version']    = in_array( ( $in['version'] ?? '' ), array( 'v2_checkbox', 'v2_invisible', 'v3' ), true ) ? $in['version'] : 'v3';
		$out['site_key']   = sanitize_text_field( $in['site_key'] ?? '' );
		$out['secret_key'] = sanitize_text_field( $in['secret_key'] ?? '' );
		$thr               = isset( $in['v3_threshold'] ) ? (float) $in['v3_threshold'] : 0.5;
		$out['v3_threshold'] = max( 0.0, min( 1.0, $thr ) );
		$act               = sanitize_text_field( $in['v3_action'] ?? 'elementor_form' );
		$out['v3_action']  = '' !== $act ? $act : 'elementor_form';
		$out['theme']      = in_array( ( $in['theme'] ?? '' ), array( 'light', 'dark' ), true ) ? $in['theme'] : 'light';
		$out['size']       = in_array( ( $in['size'] ?? '' ), array( 'normal', 'compact' ), true ) ? $in['size'] : 'normal';
		unset( $out['badge'] ); // Option removed in 1.4.0: the badge is always hidden.

		return $out;
	}

	/** Shows only the rows of the selected version. */
	public function settings_script( $hook ) {
		if ( 'settings_page_ov-recaptcha-e4' !== $hook ) {
			return;
		}
		wp_register_script( 'ov-recaptcha-e4-admin', false, array(), self::VERSION, true );
		wp_enqueue_script( 'ov-recaptcha-e4-admin' );
		wp_add_inline_script(
			'ov-recaptcha-e4-admin',
			"( function () {
	var version = document.getElementById( 'ov-version' );
	if ( ! version ) { return; }
	function sync() {
		document.querySelectorAll( 'tr[data-ov-for]' ).forEach( function ( row ) {
			row.hidden = row.dataset.ovFor.split( ' ' ).indexOf( version.value ) < 0;
		} );
	}
	version.addEventListener( 'change', sync );
	sync();
} )();"
		);
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$o = $this->get_options();
		$f = self::OPTION;
		?>
		<div class="wrap ov-suite">
			<div class="ov-suite-head"><span class="ov-suite-logo"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#c8ff3e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 2 2 7l10 5 10-5-10-5ZM2 17l10 5 10-5M2 12l10 5 10-5"/></svg></span><div><p class="ov-suite-eyebrow">OpenVault</p><h1><?php esc_html_e( 'OpenVault Spam Shield', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></h1></div></div>
			<hr class="wp-header-end">
			<?php if ( ! $this->is_configured() ) : ?>
				<div class="notice notice-warning"><p><strong><?php esc_html_e( 'Inactive.', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></strong> <?php esc_html_e( 'Enter the Site Key and Secret Key to turn protection on.', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'ov_recaptcha_e4_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ov-version"><?php esc_html_e( 'Version', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></label></th>
						<td>
							<select id="ov-version" name="<?php echo esc_attr( $f ); ?>[version]">
								<option value="v2_checkbox" <?php selected( $o['version'], 'v2_checkbox' ); ?>><?php esc_html_e( 'reCAPTCHA v2 "I\'m not a robot" (checkbox)', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></option>
								<option value="v2_invisible" <?php selected( $o['version'], 'v2_invisible' ); ?>><?php esc_html_e( 'reCAPTCHA v2 Invisible', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></option>
								<option value="v3" <?php selected( $o['version'], 'v3' ); ?>><?php esc_html_e( 'reCAPTCHA v3 (score)', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ov-site"><?php esc_html_e( 'Site Key', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></label></th>
						<td><input id="ov-site" type="text" class="regular-text" name="<?php echo esc_attr( $f ); ?>[site_key]" value="<?php echo esc_attr( $o['site_key'] ); ?>" autocomplete="off" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="ov-secret"><?php esc_html_e( 'Secret Key', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></label></th>
						<td><input id="ov-secret" type="password" class="regular-text" name="<?php echo esc_attr( $f ); ?>[secret_key]" value="<?php echo esc_attr( $o['secret_key'] ); ?>" autocomplete="off" /></td>
					</tr>
					<tr data-ov-for="v3">
						<th scope="row"><label for="ov-threshold"><?php esc_html_e( 'v3: score threshold', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></label></th>
						<td><input id="ov-threshold" type="number" step="0.1" min="0" max="1" name="<?php echo esc_attr( $f ); ?>[v3_threshold]" value="<?php echo esc_attr( $o['v3_threshold'] ); ?>" /> <span class="description"><?php esc_html_e( '0.0 (lenient) to 1.0 (strict). 0.5 recommended.', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></span></td>
					</tr>
					<tr data-ov-for="v3">
						<th scope="row"><label for="ov-v3action"><?php esc_html_e( 'v3: action', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></label></th>
						<td><input id="ov-v3action" type="text" class="regular-text" name="<?php echo esc_attr( $f ); ?>[v3_action]" value="<?php echo esc_attr( $o['v3_action'] ); ?>" /></td>
					</tr>
					<tr data-ov-for="v2_checkbox">
						<th scope="row"><?php esc_html_e( 'v2 checkbox: appearance', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( $f ); ?>[theme]" aria-label="<?php esc_attr_e( 'Theme', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?>">
								<option value="light" <?php selected( $o['theme'], 'light' ); ?>><?php esc_html_e( 'Light', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></option>
								<option value="dark" <?php selected( $o['theme'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></option>
							</select>
							<select name="<?php echo esc_attr( $f ); ?>[size]" aria-label="<?php esc_attr_e( 'Size', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?>">
								<option value="normal" <?php selected( $o['size'], 'normal' ); ?>><?php esc_html_e( 'Normal', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></option>
								<option value="compact" <?php selected( $o['size'], 'compact' ); ?>><?php esc_html_e( 'Compact', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></option>
							</select>
						</td>
					</tr>
					<tr data-ov-for="v3 v2_invisible">
						<th scope="row"><?php esc_html_e( 'Badge and legal notice', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></th>
						<td><span class="description"><?php esc_html_e( 'Automatic: the badge is hidden and Google\'s legal notice appears under each form\'s button, in the page language.', 'openvault-spam-shield-with-recaptcha-for-elementor' ); ?></span></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}

OV_Recaptcha_E4::instance();

// Same header and accents as the rest of the OpenVault suite.
add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'settings_page_ov-recaptcha-e4' === $hook ) {
			wp_enqueue_style( 'openvault-suite', plugins_url( 'assets/ov-suite.css', __FILE__ ), array(), '1.0.0' );
		}
	}
);
