<?php
/**
 * Private file storage for uploads in progress and saved videos.
 *
 * Chunked uploads need to append to a file on disk, which WP_Filesystem cannot
 * do, so this class uses PHP file functions directly on files inside the
 * plugin's own protected folder.
 *
 * Files live only inside uploads/milepost-reviews/ (resolved at runtime with
 * wp_upload_dir()), in a sub-folder with a random, unguessable name. File names
 * are random too, directory listing is blocked, direct access is denied on
 * Apache/LiteSpeed, and the plugin checks whether the server blocks direct access
 * and warns the site owner if it does not (for example on Nginx). No personal
 * data is written to disk: upload details are kept in the database.
 *
 * @package MilepostReviews
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- Streaming large video files in chunks requires direct file access.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * File storage helpers.
 */
class MPVR_Storage {

	/**
	 * Base private folder.
	 *
	 * @return string
	 */
	public static function base_dir() {
		$name = get_option( 'mpvr_storage_folder' );
		if ( ! is_string( $name ) || ! preg_match( '/^private-[a-z0-9]{32}$/', $name ) ) {
			$name = 'private-' . strtolower( wp_generate_password( 32, false, false ) );
			update_option( 'mpvr_storage_folder', $name, false );
		}
		return self::root_dir() . '/' . $name;
	}

	/**
	 * The plugin's own folder inside uploads: uploads/milepost-reviews.
	 *
	 * @return string
	 */
	public static function root_dir() {
		$up = wp_upload_dir( null, false );
		return untrailingslashit( wp_normalize_path( $up['basedir'] ) ) . '/milepost-reviews';
	}

	/**
	 * Is a path inside the plugin's own uploads folder?
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public static function in_root( $path ) {
		$path = wp_normalize_path( $path );
		$root = trailingslashit( self::root_dir() );
		return 0 === strpos( $path, $root ) && false === strpos( $path, '..' );
	}

	/**
	 * Folder for uploads in progress.
	 *
	 * @return string
	 */
	public static function tmp_dir() {
		return self::base_dir() . '/tmp';
	}

	/**
	 * Folder for finished videos kept on this site.
	 *
	 * @return string
	 */
	public static function video_dir() {
		return self::base_dir() . '/videos';
	}

