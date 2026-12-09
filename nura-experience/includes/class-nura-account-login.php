<?php
/**
 * NURA Account Login - safer customer sign-in on My Account (1.139.0).
 *
 * Works with NURA Login Guard (lockouts, bot traps, password policy, HTTPS)
 * and NURA Account (e-mail two-step verification, devices, alerts). Adds:
 *
 *  1. No account fishing on sign-in: "unknown e-mail", "unknown username" and
 *     "wrong password for this e-mail" all show the same message, so nobody can
 *     use the sign-in form to test which e-mail addresses have an account.
 *     Error codes are kept, so lockout counting is unchanged; the lockout and
 *     bot-trap messages are left as they are.
 *  2. No account fishing on "Lost your password?": an unknown e-mail or username
 *     gets the same "reset link sent" screen as a real one, and no e-mail is
 *     sent. The hourly reset limit and bot trap still run first.
 *  3. Password changed on Account details = every other signed-in device is
 *     signed out (the device used to change it stays signed in).
 *  4. A short "protected sign-in" note under the My Account sign-in form,
 *     with a shared-device reminder about "Remember me".
 *
 * Switch any part off with filters:
 *   nurax_generic_login_errors, nurax_quiet_lost_password,
 *   nurax_logout_others_on_password_change, nurax_login_safety_note
 *   (add_filter( '<name>', '__return_false' );).
 *
 * @package NURA_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NURAX_Account_Login {

	/** WP_Error codes that would reveal whether an account exists. */
	const REVEALING = array( 'invalid_username', 'invalid_email', 'incorrect_password' );

	/** Session token of the cookie WordPress set during this request (password change re-issues it). */
	private static $fresh_token = '';

	public function __construct() {
		// 1. Same message for every wrong e-mail / username / password.
		add_filter( 'authenticate', array( $this, 'generic_error' ), 99, 3 );

		// 2. Same answer for known and unknown e-mails on lost password.
		add_action( 'lostpassword_post', array( $this, 'quiet_lost_password' ), 20, 2 );

		// 3. Password change signs out other devices.
		add_action( 'set_logged_in_cookie', array( $this, 'remember_token' ), 10, 6 );
		add_action( 'woocommerce_save_account_details', array( $this, 'after_account_save' ), 30, 1 );

		// 4. Reassurance under the sign-in form.
		add_action( 'woocommerce_login_form_end', array( $this, 'safety_note' ), 20 );
	}

	/* ---------------------------------------------- 1. generic sign-in error */

	public static function generic_message() {
		return sprintf(
			/* translators: %s: lost password URL */
			__( 'The e-mail, username or password is not right. Please try again or <a href="%s">reset your password</a>.', 'nura-experience' ),
			esc_url( wp_lostpassword_url() )
		);
	}

	public function generic_error( $user, $username, $password ) {
		if ( ! is_wp_error( $user ) || ! apply_filters( 'nurax_generic_login_errors', true ) ) {
			return $user;
		}
		$codes = $user->get_error_codes();
		// Lockout and bot-trap messages stay as they are.
		if ( array_intersect( array( 'nurax_locked', 'nurax_bot' ), $codes ) ) {
			return $user;
		}
		$hit = array_values( array_intersect( self::REVEALING, $codes ) );
		if ( ! $hit ) {
			return $user;
		}
		// Keep the original code so wp_login_failed and the lockout counters behave exactly as before.
		return new WP_Error( $hit[0], self::generic_message() );
	}

	/* ------------------------------------------ 2. quiet lost-password answer */

	/**
	 * Runs after NURA Login Guard (priority 10), so the bot trap and the hourly
	 * reset limit still apply. Only acts when the account does not exist.
	 *
	 * @param WP_Error      $errors    Errors so far.
	 * @param WP_User|false $user_data Account found for the e-mail / username, or false.
	 */
	public function quiet_lost_password( $errors, $user_data = false ) {
		if ( $user_data instanceof WP_User || ! apply_filters( 'nurax_quiet_lost_password', true ) ) {
			return;
		}
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its lost_password nonce before this runs; core's form has none.
		$login = isset( $_POST['user_login'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) ) : '';
		$is_wc = isset( $_POST['wc_reset_password'] );
		// phpcs:enable
		if ( '' === $login ) {
			return; // "Enter a username or e-mail" stays.
		}
		if ( is_wp_error( $errors ) ) {
			// Core adds invalid_email before this hook for an unknown e-mail; anything else (rate limit, bot trap) wins.
			$other = array_diff( $errors->get_error_codes(), array( 'invalid_email', 'invalidcombo' ) );
			if ( $other ) {
				return;
			}
		}
		if ( $is_wc && function_exists( 'wc_get_account_endpoint_url' ) ) {
			$to = add_query_arg( 'reset-link-sent', 'true', wc_get_account_endpoint_url( 'lost-password' ) );
		} else {
			$to = add_query_arg( 'checkemail', 'confirm', wp_login_url() );
		}
		wp_safe_redirect( $to );
		exit;
	}

	/* --------------------------- 3. password change signs out other devices */

	public function remember_token( $cookie, $expire, $expiration, $user_id, $scheme, $token = '' ) {
		if ( $token ) {
			self::$fresh_token = (string) $token;
		}
	}

	public function after_account_save( $user_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the save_account_details nonce.
		if ( empty( $_POST['password_1'] ) || ! apply_filters( 'nurax_logout_others_on_password_change', true ) ) {
			return;
		}
		$user_id = (int) $user_id;
		if ( ! $user_id || get_current_user_id() !== $user_id ) {
			return;
		}
		// WordPress re-issues the cookie when the password changes; keep that new session, not the old one.
		$keep = self::$fresh_token ? self::$fresh_token : wp_get_session_token();
		if ( ! $keep ) {
			return;
		}
		WP_Session_Tokens::get_instance( $user_id )->destroy_others( $keep );
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( __( 'Your password is changed and every other device has been signed out.', 'nura-experience' ), 'success' );
		}
	}

	/* --------------------------------------------- 4. note under the form */

	public function safety_note() {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || is_user_logged_in() || ! apply_filters( 'nurax_login_safety_note', true ) ) {
			return;
		}
		echo '<p class="na-login-safe"><span class="na-login-safe__ico" aria-hidden="true"></span><span>'
			. esc_html__( 'Protected sign-in: encrypted connection, automatic lock after repeated wrong passwords, sign-in by e-mailed code, and optional two-step verification under Login & security. On a shared phone or computer, leave "Remember me" unticked.', 'nura-experience' )
			. '</span></p>';
	}
}
