<?php
/**
 * Authenticated encryption at rest for tenant secrets (webhook secrets,
 * tenant merchant keys). Uses PHP libsodium secretbox with OpenSSL AES-256-GCM fallback.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

defined( 'ABSPATH' ) || exit;

final class Crypto {

	private static function master_key(): string {
		$raw = getenv( 'LITHEME_SAAS_MASTER_KEY' );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			$raw = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . '|' . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : 'litheme-dev-key' );
		}
		return hash( 'sha256', $raw, true );
	}

	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}
		$key = self::master_key();
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $key );
			return 's1:' . base64_encode( $nonce . $cipher );
		}
		$iv     = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		return 'g1:' . base64_encode( $iv . $tag . (string) $cipher );
	}

	public static function decrypt( string $encoded ): string {
		if ( '' === $encoded ) {
			return '';
		}
		$key = self::master_key();
		if ( str_starts_with( $encoded, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$raw = base64_decode( substr( $encoded, 3 ), true );
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}
			$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
			return false === $plain ? '' : $plain;
		}
		if ( str_starts_with( $encoded, 'g1:' ) ) {
			$raw = base64_decode( substr( $encoded, 3 ), true );
			if ( false === $raw || strlen( $raw ) <= 28 ) {
				return '';
			}
			$iv     = substr( $raw, 0, 12 );
			$tag    = substr( $raw, 12, 16 );
			$cipher = substr( $raw, 28 );
			$plain  = openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return false === $plain ? '' : $plain;
		}
		return '';
	}
}
