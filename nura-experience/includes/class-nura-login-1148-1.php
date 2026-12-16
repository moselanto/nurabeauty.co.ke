<?php
/**
 * NURA Experience 1.148.1 - readable "Prove your humanity" answer box on the staff sign-in.
 *
 * The check is Jetpack's brute-force protection maths question (field #jetpack_protect_answer). Jetpack prints it
 * with an inline width of 50px and height of 25px; the theme's sign-in styles then add 14px padding on each side
 * and a 48px minimum height, so only one digit (and the number arrows) could be seen. This file sizes the field to
 * match the other sign-in boxes, hides the number arrows, lines the question up with the box and tells phones to
 * open the number keypad. Nothing about the check itself changes.
 * Off switch: add_filter( 'nurax_11481_login_math', '__return_false' ).
 *
 * @package NURA_Experience
 */

defined( 'ABSPATH' ) || exit;

class NURAX_Login_Math_11481 {

	public static function init() {
		add_action( 'login_head', array( __CLASS__, 'css' ), 999 );
		add_action( 'login_footer', array( __CLASS__, 'js' ), 999 );
	}

	public static function on() {
		return (bool) apply_filters( 'nurax_11481_login_math', true );
	}

	public static function css() {
		if ( ! self::on() ) {
			return;
		}
		echo '<style id="nurax-11481-login-math">'
			. '.login #loginform label[for=jetpack_protect_answer]{display:inline-block;vertical-align:middle!important;font-size:16px;font-weight:600;color:#0E0E0E;margin:0 10px 0 0}'
			. '.login #loginform #jetpack_protect_answer{display:inline-block;width:120px!important;max-width:100%;height:48px!important;min-height:48px;padding:0 14px!important;margin:0!important;font-size:18px!important;line-height:48px;font-weight:600;letter-spacing:1px;color:#0E0E0E;text-align:center;vertical-align:middle!important;box-sizing:border-box;-moz-appearance:textfield;appearance:textfield}'
			. '.login #loginform #jetpack_protect_answer::-webkit-outer-spin-button,.login #loginform #jetpack_protect_answer::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}'
			. '.login #loginform #jetpack_protect_answer+input+br,.login #loginform label[for=jetpack_protect_answer]+br{display:none}'
			. '</style>';
	}

	public static function js() {
		if ( ! self::on() ) {
			return;
		}
		echo '<script id="nurax-11481-login-math-js">(function(){var i=document.getElementById("jetpack_protect_answer");if(!i){return;}'
			. 'i.setAttribute("inputmode","numeric");i.setAttribute("autocomplete","off");i.setAttribute("aria-label","Answer to the sum");'
			. 'i.removeAttribute("size");})();</script>';
	}
}

NURAX_Login_Math_11481::init();
