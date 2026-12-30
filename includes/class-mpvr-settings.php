<?php
/**
 * Settings storage, defaults and sanitizing.
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds all plugin settings in one option.
 */
class MPVR_Settings {

	const OPTION = 'mpvr_settings';

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Default values for every setting.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'business_name'       => get_bloginfo( 'name' ),
			'questions'           => array(
				__( 'Introduce yourself. What were you struggling with before you started working with us, and what made you decide to get help?', 'milepost-reviews' ),
				__( 'What are the top 3 to 5 most valuable results or lessons you have experienced so far?', 'milepost-reviews' ),
				__( 'What made working with us different from other options you tried?', 'milepost-reviews' ),
				__( 'What specific changes have you seen in your business or life since we started?', 'milepost-reviews' ),
				__( 'If you have numbers to share, what results have you achieved so far?', 'milepost-reviews' ),
				__( 'What would you say to someone who is on the fence about working with us?', 'milepost-reviews' ),
			),
			'max_minutes'         => 10,
			'enable_pause'        => 1,
			'enable_transcript'   => 0,
			'enable_written'      => 1,
			'enable_ai_tip'       => 1,
			'review_sites'        => array(),
			'consent_text'        => '',
			'done_message'        => __( 'Your video review is on its way. Thank you for taking the time to share your story!', 'milepost-reviews' ),
			'color_primary'       => '#e05b4b',
			'color_dark'          => '#101c2b',
			'color_accent'        => '#c9a54c',
			'storage'             => 'local',
			'drive_folder_id'     => '',
			'drive_url'           => '',
			'drive_keep_local'    => 0,
			'notify_enabled'      => 1,
			'notify_emails'       => get_option( 'admin_email' ),
			'reviewer_email'      => 0,
			'rate_limit_hour'     => 20,
			'rate_limit_ip_hour'  => 5,
			'delete_on_uninstall' => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Consent wording, with a sensible default that uses the business name.
	 *
	 * @return string
	 */
	public static function consent_text() {
		$text = trim( (string) self::get( 'consent_text' ) );
		if ( '' !== $text ) {
			return $text;
		}
		/* translators: %s: business name. */
		return sprintf( __( 'I give %s permission to share my video and written review publicly, including on its website and social media.', 'milepost-reviews' ), self::get( 'business_name' ) );
	}

	/**
	 * Shared secret used to talk to the Google Drive bridge script.
	 *
	 * @return string
	 */
	public static function ensure_secret() {
		$secret = get_option( 'mpvr_drive_secret' );
		if ( ! $secret ) {
			$secret = wp_generate_password( 40, false, false );
			update_option( 'mpvr_drive_secret', $secret, false );
		}
		return $secret;
	}