	/**
	 * Create folders and block direct web access to them.
	 */
	public static function ensure_dirs() {
		foreach ( array( self::root_dir(), self::base_dir(), self::tmp_dir(), self::video_dir() ) as $dir ) {
			if ( 0 !== strpos( wp_normalize_path( $dir ), self::root_dir() ) ) {
				continue;
			}
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			if ( ! file_exists( $dir . '/index.php' ) ) {
				file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
			}
		}
		$ht = self::root_dir() . '/.htaccess';
		if ( ! file_exists( $ht ) ) {
			file_put_contents( $ht, "# Milepost Reviews: block direct access to private files.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		}
	}

	/**
	 * Check whether the web server lets visitors open files in the private folder
	 * directly (for example Nginx, which ignores .htaccess). Writes a harmless
	 * test file, requests it over HTTP, then deletes it. Cached for a day.
	 *
	 * @param bool $force Skip the cached result.
	 * @return string 'blocked', 'open' or 'unknown'.
	 */
	public static function direct_access_status( $force = false ) {
		$cached = get_transient( 'mpvr_access_check' );
		if ( ! $force && in_array( $cached, array( 'blocked', 'open', 'unknown' ), true ) ) {
			return $cached;
		}
		self::ensure_dirs();
		$name   = 'access-test-' . strtolower( wp_generate_password( 16, false, false ) ) . '.txt';
		$file   = self::base_dir() . '/' . $name;
		$mark   = 'mpvr-' . wp_generate_password( 20, false, false );
		$status = 'unknown';
		if ( self::in_root( $file ) && false !== file_put_contents( $file, $mark ) ) {
			$up  = wp_upload_dir( null, false );
			$url = trailingslashit( $up['baseurl'] ) . 'milepost-reviews/' . basename( self::base_dir() ) . '/' . $name;
			$res = wp_remote_get(
				$url,
				array(
					'timeout'     => 8,
					'redirection' => 0,
					'sslverify'   => false, // Loopback request to this same site; some hosts use self-signed certificates.
				)
			);
			if ( ! is_wp_error( $res ) ) {
				$status = ( 200 === (int) wp_remote_retrieve_response_code( $res ) && false !== strpos( (string) wp_remote_retrieve_body( $res ), $mark ) ) ? 'open' : 'blocked';
			}
			wp_delete_file( $file );
		}
		set_transient( 'mpvr_access_check', $status, DAY_IN_SECONDS );
		return $status;
	}

	/**
	 * Is this a valid upload token?
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function valid_token( $token ) {
		return is_string( $token ) && (bool) preg_match( '/^[a-f0-9]{32}$/', $token );
	}

	/**
	 * Path of the partial video for a token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function part_path( $token ) {
		return self::tmp_dir() . '/' . $token . '.part';
	}

	/**
	 * Read upload state.
	 *
	 * @param string $token Token.
	 * @return array|null
	 */
	public static function get_state( $token ) {
		if ( ! self::valid_token( $token ) ) {
			return null;
		}
		$data = get_option( 'mpvr_up_' . $token );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Save upload state.
	 *
	 * @param string $token Token.
	 * @param array  $state State.
	 */
	public static function put_state( $token, $state ) {
		if ( ! self::valid_token( $token ) ) {
			return;
		}
		update_option( 'mpvr_up_' . $token, $state, false );
		$index = get_option( 'mpvr_up_index', array() );
		$index = is_array( $index ) ? $index : array();
		if ( ! isset( $index[ $token ] ) ) {
			$index[ $token ] = time();
			update_option( 'mpvr_up_index', $index, false );
		}
	}

	/**
	 * Bytes received so far.
	 *
	 * @param string $token Token.
	 * @return int
	 */
	public static function received( $token ) {
		return MPVR_Crypto::plain_size( self::part_path( $token ) );
	}

	/**
	 * Append a chunk to the partial file.
	 *
	 * @param string $token Token.
	 * @param string $data  Binary data.
	 * @return bool
	 */
	public static function append( $token, $data ) {
		$path = self::part_path( $token );
		if ( ! self::valid_token( $token ) || ! self::in_root( $path ) ) {
			return false;
		}
		if ( ! MPVR_Crypto::available() ) {
			return false;
		}
		$fh = fopen( $path, 'c+b' );
		if ( ! $fh ) {
			return false;
		}
		flock( $fh, LOCK_EX );
		clearstatcache( true, $path );
		$size = (int) filesize( $path );
		if ( $size < MPVR_Crypto::HEADER ) {
			// New file: start with the marker and a fresh random nonce.
			ftruncate( $fh, 0 );
			$head = MPVR_Crypto::new_header();
			fwrite( $fh, $head );
			$size = MPVR_Crypto::HEADER;
		} else {
			fseek( $fh, 0 );
			$head = (string) fread( $fh, MPVR_Crypto::HEADER );
		}
		$ok = false;
		if ( MPVR_Crypto::MAGIC === substr( $head, 0, 8 ) ) {
			// Encrypt before writing, so the visitor's bytes never reach the disk as sent.
			$enc = MPVR_Crypto::xcrypt( $data, substr( $head, 8, 8 ), $size - MPVR_Crypto::HEADER );
			if ( false !== $enc ) {
				fseek( $fh, 0, SEEK_END );
				$ok = fwrite( $fh, $enc );
				fflush( $fh );
			}
		}
		flock( $fh, LOCK_UN );
		fclose( $fh );
		return false !== $ok;
	}

	/**
	 * Read part of the partial file.
	 *
	 * @param string $token  Token.
	 * @param int    $offset Start byte.
	 * @param int    $length Bytes.
	 * @return string
	 */
	public static function read( $token, $offset, $length ) {
		if ( ! self::valid_token( $token ) ) {
			return '';
		}
		return MPVR_Crypto::read( self::part_path( $token ), $offset, $length );
	}

	/**
	 * Move the finished upload into permanent private storage.
	 *
	 * @param string $token Token.
	 * @param string $ext   File extension.
	 * @return string|false Path relative to the video folder.
	 */
	public static function keep( $token, $ext ) {
		$sub = gmdate( 'Y/m' );
		$dir = self::video_dir() . '/' . $sub;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$name = 'review-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 32, false, false ) . '.' . $ext . '.enc';
		$from = self::part_path( $token );
		$to   = $dir . '/' . $name;
		if ( ! self::valid_token( $token ) || ! in_array( $ext, array( 'mp4', 'mov', 'webm' ), true ) || ! self::in_root( $from ) || ! self::in_root( $to ) ) {
			return false;
		}
		// Only keep an encrypted file whose decrypted content is a real video recording.
		if ( ! MPVR_Crypto::header( $from ) || ! MPVR_Media_Check::check_file( $from, $ext ) ) {
			return false;
		}
		if ( ! rename( $from, $to ) ) {
			return false;
		}
		return $sub . '/' . $name;
	}

	/**
	 * Remove temporary files for a token.
	 *
	 * @param string $token Token.
	 */
	public static function discard( $token ) {
		if ( ! self::valid_token( $token ) ) {
			return;
		}
		$p = self::part_path( $token );
		if ( file_exists( $p ) ) {
			wp_delete_file( $p );
		}
		delete_option( 'mpvr_up_' . $token );
		$index = get_option( 'mpvr_up_index', array() );
		if ( is_array( $index ) && isset( $index[ $token ] ) ) {
			unset( $index[ $token ] );
			update_option( 'mpvr_up_index', $index, false );
		}
	}

	/**
	 * Absolute path of a kept video, guarded against path tricks.
	 *
	 * @param string $rel Relative path.
	 * @return string|false
	 */
	public static function video_path( $rel ) {
		if ( ! is_string( $rel ) || ! preg_match( '#^\d{4}/\d{2}/review-[A-Za-z0-9-]+\.(mp4|webm|mov)(\.enc)?$#', $rel ) ) {
			return false;
		}
		$path = self::video_dir() . '/' . $rel;
		return file_exists( $path ) ? $path : false;
	}

	/**
	 * Delete uploads that were never finished (older than 7 days).
	 */
	public static function cleanup_stale_uploads() {
		$dir = self::tmp_dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$cutoff = time() - 7 * DAY_IN_SECONDS;
		$index  = get_option( 'mpvr_up_index', array() );
		foreach ( (array) $index as $token => $started ) {
			if ( (int) $started < $cutoff ) {
				self::discard( (string) $token );
			}
		}
		foreach ( (array) glob( $dir . '/*.part' ) as $file ) {
			if ( $file && filemtime( $file ) < $cutoff ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Stream a video to the browser with support for seeking (Range requests).
	 *
	 * @param string $path File path.
	 * @param string $mime Mime type.
	 */
	public static function stream( $path, $mime ) {
		$enc   = MPVR_Crypto::header( $path );
		$size  = $enc ? $enc['size'] : (int) filesize( $path );
		$start = 0;
		$end   = $size - 1;
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Accept-Ranges: bytes' );
		header( 'X-Content-Type-Options: nosniff' );
		$range = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		if ( $range && preg_match( '/bytes=(\d*)-(\d*)/', $range, $m ) ) {
			if ( '' !== $m[1] ) {
				$start = (int) $m[1];
				if ( '' !== $m[2] ) {
					$end = min( (int) $m[2], $size - 1 );
				}
			} elseif ( '' !== $m[2] ) {
				$start = max( 0, $size - (int) $m[2] );
			}
			if ( $start > $end ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $size );
				exit;
			}
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		}
		header( 'Content-Length: ' . ( $end - $start + 1 ) );
		$pos  = $start;
		$left = $end - $start + 1;
		if ( $enc ) {
			while ( $left > 0 ) {
				$buf = MPVR_Crypto::read( $path, $pos, (int) min( 1048576, $left ) );
				if ( '' === $buf ) {
					break;
				}
				echo $buf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary video data.
				$pos  += strlen( $buf );
				$left -= strlen( $buf );
				flush();
			}
			exit;
		}
		// Videos saved by versions before encryption was added.
		$fh = fopen( $path, 'rb' );
		fseek( $fh, $start );
		while ( $left > 0 && ! feof( $fh ) ) {
			$buf = fread( $fh, (int) min( 1048576, $left ) );
			echo $buf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary video data.
			$left -= strlen( $buf );
			flush();
		}
		fclose( $fh );
		exit;
	}
}
