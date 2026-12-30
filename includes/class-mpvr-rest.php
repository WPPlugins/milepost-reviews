<?php
/**
 * Public REST endpoints for chunked, resumable video uploads.
 *
 * These endpoints are intentionally open to visitors (no login), because
 * anyone you send the page to should be able to leave a review. They are
 * protected by per-hour limits, a honeypot field, a random upload token,
 * strict size and type checks, and they only ever write inside the
 * plugin's private folder.
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Upload API.
 */
class MPVR_Rest {

	const NS    = 'mpvr/v1';
	const CHUNK = 2097152;

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/uploads',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'start' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/uploads/(?P<token>[a-f0-9]{32})',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/uploads/(?P<token>[a-f0-9]{32})/chunk',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'chunk' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/uploads/(?P<token>[a-f0-9]{32})/finish',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'finish' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Error response helper.
	 *
	 * @param string $message Message for the visitor.
	 * @param int    $status  HTTP status.
	 * @param array  $extra   Extra fields.
	 * @return WP_REST_Response
	 */
	private static function fail( $message, $status = 400, $extra = array() ) {
		return new WP_REST_Response(
			array_merge(
				array(
					'ok'    => false,
					'error' => $message,
				),
				$extra
			),
			$status
		);
	}

	/**
	 * Largest upload we accept, based on the recording limit.
	 *
	 * @return int Bytes.
	 */
	private static function max_bytes() {
		$minutes = (int) MPVR_Settings::get( 'max_minutes' );
		return (int) min( 1073741824, max( 52428800, $minutes * 60 * 625000 ) );
	}

