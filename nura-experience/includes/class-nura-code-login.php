<?php
/**
 * NURA Code Login - "Email me a sign-in code" on My Account (1.140.0).
 *
 * Customers can sign in without typing a password: they enter their e-mail,
 * receive a 6-digit code, and type it in. Built to be at least as safe as the
 * password form:
 *
 *  - Same answer for every e-mail. Known and unknown e-mails both go to the
 *    "check your e-mail" screen; only real customer accounts get a code, so the
 *    form cannot be used to find out who has an account.
 *  - Customers only. Administrators, shop managers and anyone who can edit
 *    content never get a code (they sign in with password + authenticator app),
 *    nor do accounts that use the Two Factor plugin.
 *  - Codes are 6 digits, stored only as a hash, expire after 10 minutes and allow
 *    5 tries; after 10 wrong codes in an hour the account's code sign-in pauses
 *    for an hour. A new code can be asked for every 45 seconds.
 *  - The code screen only works in the browser that asked for the code (a random
 *    browser cookie is matched against a hash stored with the code).
 *  - Rate limits: 5 code requests per connection per hour, 3 per e-mail per
 *    15 minutes. The Login Guard IP lockout also blocks code sign-in.
 *  - Bot traps (honeypot + fill time) and a nonce on every form; pages are sent
 *    with no-cache headers.
 *  - A successful code sign-in fires wp_login, so sign-in history, new-device
 *    alerts and cart merging work as with a password. The e-mailed code counts
 *    as the customer's two-step check (it already proves access to the inbox).
 *
 * Off switch: define( 'NURAX_CODE_LOGIN_OFF', true ); in wp-config.php, or
 * add_filter( 'nurax_code_login', '__return_false' );
 *
 * @package NURA_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NURAX_Code_Login {

	const TTL            = 600;  // Code lifetime (seconds).
	const MAX_TRIES      = 5;    // Wrong codes allowed per code.
	const USER_FAIL_MAX  = 10;   // Wrong codes per account per hour before a pause.
	const IP_MAX         = 5;    // Code requests per connection per hour.
	const EMAIL_MAX      = 3;    // Code requests per e-mail per 15 minutes.
	const RESEND_GAP     = 45;   // Seconds between codes.
	const MIN_FILL       = 2;    // Seconds a human needs to fill the form.
	const COOKIE         = 'nura_lc';

	public function __construct() {
		if ( ! self::enabled() ) {
			return;
		}
		add_action( 'woocommerce_login_form_end', array( $this, 'link' ), 15 );
		add_action( 'template_redirect', array( $this, 'route' ), 1 );
	}

	public static function enabled() {
		if ( defined( 'NURAX_CODE_LOGIN_OFF' ) && NURAX_CODE_LOGIN_OFF ) {
			return false;
		}
		return (bool) apply_filters( 'nurax_code_login', true );
	}

	/* ------------------------------------------------------------ helpers */

	private static function account_url() {
		return function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' );
	}

	private static function request_url() {
		return add_query_arg( 'nura_code_login', '1', self::account_url() );
	}

	private static function ip() {
		if ( class_exists( 'NURAX_Login_Guard' ) && method_exists( 'NURAX_Login_Guard', 'ip' ) ) {
			return (string) NURAX_Login_Guard::ip();
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/** True while NURA Login Guard has this connection locked out. */
	private static function ip_locked() {
		return (bool) get_transient( 'nurax_lg_lock_' . md5( self::ip() ) );
	}

	private static function bump( $key, $ttl ) {
		$n = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, $ttl );
		return $n;
	}

	private static function is_post() {
		return 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' );
	}

	private static function mask_email( $e ) {
		$p = explode( '@', (string) $e );
		return 2 === count( $p ) ? mb_substr( $p[0], 0, 2 ) . str_repeat( '*', max( 2, mb_strlen( $p[0] ) - 2 ) ) . '@' . $p[1] : '';
	}

	/** Only plain customer accounts may sign in with an e-mailed code. */
	public static function eligible( $user ) {
		if ( ! $user instanceof WP_User || ! $user->ID ) {
			return false;
		}
		if ( user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_woocommerce' ) || user_can( $user, 'manage_options' ) ) {
			return false;
		}
		if ( class_exists( 'Two_Factor_Core' ) && method_exists( 'Two_Factor_Core', 'is_user_using_two_factor' ) && Two_Factor_Core::is_user_using_two_factor( $user->ID ) ) {
			return false;
		}
		return (bool) apply_filters( 'nurax_code_login_user', true, $user );
	}

	private static function set_cookie( $value, $expires ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	private static function trap_tripped() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- anti-bot fields; the nonce is checked by the caller.
		if ( ! empty( $_POST['nurax_hp'] ) ) {
			return true;
		}
		$ts = isset( $_POST['nurax_ts'] ) ? absint( $_POST['nurax_ts'] ) : 0;
		// phpcs:enable
		return ! $ts || ( time() - $ts ) < self::MIN_FILL;
	}

	/**
	 * Create a code for this e-mail. Always returns a token, so known and unknown
	 * e-mails look the same; only eligible accounts are e-mailed a code.
	 */
	private static function start( $email ) {
		$user = get_user_by( 'email', $email );
		$ok   = $user && self::eligible( $user );
		$code = (string) wp_rand( 100000, 999999 );
		$tok  = wp_generate_password( 32, false, false );
		$bind = wp_generate_password( 32, false, false );
		set_transient(
			'nura_lc_' . $tok,
			array(
				'uid'   => $ok ? (int) $user->ID : 0,
				'h'     => wp_hash_password( $code ),
				'b'     => hash( 'sha256', $bind ),
				'email' => $email,
				'tries' => 0,
				'sent'  => time(),
			),
			self::TTL
		);
		self::set_cookie( $bind, time() + self::TTL );
		if ( $ok ) {
			$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$dev = class_exists( 'NURAX_Account' ) && method_exists( 'NURAX_Account', 'device' ) ? NURAX_Account::device( $ua ) : '';
			wp_mail(
				$user->user_email,
				$code . ' is your NURA sign-in code',
				sprintf(
					"Hi %s,\n\nYour NURA Beauty sign-in code is:\n\n%s\n\nIt expires in 10 minutes and works only in the browser where you asked for it.\nRequested: %s%s\n\nIf you did not ask for this code, you can ignore this e-mail - nobody can sign in without it.\nNURA Beauty will never ask you for this code by phone or WhatsApp.",
					$user->display_name,
					$code,
					date_i18n( 'l j F Y, H:i' ),
					$dev ? ' (' . $dev . ')' : ''
				)
			);
		}
		return $tok;
	}

	/* ------------------------------------------------------- login form link */

	public function link() {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || is_user_logged_in() ) {
			return;
		}
		echo '<p class="na-code-alt"><span>' . esc_html__( 'Forgot your password, or prefer not to type it?', 'nura-experience' ) . '</span> '
			. '<a class="na-btn na-btn--ghost" href="' . esc_url( self::request_url() ) . '">' . esc_html__( 'Email me a sign-in code', 'nura-experience' ) . '</a></p>';
	}

	/* --------------------------------------------------------------- routing */

	public function route() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only; forms carry nonces.
		$want_code = ! empty( $_GET['nura_code'] );
		$want_form = ! empty( $_GET['nura_code_login'] );
		// phpcs:enable
		if ( ! $want_code && ! $want_form ) {
			return;
		}
		if ( is_user_logged_in() ) {
			wp_safe_redirect( self::account_url() );
			exit;
		}
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( $want_code ) {
			$this->code_page();
		} else {
			$this->request_page();
		}
		exit;
	}

	/* ------------------------------------------------- 1. ask for a code */

	private function request_page() {
		$err   = '';
		$email = '';
		if ( self::is_post() && isset( $_POST['nura_lc_nonce'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
			if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nura_lc_nonce'] ) ), 'nura_code_request' ) ) {
				$err = __( 'This page expired. Please try again.', 'nura-experience' );
			} elseif ( self::trap_tripped() ) {
				$err = __( 'Please try again.', 'nura-experience' );
			} elseif ( self::ip_locked() ) {
				$err = __( 'Too many sign-in attempts from this connection. Please wait 30 minutes.', 'nura-experience' );
			} elseif ( ! is_email( $email ) ) {
				$err = __( 'Please enter the e-mail address you use with NURA.', 'nura-experience' );
			} elseif ( self::bump( 'nura_lc_ip_' . md5( self::ip() ), HOUR_IN_SECONDS ) > (int) apply_filters( 'nurax_code_login_ip_max', self::IP_MAX ) ) {
				$err = __( 'Too many codes requested from this connection. Please try again in an hour.', 'nura-experience' );
			} elseif ( self::bump( 'nura_lc_em_' . md5( strtolower( $email ) ), 15 * MINUTE_IN_SECONDS ) > (int) apply_filters( 'nurax_code_login_email_max', self::EMAIL_MAX ) ) {
				$err = __( 'Too many codes requested for this e-mail. Please wait 15 minutes.', 'nura-experience' );
			} else {
				$tok = self::start( strtolower( $email ) );
				wp_safe_redirect( add_query_arg( 'nura_code', $tok, self::account_url() ) );
				exit;
			}
		}
		get_header();
		?>
		<main class="na-verify-wrap"><div class="na-verify">
			<div class="na-verify__ico" aria-hidden="true"></div>
			<h1><?php esc_html_e( 'Sign in with a code', 'nura-experience' ); ?></h1>
			<p><?php esc_html_e( 'Enter the e-mail on your NURA account. We will send you a 6-digit code - no password needed.', 'nura-experience' ); ?></p>
			<?php if ( $err ) : ?><p class="na-err" role="alert"><?php echo esc_html( $err ); ?></p><?php endif; ?>
			<form method="post" class="na-verify__form na-verify__form--email" action="<?php echo esc_url( self::request_url() ); ?>">
				<?php wp_nonce_field( 'nura_code_request', 'nura_lc_nonce' ); ?>
				<p class="nurax-hp" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden"><label><?php esc_html_e( 'Leave this field empty', 'nura-experience' ); ?><input type="text" name="nurax_hp" value="" tabindex="-1" autocomplete="off"></label></p>
				<input type="hidden" name="nurax_ts" value="<?php echo esc_attr( (string) time() ); ?>">
				<input type="email" name="email" value="<?php echo esc_attr( $email ); ?>" autocomplete="email" inputmode="email" maxlength="190" placeholder="<?php esc_attr_e( 'you@example.com', 'nura-experience' ); ?>" required autofocus aria-label="<?php esc_attr_e( 'E-mail address', 'nura-experience' ); ?>">
				<button type="submit" class="na-btn"><?php esc_html_e( 'Send my code', 'nura-experience' ); ?></button>
			</form>
			<p><a href="<?php echo esc_url( self::account_url() ); ?>"><?php esc_html_e( 'Sign in with my password instead', 'nura-experience' ); ?></a></p>
			<p class="na-muted"><?php esc_html_e( 'NURA will never ask you for this code by phone or WhatsApp.', 'nura-experience' ); ?></p>
		</div></main>
		<?php
		get_footer();
	}

	/* ---------------------------------------------- 2. type in the code */

	private function code_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$tok  = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['nura_code'] ) );
		$key  = 'nura_lc_' . $tok;
		$data = $tok ? get_transient( $key ) : false;
		$bind = isset( $_COOKIE[ self::COOKIE ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$err  = '';
		$info = '';

		if ( ! is_array( $data ) || '' === $bind || ! hash_equals( (string) $data['b'], hash( 'sha256', $bind ) ) ) {
			$data = null;
			$err  = __( 'This code has expired or was asked for in another browser. Please ask for a new code.', 'nura-experience' );
		} elseif ( self::is_post() && isset( $_POST['nura_lc_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nura_lc_nonce'] ) ), 'nura_lc_' . $tok ) ) {
			$uid = (int) $data['uid'];
			if ( ! empty( $_POST['resend'] ) ) {
				if ( time() - (int) $data['sent'] < self::RESEND_GAP ) {
					$err = __( 'Please wait a moment before asking for a new code.', 'nura-experience' );
				} elseif ( self::bump( 'nura_lc_em_' . md5( (string) $data['email'] ), 15 * MINUTE_IN_SECONDS ) > (int) apply_filters( 'nurax_code_login_email_max', self::EMAIL_MAX ) ) {
					$err = __( 'Too many codes requested for this e-mail. Please wait 15 minutes.', 'nura-experience' );
				} else {
					delete_transient( $key );
					$tok = self::start( (string) $data['email'] );
					wp_safe_redirect( add_query_arg( array( 'nura_code' => $tok, 'sent' => 1 ), self::account_url() ) );
					exit;
				}
			} elseif ( self::ip_locked() ) {
				$err = __( 'Too many sign-in attempts from this connection. Please wait 30 minutes.', 'nura-experience' );
			} else {
				$code      = isset( $_POST['code'] ) ? preg_replace( '/\D/', '', (string) wp_unslash( $_POST['code'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$remember  = ! empty( $_POST['remember'] );
				$fail_key  = 'nura_lc_uf_' . $uid;
				$paused    = $uid && (int) get_transient( $fail_key ) >= (int) apply_filters( 'nurax_code_login_user_fail_max', self::USER_FAIL_MAX );
				$data['tries']++;

				if ( $paused ) {
					delete_transient( $key );
					$data = null;
					$err  = __( 'Too many wrong codes for this account. Please wait an hour or sign in with your password.', 'nura-experience' );
				} elseif ( $uid && 6 === strlen( $code ) && wp_check_password( $code, (string) $data['h'] ) ) {
					$user = get_userdata( $uid );
					if ( $user && self::eligible( $user ) ) {
						delete_transient( $key );
						delete_transient( $fail_key );
						self::set_cookie( '', time() - HOUR_IN_SECONDS );
						$GLOBALS['nura_2fa_passed'] = true; // The e-mailed code is the two-step check.
						wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
						wp_set_current_user( $user->ID );
						do_action( 'wp_login', $user->user_login, $user ); // History, new-device alert, cart merge.
						wp_safe_redirect( self::account_url() );
						exit;
					}
				}

				if ( $data ) {
					if ( $uid ) {
						self::bump( $fail_key, HOUR_IN_SECONDS );
					}
					if ( $data['tries'] >= self::MAX_TRIES ) {
						delete_transient( $key );
						$data = null;
						$err  = __( 'Too many wrong codes. Please ask for a new code.', 'nura-experience' );
					} else {
						set_transient( $key, $data, max( 60, self::TTL - ( time() - (int) $data['sent'] ) ) );
						$err = __( 'That code is not right. Please check the latest e-mail and try again.', 'nura-experience' );
					}
				}
			}
		}
		if ( $data && ! empty( $_GET['sent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$info = __( 'We sent you a new code.', 'nura-experience' );
		}
		get_header();
		?>
		<main class="na-verify-wrap"><div class="na-verify">
			<div class="na-verify__ico" aria-hidden="true"></div>
			<h1><?php esc_html_e( 'Check your e-mail', 'nura-experience' ); ?></h1>
			<?php if ( $data ) : ?>
				<p><?php echo esc_html( sprintf( /* translators: %s: masked e-mail */ __( 'If %s has a NURA account, we have sent it a 6-digit code. It expires in 10 minutes.', 'nura-experience' ), self::mask_email( $data['email'] ) ) ); ?></p>
				<?php if ( $info ) : ?><p class="na-ok"><?php echo esc_html( $info ); ?></p><?php endif; ?>
				<?php if ( $err ) : ?><p class="na-err" role="alert"><?php echo esc_html( $err ); ?></p><?php endif; ?>
				<form method="post" class="na-verify__form">
					<?php wp_nonce_field( 'nura_lc_' . $tok, 'nura_lc_nonce' ); ?>
					<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required autofocus aria-label="<?php esc_attr_e( '6-digit code', 'nura-experience' ); ?>">
					<label class="na-verify__remember"><input type="checkbox" name="remember" value="1"> <span><?php esc_html_e( 'Keep me signed in on this device (not on a shared phone or computer)', 'nura-experience' ); ?></span></label>
					<button type="submit" class="na-btn"><?php esc_html_e( 'Sign in', 'nura-experience' ); ?></button>
				</form>
				<form method="post" class="na-verify__resend"><?php wp_nonce_field( 'nura_lc_' . $tok, 'nura_lc_nonce' ); ?><input type="hidden" name="resend" value="1"><button type="submit"><?php esc_html_e( 'Send a new code', 'nura-experience' ); ?></button></form>
				<p class="na-muted"><?php esc_html_e( 'No e-mail? Check spam, or make sure this is the e-mail you used to create your account.', 'nura-experience' ); ?></p>
			<?php else : ?>
				<p class="na-err" role="alert"><?php echo esc_html( $err ); ?></p>
				<a class="na-btn" href="<?php echo esc_url( self::request_url() ); ?>"><?php esc_html_e( 'Ask for a new code', 'nura-experience' ); ?></a>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( self::account_url() ); ?>"><?php esc_html_e( 'Sign in with my password instead', 'nura-experience' ); ?></a></p>
			<p class="na-muted"><?php esc_html_e( 'NURA will never ask you for this code by phone or WhatsApp.', 'nura-experience' ); ?></p>
		</div></main>
		<?php
		get_footer();
	}
}
