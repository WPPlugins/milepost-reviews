<?php
/**
 * Checks that uploaded data really is a browser video recording.
 *
 * This is a second layer of protection. The first is MPVR_Crypto: everything a
 * visitor uploads is encrypted before it is written, so stored files never
 * contain the visitor's bytes. On top of that, every upload piece is checked
 * before it is saved or sent anywhere (the first piece must start with a real
 * MP4, MOV or WebM signature, and no piece may contain PHP or script code), and
 * the complete video is checked again (detected type, container structure and
 * a full scan) before it is kept. Uploads that fail are deleted.
 *
 * @package MilepostReviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * Video content validation.
 */
class MPVR_Media_Check {

	/**
	 * Bytes kept from the end of the previous piece, so code split across two
	 * pieces is still found.
	 */
	const OVERLAP = 32;

	/**
	 * Most top-level MP4 boxes a recording may have. A 30-minute browser
	 * recording written in one-second fragments has about 3,600.
	 */
	const MAX_BOXES = 10000;

	/**
	 * Size of each read during checks (1 MB). Checks never read in smaller
	 * pieces, so the number of reads is limited by the file size.
	 */
	const WINDOW = 1048576;

	/**
	 * Results of files already checked during this request, so a file is
	 * never scanned twice in one request.
	 *
	 * @var array
	 */
	private static $checked = array();

	/**
	 * Patterns that never appear in a real recording but do appear in code.
	 * Each is long enough that a random match inside video data is practically
	 * impossible.
	 *
	 * @var string[]
	 */
	private static $code_patterns = array(
		'/<\?php[\s\/]/i',
		'/<script[\s>\/]/i',
		'/<%@?\s*(page|import|response|eval)/i',
	);