	/**
	 * Register the option with the Settings API.
	 */
	public static function register() {
		register_setting(
			'mpvr_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize submitted settings. Only the fields of the tab being saved are
	 * present, so we start from the current values.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$out = self::all();
		if ( ! is_array( $input ) ) {
			return $out;
		}
		$tab = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';
		if ( '' === $tab ) {
			// A full settings array (for example when WordPress runs this filter a second time on first save):
			// validate every field again.
			return self::clean_all( $input, $out );
		}

		if ( 'questions' === $tab ) {
			$lines = isset( $input['questions'] ) ? preg_split( '/\r\n|\r|\n/', (string) $input['questions'] ) : array();
			$qs    = array();
			foreach ( $lines as $line ) {
				$line = sanitize_text_field( $line );
				if ( '' !== $line ) {
					$qs[] = $line;
				}
			}
			$out['questions']         = array_slice( $qs, 0, 20 );
			$out['max_minutes']       = max( 1, min( 30, absint( $input['max_minutes'] ?? 10 ) ) );
			$out['enable_pause']      = empty( $input['enable_pause'] ) ? 0 : 1;
			$out['enable_transcript'] = empty( $input['enable_transcript'] ) ? 0 : 1;
		}

		if ( 'written' === $tab ) {
			$out['enable_written'] = empty( $input['enable_written'] ) ? 0 : 1;
			$out['enable_ai_tip']  = empty( $input['enable_ai_tip'] ) ? 0 : 1;
			$sites                 = array();
			if ( isset( $input['review_sites'] ) && is_array( $input['review_sites'] ) ) {
				foreach ( $input['review_sites'] as $row ) {
					$label = sanitize_text_field( $row['label'] ?? '' );
					$url   = esc_url_raw( trim( (string) ( $row['url'] ?? '' ) ) );
					if ( '' !== $label && '' !== $url ) {
						$sites[] = array(
							'label' => $label,
							'url'   => $url,
						);
					}
				}
			}
			$out['review_sites'] = array_slice( $sites, 0, 6 );
		}

		if ( 'appearance' === $tab ) {
			$out['business_name'] = sanitize_text_field( $input['business_name'] ?? '' );
			$out['consent_text']  = sanitize_textarea_field( $input['consent_text'] ?? '' );
			$out['done_message']  = sanitize_textarea_field( $input['done_message'] ?? '' );
			foreach ( array( 'color_primary', 'color_dark', 'color_accent' ) as $c ) {
				$hex = sanitize_hex_color( $input[ $c ] ?? '' );
				if ( $hex ) {
					$out[ $c ] = $hex;
				}
			}
		}

		if ( 'storage' === $tab ) {
			$out['storage']          = ( isset( $input['storage'] ) && 'drive' === $input['storage'] ) ? 'drive' : 'local';
			$out['drive_folder_id']  = self::parse_folder_id( $input['drive_folder_id'] ?? '' );
			$url                     = esc_url_raw( trim( (string) ( $input['drive_url'] ?? '' ) ) );
			$out['drive_url']        = ( '' === $url || 0 === strpos( $url, 'https://script.google.com/' ) ) ? $url : '';
			$out['drive_keep_local'] = empty( $input['drive_keep_local'] ) ? 0 : 1;
			if ( 'drive' === $out['storage'] && ( '' === $out['drive_folder_id'] || '' === $out['drive_url'] ) ) {
				add_settings_error( self::OPTION, 'mpvr_drive_incomplete', __( 'Google Drive needs both a folder and a web app URL. Videos will be saved on this site until both are filled in.', 'milepost-reviews' ), 'warning' );
			}
		}

		if ( 'notifications' === $tab ) {
			$out['notify_enabled'] = empty( $input['notify_enabled'] ) ? 0 : 1;
			$emails                = array();
			foreach ( explode( ',', (string) ( $input['notify_emails'] ?? '' ) ) as $e ) {
				$e = sanitize_email( trim( $e ) );
				if ( is_email( $e ) ) {
					$emails[] = $e;
				}
			}
			$out['notify_emails']  = implode( ', ', array_slice( $emails, 0, 10 ) );
			$out['reviewer_email'] = empty( $input['reviewer_email'] ) ? 0 : 1;
		}

		if ( 'advanced' === $tab ) {
			$out['rate_limit_hour']     = max( 1, min( 1000, absint( $input['rate_limit_hour'] ?? 20 ) ) );
			$out['rate_limit_ip_hour']  = max( 1, min( 100, absint( $input['rate_limit_ip_hour'] ?? 5 ) ) );
			$out['delete_on_uninstall'] = empty( $input['delete_on_uninstall'] ) ? 0 : 1;
		}

		return $out;
	}

	/**
	 * Validate settings imported from the earlier build, field by field.
	 *
	 * @param mixed $input Values to check.
	 * @return array
	 */
	public static function sanitize_imported( $input ) {
		return self::clean_all( (array) $input, self::defaults() );
	}

	/**
	 * Validate a complete settings array, field by field.
	 *
	 * @param array $input Values to check.
	 * @param array $out   Current values, used for anything missing or invalid.
	 * @return array
	 */
	private static function clean_all( $input, $out ) {
		$checkboxes = array( 'enable_pause', 'enable_transcript', 'enable_written', 'enable_ai_tip', 'drive_keep_local', 'notify_enabled', 'reviewer_email', 'delete_on_uninstall' );
		foreach ( $checkboxes as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			}
		}
		if ( isset( $input['questions'] ) && is_array( $input['questions'] ) ) {
			$out['questions'] = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $input['questions'] ) ) ) ), 0, 20 );
		}
		if ( isset( $input['review_sites'] ) && is_array( $input['review_sites'] ) ) {
			$sites = array();
			foreach ( $input['review_sites'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$label = sanitize_text_field( (string) ( $row['label'] ?? '' ) );
				$url   = esc_url_raw( trim( (string) ( $row['url'] ?? '' ) ) );
				if ( '' !== $label && '' !== $url ) {
					$sites[] = array(
						'label' => $label,
						'url'   => $url,
					);
				}
			}
			$out['review_sites'] = array_slice( $sites, 0, 6 );
		}
		foreach ( array( 'business_name' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}
		foreach ( array( 'consent_text', 'done_message', 'notify_emails' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = sanitize_textarea_field( (string) $input[ $key ] );
			}
		}
		foreach ( array( 'color_primary', 'color_dark', 'color_accent' ) as $key ) {
			$hex = isset( $input[ $key ] ) ? sanitize_hex_color( (string) $input[ $key ] ) : '';
			if ( $hex ) {
				$out[ $key ] = $hex;
			}
		}
		if ( isset( $input['storage'] ) ) {
			$out['storage'] = 'drive' === $input['storage'] ? 'drive' : 'local';
		}
		if ( isset( $input['drive_folder_id'] ) ) {
			$out['drive_folder_id'] = self::parse_folder_id( (string) $input['drive_folder_id'] );
		}
		if ( isset( $input['drive_url'] ) ) {
			$url              = esc_url_raw( trim( (string) $input['drive_url'] ) );
			$out['drive_url'] = ( '' === $url || 0 === strpos( $url, 'https://script.google.com/' ) ) ? $url : '';
		}
		$ranges = array(
			'max_minutes'        => array( 1, 30 ),
			'rate_limit_hour'    => array( 1, 1000 ),
			'rate_limit_ip_hour' => array( 1, 100 ),
		);
		foreach ( $ranges as $key => $range ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = max( $range[0], min( $range[1], absint( $input[ $key ] ) ) );
			}
		}
		return $out;
	}

	/**
	 * Accept either a folder ID or a full Google Drive folder link.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function parse_folder_id( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '#/folders/([A-Za-z0-9_-]{10,})#', $value, $m ) ) {
			return $m[1];
		}
		return preg_match( '/^[A-Za-z0-9_-]{10,}$/', $value ) ? $value : '';
	}

	/**
	 * Is Google Drive storage fully set up?
	 *
	 * @return bool
	 */
	public static function drive_ready() {
		$s = self::all();
		return 'drive' === $s['storage'] && '' !== $s['drive_folder_id'] && '' !== $s['drive_url'];
	}
}