	/**
	 * Start an upload.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function start( WP_REST_Request $req ) {
		$p = $req->get_json_params();
		if ( ! is_array( $p ) ) {
			return self::fail( __( 'Invalid request.', 'milepost-reviews' ) );
		}
		if ( ! empty( $p['website'] ) ) {
			return self::fail( __( 'Upload blocked.', 'milepost-reviews' ), 403 );
		}
		$name    = mb_substr( sanitize_text_field( $p['name'] ?? '' ), 0, 80 );
		$email   = sanitize_email( $p['email'] ?? '' );
		$mime    = strtolower( strtok( (string) ( $p['mimeType'] ?? '' ), ';' ) );
		$size    = absint( $p['size'] ?? 0 );
		$seconds = absint( $p['seconds'] ?? 0 );
		$types   = array(
			'video/mp4'       => 'mp4',
			'video/webm'      => 'webm',
			'video/quicktime' => 'mov',
		);

		if ( '' === $name ) {
			return self::fail( __( 'Please enter your name.', 'milepost-reviews' ) );
		}
		if ( ! is_email( $email ) ) {
			return self::fail( __( 'Please enter a valid email address.', 'milepost-reviews' ) );
		}
		if ( empty( $p['consent'] ) ) {
			return self::fail( __( 'Please check the permission box.', 'milepost-reviews' ) );
		}
		if ( ! MPVR_Crypto::available() ) {
			return self::fail( __( 'This website cannot accept video reviews right now. Please let the site owner know.', 'milepost-reviews' ), 503 );
		}
		if ( ! isset( $types[ $mime ] ) ) {
			return self::fail( __( 'That file is not a supported video.', 'milepost-reviews' ) );
		}
		if ( $size < 1024 || $size > self::max_bytes() ) {
			return self::fail( __( 'That video is too large or empty. Please record again.', 'milepost-reviews' ) );
		}

		$hour_key = 'mpvr_rate_' . gmdate( 'YmdH' );
		$count    = (int) get_transient( $hour_key );
		if ( $count >= (int) MPVR_Settings::get( 'rate_limit_hour' ) ) {
			return self::fail( __( 'We are receiving a lot of reviews right now. Please try again in an hour.', 'milepost-reviews' ), 429 );
		}
		$ip_key   = 'mpvr_ip_' . substr( wp_hash( self::client_ip() ), 0, 20 ) . '_' . gmdate( 'YmdH' );
		$ip_count = (int) get_transient( $ip_key );
		if ( $ip_count >= (int) MPVR_Settings::get( 'rate_limit_ip_hour' ) ) {
			return self::fail( __( 'You have sent several videos in the last hour. Please try again later.', 'milepost-reviews' ), 429 );
		}
		set_transient( $hour_key, $count + 1, HOUR_IN_SECONDS + 60 );
		set_transient( $ip_key, $ip_count + 1, HOUR_IN_SECONDS + 60 );

		MPVR_Storage::ensure_dirs();
		$token = bin2hex( random_bytes( 16 ) );
		$stamp = wp_date( 'Y-m-d H-i' );
		$state = array(
			'name'        => $name,
			'email'       => $email,
			'mime'        => $mime,
			'ext'         => $types[ $mime ],
			'size'        => $size,
			'seconds'     => $seconds,
			'created'     => time(),
			'storage'     => MPVR_Settings::drive_ready() ? 'drive' : 'local',
			'file_name'   => 'Video Review - ' . preg_replace( '/[\\\\\/:*?"<>|]/', '', $name ) . ' - ' . $stamp . '.' . $types[ $mime ],
			/* translators: 1: reviewer name, 2: reviewer email, 3: date and time. */
			'description' => sprintf( __( 'Video review from %1$s <%2$s>, submitted %3$s.', 'milepost-reviews' ), $name, $email, $stamp ),
		);
		MPVR_Storage::put_state( $token, $state );
		return new WP_REST_Response(
			array(
				'ok'    => true,
				'token' => $token,
				'chunk' => self::CHUNK,
			)
		);
	}

	/**
	 * How much of an upload has arrived (used to resume).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function status( WP_REST_Request $req ) {
		$token = $req['token'];
		$state = MPVR_Storage::get_state( $token );
		if ( ! $state ) {
			return self::fail( __( 'This upload expired. Please send your video again.', 'milepost-reviews' ), 404, array( 'expired' => true ) );
		}
		return new WP_REST_Response(
			array(
				'ok'       => true,
				'received' => MPVR_Storage::received( $token ),
				'size'     => (int) $state['size'],
			)
		);
	}

	/**
	 * Receive one piece of the video.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function chunk( WP_REST_Request $req ) {
		$token = $req['token'];
		$state = MPVR_Storage::get_state( $token );
		if ( ! $state ) {
			return self::fail( __( 'This upload expired. Please send your video again.', 'milepost-reviews' ), 404, array( 'expired' => true ) );
		}
		$offset   = absint( $req->get_param( 'offset' ) );
		$data     = (string) $req->get_body();
		$len      = strlen( $data );
		$received = MPVR_Storage::received( $token );

		if ( 0 === $len || $len > self::CHUNK * 2 ) {
			return self::fail( __( 'Invalid upload piece.', 'milepost-reviews' ) );
		}
		if ( $offset > $received ) {
			return self::fail( __( 'Upload out of order.', 'milepost-reviews' ), 409, array( 'received' => $received ) );
		}
		if ( $offset + $len > (int) $state['size'] ) {
			return self::fail( __( 'The upload is larger than expected.', 'milepost-reviews' ), 400 );
		}
		if ( $offset + $len > $received ) {
			$fresh  = substr( $data, $received - $offset );
			$before = $received > 0 ? MPVR_Storage::read( $token, max( 0, $received - MPVR_Media_Check::OVERLAP ), MPVR_Media_Check::OVERLAP ) : '';
			if ( ! MPVR_Media_Check::check_piece( $fresh, $received, $before, $state['ext'] ) ) {
				MPVR_Storage::discard( $token );
				return self::fail( __( 'This file does not look like a video recording, so it was not accepted.', 'milepost-reviews' ), 415 );
			}
			if ( ! MPVR_Storage::append( $token, $fresh ) ) {
				return self::fail( __( 'The server could not save your video. Please try again.', 'milepost-reviews' ), 500, array( 'retry' => true ) );
			}
			$received = MPVR_Storage::received( $token );
		}

		if ( 'drive' === $state['storage'] && empty( $state['drive_error'] ) ) {
			$pumped = MPVR_Drive::pump( $token, $state, false );
			if ( is_wp_error( $pumped ) ) {
				$state                = MPVR_Storage::get_state( $token );
				$state['drive_tries'] = (int) ( $state['drive_tries'] ?? 0 ) + 1;
				if ( $state['drive_tries'] >= 3 ) {
					$state['drive_error'] = $pumped->get_error_message();
				}
				MPVR_Storage::put_state( $token, $state );
			}
		}

		return new WP_REST_Response(
			array(
				'ok'       => true,
				'received' => $received,
			)
		);
	}

	/**
	 * Finish the upload: store the video, save the review, send emails.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function finish( WP_REST_Request $req ) {
		$token = $req['token'];
		$state = MPVR_Storage::get_state( $token );
		if ( ! $state ) {
			return self::fail( __( 'This upload expired. Please send your video again.', 'milepost-reviews' ), 404, array( 'expired' => true ) );
		}
		$received = MPVR_Storage::received( $token );
		if ( $received < (int) $state['size'] ) {
			return self::fail( __( 'The upload is not finished yet.', 'milepost-reviews' ), 409, array( 'received' => $received ) );
		}

		// Only one finish request per upload can run at a time.
		$lock = 'mpvr_lock_' . $token;
		if ( ! add_option( $lock, time(), '', false ) ) {
			$since = (int) get_option( $lock );
			if ( $since > time() - 10 * MINUTE_IN_SECONDS ) {
				return self::fail( __( 'Still saving your video. One moment…', 'milepost-reviews' ), 409, array( 'retry' => true ) );
			}
			update_option( $lock, time(), false ); // A stale lock from a request that died.
		}
		try {
			return self::finish_locked( $req, $token, $state );
		} finally {
			delete_option( $lock );
		}
	}

	/**
	 * Finish an upload while holding its lock.
	 *
	 * @param WP_REST_Request $req   Request.
	 * @param string          $token Upload token.
	 * @param array           $state Upload state.
	 * @return WP_REST_Response
	 */
	private static function finish_locked( WP_REST_Request $req, $token, $state ) {
		// The full content check runs once per upload. Its result is remembered,
		// so retries (for example while Google Drive finishes saving) never
		// re-scan the file, and a file that fails is deleted straight away.
		if ( empty( $state['validated'] ) ) {
			if ( ! MPVR_Media_Check::check_file( MPVR_Storage::part_path( $token ), $state['ext'] ) ) {
				MPVR_Storage::discard( $token );
				return self::fail( __( 'This file does not look like a video recording, so it was not accepted.', 'milepost-reviews' ), 415 );
			}
			$state['validated'] = 1;
			MPVR_Storage::put_state( $token, $state );
		}
		$p      = $req->get_json_params();
		$text   = mb_substr( sanitize_textarea_field( is_array( $p ) && isset( $p['text'] ) ? $p['text'] : '' ), 0, 20000 );
		$device = mb_substr( sanitize_text_field( is_array( $p ) && isset( $p['device'] ) ? $p['device'] : '' ), 0, 120 );

		$review = array(
			'name'    => $state['name'],
			'email'   => $state['email'],
			'seconds' => (int) $state['seconds'],
			'size'    => (int) $state['size'],
			'mime'    => $state['mime'],
			'device'  => $device,
			'consent' => 1,
			'text'    => $text,
			'storage' => 'local',
		);

		$keep_local = true;
		if ( 'drive' === $state['storage'] && empty( $state['drive_error'] ) ) {
			$pumped = MPVR_Drive::pump( $token, $state, true );
			if ( ! is_wp_error( $pumped ) && empty( $pumped['drive_file_id'] ) ) {
				return self::fail( __( 'Still saving your video. One moment…', 'milepost-reviews' ), 503, array( 'retry' => true ) );
			}
			$done = is_wp_error( $pumped ) ? $pumped : MPVR_Drive::finish( $pumped, $text, 'Browser: ' . $device . '.' );
			if ( ! is_wp_error( $done ) ) {
				$review['storage']        = 'drive';
				$review['drive_url']      = esc_url_raw( $done['url'] ?? '' );
				$review['drive_text_url'] = esc_url_raw( $done['textUrl'] ?? '' );
				$keep_local               = (bool) MPVR_Settings::get( 'drive_keep_local' );
			} else {
				$state['drive_tries'] = (int) ( $state['drive_tries'] ?? 0 ) + 1;
				MPVR_Storage::put_state( $token, $state );
				if ( $state['drive_tries'] < 3 ) {
					return self::fail( __( 'Still saving your video. One moment…', 'milepost-reviews' ), 503, array( 'retry' => true ) );
				}
			}
		}

		if ( $keep_local ) {
			$rel = MPVR_Storage::keep( $token, $state['ext'] );
			if ( ! $rel ) {
				return self::fail( __( 'The server could not save your video. Please try again.', 'milepost-reviews' ), 500, array( 'retry' => true ) );
			}
			$review['local_path'] = $rel;
		}

		$post_id = MPVR_Reviews::create( $review );
		MPVR_Storage::discard( $token );
		if ( is_wp_error( $post_id ) ) {
			return self::fail( __( 'Your video arrived, but the review could not be saved.', 'milepost-reviews' ), 500 );
		}
		MPVR_Notify::new_review( $post_id );
		MPVR_Notify::thank_reviewer( $post_id );

		/**
		 * Fires after a video review has been saved.
		 *
		 * @param int $post_id Review post ID.
		 */
		do_action( 'mpvr_review_saved', $post_id );

		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Visitor IP, only used (hashed) for the per-visitor hourly limit.
	 *
	 * @return string
	 */
	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
}
