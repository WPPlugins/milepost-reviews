<?php
/**
 * Encryption at rest for stored videos.
 *
 * Every byte a visitor uploads is encrypted (AES-256-CTR, with a random
 * per-file nonce and a per-site key kept in the database) before it is written
 * to disk. Files on disk therefore never contain the visitor's original bytes,
 * so they cannot contain code a visitor wrote, and they cannot be watched even
 * if someone reaches the folder directly. Videos are decrypted only when an
 * administrator plays or downloads them, or when they are forwarded to the
 * site owner's Google Drive.
 *
 * File layout: 8-byte marker "MPVRENC1", 8-byte random nonce, then the
 * encrypted data (same length as the original video).
 *
 * @package MilepostReviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Video encryption helpers.
 */
class MPVR_Crypto {

	const MAGIC  = 'MPVRENC1';
	const HEADER = 16;
	const CIPHER = 'aes-256-ctr';
	const OPTION = 'mpvr_storage_key';

	/**
	 * Can this server encrypt videos?
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'openssl_encrypt' )
			&& function_exists( 'openssl_get_cipher_methods' )
			&& in_array( self::CIPHER, array_map( 'strtolower', openssl_get_cipher_methods() ), true );
	}

	/**
	 * The site's 32-byte storage key, created on first use.
	 *
	 * @return string
	 */
	private static function key() {
		$stored = get_option( self::OPTION );
		$raw    = is_string( $stored ) ? base64_decode( $stored, true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding the stored binary key.
		if ( ! is_string( $raw ) || 32 !== strlen( $raw ) ) {
			$raw = random_bytes( 32 );
			update_option( self::OPTION, base64_encode( $raw ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing a binary key as text.
		}
		return $raw;
	}

	/**
	 * A new file header with a fresh random nonce.
	 *
	 * @return string
	 */
	public static function new_header() {
		return self::MAGIC . random_bytes( 8 );
	}

	/**
	 * Encrypt or decrypt data that sits at a given position in a file.
	 * (CTR mode: the same operation does both.)
	 *
	 * @param string $data   Bytes.
	 * @param string $nonce  8-byte file nonce.
	 * @param int    $offset Position of $data within the original video.
	 * @return string|false
	 */
	public static function xcrypt( $data, $nonce, $offset ) {
		if ( '' === $data ) {
			return '';
		}
		$block = intdiv( (int) $offset, 16 );
		$skip  = (int) $offset % 16;
		$iv    = $nonce . pack( 'J', $block );
		$out   = openssl_encrypt( str_repeat( "\0", $skip ) . $data, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv );
		return false === $out ? false : substr( $out, $skip );
	}

	/**
	 * Read a file's header.
	 *
	 * @param string $path Absolute path.
	 * @return array|null array( 'nonce' => string, 'size' => int ) for an encrypted file, null otherwise.
	 */
	public static function header( $path ) {
		clearstatcache( true, $path );
		if ( ! is_readable( $path ) || filesize( $path ) < self::HEADER ) {
			return null;
		}
		$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading a private file header.
		if ( ! $fh ) {
			return null;
		}
		$head = (string) fread( $fh, self::HEADER ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		if ( self::MAGIC !== substr( $head, 0, 8 ) ) {
			return null;
		}
		return array(
			'nonce' => substr( $head, 8, 8 ),
			'size'  => (int) filesize( $path ) - self::HEADER,
		);
	}

	/**
	 * Size of the original video stored in a file.
	 *
	 * @param string $path Absolute path.
	 * @return int
	 */
	public static function plain_size( $path ) {
		$h = self::header( $path );
		return $h ? $h['size'] : 0;
	}

	/**
	 * Read and decrypt part of a stored video.
	 *
	 * @param string $path   Absolute path.
	 * @param int    $offset Position in the original video.
	 * @param int    $length Bytes wanted.
	 * @return string
	 */
	public static function read( $path, $offset, $length ) {
		$h = self::header( $path );
		if ( ! $h || $length <= 0 || $offset >= $h['size'] ) {
			return '';
		}
		$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming a large private file in pieces.
		if ( ! $fh ) {
			return '';
		}
		fseek( $fh, self::HEADER + $offset );
		$enc = (string) fread( $fh, (int) min( $length, $h['size'] - $offset ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return (string) self::xcrypt( $enc, $h['nonce'], $offset );
	}
}
