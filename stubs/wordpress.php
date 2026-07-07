<?php
/**
 * Minimal WordPress function stubs for IDE analysis.
 *
 * These declarations are not loaded by the plugin at runtime. They exist so
 * Intelephense can understand WordPress template files in this standalone repo.
 *
 * @package SafeUpdateAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '' );
}

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( string $single, string $plural, int $number, string $domain = 'default' ): string {
		return 1 === $number ? $single : $plural;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $path = '', string $scheme = 'admin' ): string {
		return $path;
	}
}

if ( ! function_exists( 'date_i18n' ) ) {
	function date_i18n( string $format, int|false $timestamp_with_offset = false, bool $gmt = false ): string {
		return date( $format, false === $timestamp_with_offset ? time() : $timestamp_with_offset );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( mixed $text ): string {
		return (string) $text;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( mixed $text ): string {
		return (string) $text;
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( string $text, string $domain = 'default' ): void {
		echo esc_html( $text );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url, array|null $protocols = null, string $_context = 'display' ): string {
		return $url;
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( string $show = '', string $filter = 'raw' ): string {
		return '';
	}
}

if ( ! function_exists( 'get_site_transient' ) ) {
	function get_site_transient( string $transient ): mixed {
		return false;
	}
}

if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite(): bool {
		return false;
	}
}