	/**
	 * Does a piece of data contain code?
	 *
	 * @param string $data Bytes to scan.
	 * @return bool
	 */
	public static function has_code( $data ) {
		foreach ( self::$code_patterns as $re ) {
			if ( preg_match( $re, $data ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Does the data start like a real recording of this type?
	 *
	 * @param string $head First bytes of the file (at least 16).
	 * @param string $ext  Expected extension: mp4, mov or webm.
	 * @return bool
	 */
	public static function has_signature( $head, $ext ) {
		if ( strlen( $head ) < 16 ) {
			return false;
		}
		if ( 'webm' === $ext ) {
			return "\x1A\x45\xDF\xA3" === substr( $head, 0, 4 );
		}
		if ( 'mp4' === $ext || 'mov' === $ext ) {
			$size  = unpack( 'N', substr( $head, 0, 4 ) );
			$first = substr( $head, 4, 4 );
			$ok    = 'mp4' === $ext ? array( 'ftyp' ) : array( 'ftyp', 'moov', 'wide', 'free', 'mdat' );
			return in_array( $first, $ok, true ) && ( 'ftyp' !== $first || ( $size[1] >= 8 && $size[1] <= 4096 ) );
		}
		return false;
	}

	/**
	 * Check one upload piece before it is saved.
	 *
	 * @param string $data   The piece.
	 * @param int    $offset Where the piece starts in the file.
	 * @param string $before Last bytes already saved (for overlap scanning).
	 * @param string $ext    Expected extension.
	 * @return bool
	 */
	public static function check_piece( $data, $offset, $before, $ext ) {
		if ( 0 === $offset && ! self::has_signature( $data, $ext ) ) {
			return false;
		}
		return ! self::has_code( $before . $data );
	}

	/**
	 * Check a complete stored file before it is kept. Encrypted files are
	 * decrypted in memory, piece by piece, for the check.
	 *
	 * @param string $path Absolute path.
	 * @param string $ext  Expected extension.
	 * @return bool
	 */
	public static function check_file( $path, $ext ) {
		$h = MPVR_Crypto::header( $path );
		if ( ! $h ) {
			return false;
		}
		$size = $h['size'];
		$memo = md5( $path . '|' . $size . '|' . $ext . '|' . (int) filemtime( $path ) );
		if ( isset( self::$checked[ $memo ] ) ) {
			return self::$checked[ $memo ];
		}
		$read = function ( $offset, $length ) use ( $path ) {
			return MPVR_Crypto::read( $path, $offset, $length );
		};
		$head = $read( 0, 4096 );
		$ok   = self::has_signature( $head, $ext )
			&& self::detected_type_ok( $head )
			&& ( 'webm' === $ext ? self::webm_structure_ok( $head ) : self::mp4_structure_ok( $read, $size ) )
			&& self::scan_file( $read, $size );

		self::$checked[ $memo ] = $ok;
		return $ok;
	}

	/**
	 * Ask PHP what the data really is (when the fileinfo extension is present).
	 *
	 * @param string $head First bytes of the video.
	 * @return bool
	 */
	private static function detected_type_ok( $head ) {
		if ( ! function_exists( 'finfo_open' ) ) {
			return true; // Signature, structure and code checks still apply.
		}
		$fi = finfo_open( FILEINFO_MIME_TYPE );
		if ( ! $fi ) {
			return true;
		}
		$type = (string) finfo_buffer( $fi, $head );
		finfo_close( $fi );
		return 0 === strpos( $type, 'video/' ) || in_array( $type, array( 'audio/webm', 'audio/mp4', 'application/octet-stream' ), true );
	}

	/**
	 * Walk the top-level MP4 boxes: every box must have a valid type and size,
	 * and together they must cover the whole file exactly. Box headers are read
	 * from 1 MB windows, so the number of reads is at most about one per
	 * megabyte of video, however the file is built, and the walk stops after
	 * MAX_BOXES boxes.
	 *
	 * @param callable $read Reader: function( $offset, $length ).
	 * @param int      $size Video size.
	 * @return bool
	 */
	private static function mp4_structure_ok( $read, $size ) {
		$pos   = 0;
		$boxes = 0;
		$win   = '';
		$from  = 0;
		while ( $pos < $size ) {
			if ( $pos < $from || $pos + 16 > $from + strlen( $win ) ) {
				$from = $pos;
				$win  = (string) $read( $pos, self::WINDOW );
			}
			$hdr = substr( $win, $pos - $from, 16 );
			if ( strlen( $hdr ) < 8 ) {
				return false;
			}
			$len  = unpack( 'N', substr( $hdr, 0, 4 ) );
			$len  = (int) $len[1];
			$type = substr( $hdr, 4, 4 );
			if ( ! preg_match( '/^[a-zA-Z0-9 \xA9]{4}$/', $type ) ) {
				return false;
			}
			if ( 1 === $len ) {
				if ( strlen( $hdr ) < 16 ) {
					return false;
				}
				$parts = unpack( 'Nhi/Nlo', substr( $hdr, 8, 8 ) );
				$len   = (int) ( $parts['hi'] * 4294967296 + $parts['lo'] );
			} elseif ( 0 === $len ) {
				$len = $size - $pos;
			}
			if ( $len < 8 || $pos + $len > $size ) {
				return false;
			}
			$pos += $len;
			++$boxes;
			if ( $boxes > self::MAX_BOXES ) {
				return false;
			}
		}
		return $pos === $size && $boxes >= 2;
	}

	/**
	 * Check the WebM (Matroska) header: an EBML header naming webm or
	 * matroska, followed by a Segment element.
	 *
	 * @param string $head First 64 bytes.
	 * @return bool
	 */
	private static function webm_structure_ok( $head ) {
		$first = ord( $head[4] );
		$width = 1;
		while ( $width <= 8 && ! ( $first & ( 0x80 >> ( $width - 1 ) ) ) ) {
			++$width;
		}
		if ( $width > 8 ) {
			return false;
		}
		$len = $first & ( 0xFF >> $width );
		for ( $i = 1; $i < $width; $i++ ) {
			$len = ( $len << 8 ) | ord( $head[ 4 + $i ] );
		}
		$end = 4 + $width + $len;
		if ( $end + 4 > strlen( $head ) ) {
			return false;
		}
		$header = substr( $head, 4 + $width, $len );
		if ( false === strpos( $header, 'webm' ) && false === strpos( $header, 'matroska' ) ) {
			return false;
		}
		return "\x18\x53\x80\x67" === substr( $head, $end, 4 );
	}

	/**
	 * Scan the whole video for code, 1 MB at a time with overlap.
	 *
	 * @param callable $read Reader: function( $offset, $length ).
	 * @param int      $size Video size.
	 * @return bool True when no code is found.
	 */
	private static function scan_file( $read, $size ) {
		$carry = '';
		for ( $pos = 0; $pos < $size; $pos += 1048576 ) {
			$buf = (string) $read( $pos, 1048576 );
			if ( '' === $buf ) {
				return false;
			}
			if ( self::has_code( $carry . $buf ) ) {
				return false;
			}
			$carry = substr( $buf, -self::OVERLAP );
		}
		return true;
	}
}
