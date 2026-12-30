<?php
/**
 * The [milepost_reviews] shortcode.
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the recorder.
 */
class MPVR_Shortcode {

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_shortcode( 'milepost_reviews', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Register (not load) front-end files. They load only where the shortcode is used.
	 */
	public static function register_assets() {
		wp_register_style( 'mpvr-recorder', MPVR_URL . 'assets/css/recorder.css', array(), MPVR_VERSION );
		wp_register_script( 'mpvr-recorder', MPVR_URL . 'assets/js/recorder.js', array(), MPVR_VERSION, true );
	}

	/**
	 * Data and text passed to the recorder script.
	 *
	 * @return array
	 */
	private static function config() {
		$s = MPVR_Settings::all();
		return array(
			'rest'       => esc_url_raw( rest_url( MPVR_Rest::NS . '/uploads' ) ),
			'questions'  => array_values( $s['questions'] ),
			'maxSeconds' => (int) $s['max_minutes'] * 60,
			'pause'      => (bool) $s['enable_pause'],
			'transcript' => (bool) $s['enable_transcript'],
			'written'    => (bool) $s['enable_written'],
			'storeKey'   => 'mpvr-' . md5( home_url() ),
			'i18n'       => array(
				/* translators: 1: current question number, 2: total questions. */
				'questionOf'     => __( 'Question %1$d of %2$d', 'milepost-reviews' ),
				/* translators: 1: next question number, 2: total questions. */
				'next'           => __( 'Next Question (%1$d of %2$d) →', 'milepost-reviews' ),
				'last'           => __( 'Last question. Click Stop Recording when done.', 'milepost-reviews' ),
				'now'            => __( 'Now:', 'milepost-reviews' ),
				'done'           => __( 'Done:', 'milepost-reviews' ),
				'recording'      => __( 'Recording', 'milepost-reviews' ),
				'paused'         => __( 'Paused', 'milepost-reviews' ),
				'pause'          => __( '❚❚ Pause', 'milepost-reviews' ),
				'resume'         => __( '● Resume Recording', 'milepost-reviews' ),
				'hintRecording'  => __( 'Keep talking. Click Next Question whenever you finish an answer. Click Pause anytime you need a moment.', 'milepost-reviews' ),
				'hintPaused'     => __( 'Recording is paused. Take your time to gather your thoughts. Click Resume Recording when you are ready, and your video will continue as one seamless recording.', 'milepost-reviews' ),
				'liveEmpty'      => __( 'Start talking and your words will appear here.', 'milepost-reviews' ),
				'noSupport'      => __( 'Your browser cannot record video here. Please open this page in Chrome, Safari, Edge or Firefox. If you opened it from Facebook or Instagram, use the menu to open it in your browser.', 'milepost-reviews' ),
				'camBlocked'     => __( 'Camera or microphone access was blocked. Click the camera icon in your browser\'s address bar, choose Allow, then click Try Again.', 'milepost-reviews' ),
				'camMissing'     => __( 'We could not find a camera or microphone on this device.', 'milepost-reviews' ),
				'camBusy'        => __( 'Your camera is being used by another app, like Zoom, Teams or Skype. Turn off your video in that app (or close it), then click Try Again.', 'milepost-reviews' ),
				'camOther'       => __( 'We could not turn on your camera. Close any other app using it, then click Try Again.', 'milepost-reviews' ),
				'noRecorder'     => __( 'Recording is not supported in this browser. Please try Chrome, Safari, Edge or Firefox.', 'milepost-reviews' ),
				'needName'       => __( 'Please enter your name.', 'milepost-reviews' ),
				'needEmail'      => __( 'Please enter a valid email address.', 'milepost-reviews' ),
				'needConsent'    => __( 'Please check the permission box so your review can be shared.', 'milepost-reviews' ),
				'emptyVideo'     => __( 'Your recording is empty. Please re-record.', 'milepost-reviews' ),
				'starting'       => __( 'Starting your upload', 'milepost-reviews' ),
				'sending'        => __( 'Sending', 'milepost-reviews' ),
				/* translators: %d: percent uploaded. */
				'uploaded'       => __( '%d%% uploaded', 'milepost-reviews' ),
				/* translators: %d: minutes. */
				'minutesLeft'    => __( 'About %d minutes left', 'milepost-reviews' ),
				'underMinute'    => __( 'Less than a minute left', 'milepost-reviews' ),
				'almost'         => __( 'Almost done', 'milepost-reviews' ),
				'finishing'      => __( 'Finishing up', 'milepost-reviews' ),
				'netDrop'        => __( 'Your internet connection dropped.', 'milepost-reviews' ),
				'stillSaved'     => __( 'Your video is still saved on this device. Check your connection and click Send My Video Review again. It will pick up where it left off, even if you come back later.', 'milepost-reviews' ),
				'welcomeToken'   => __( 'Welcome back! Your video review did not finish sending, but it is still saved on this device. Check the box below and click Send My Video Review to pick up where it left off.', 'milepost-reviews' ),
				'welcomeSaved'   => __( 'Welcome back! Your recorded video review is still saved on this device. Fill in your details and click Send My Video Review whenever you are ready.', 'milepost-reviews' ),
				'introOk'        => __( 'We wrote down what you said in your video. Fix any words, trim it or add to it, then copy it to post as a written review too.', 'milepost-reviews' ),
				'introMissed'    => __( 'We could not catch your words this time. Type your review here instead. It only takes a few sentences.', 'milepost-reviews' ),
				'introFailed'    => __( 'Your browser could not write down your words this time. Type your review here instead. It only takes a few sentences.', 'milepost-reviews' ),
				'introMobile'    => __( 'On a phone, your words are not written down automatically. Type your review here, or tap the microphone on your keyboard and speak it.', 'milepost-reviews' ),
				'introNoSupport' => __( 'This browser cannot write down your words automatically (that works in Chrome, Edge and Safari). Type your review here instead.', 'milepost-reviews' ),
				'introOff'       => __( 'Write a few sentences about your experience, then copy it to post as a written review too.', 'milepost-reviews' ),
				'copyEmpty'      => __( 'Your written review is empty. Type a few sentences first.', 'milepost-reviews' ),
				/* translators: %s: review site name, such as Google. */
				'copiedTo'       => __( '✔ Copied! In the %s tab that just opened, choose your stars, then paste your review into the box (Cmd+V on a Mac, Ctrl+V on Windows, or press and hold on a phone).', 'milepost-reviews' ),
				'copied'         => __( '✔ Copied! You can paste it anywhere now.', 'milepost-reviews' ),
				'fileName'       => __( 'My Video Review', 'milepost-reviews' ),
				'uploadFailed'   => __( 'The upload stopped.', 'milepost-reviews' ),
			),
		);
	}

	/**
	 * Load the front-end files with the site owner's colors and settings.
	 */
	private static function enqueue() {
		if ( ! wp_style_is( 'mpvr-recorder', 'registered' ) ) {
			self::register_assets();
		}
		$s = MPVR_Settings::all();
		wp_enqueue_style( 'mpvr-recorder' );
		wp_add_inline_style(
			'mpvr-recorder',
			sprintf(
				'.mpvr{--mpvr-primary:%1$s;--mpvr-dark:%2$s;--mpvr-accent:%3$s;}',
				esc_attr( $s['color_primary'] ),
				esc_attr( $s['color_dark'] ),
				esc_attr( $s['color_accent'] )
			)
		);
		wp_enqueue_script( 'mpvr-recorder' );
		wp_add_inline_script( 'mpvr-recorder', 'window.mpvrConfig = ' . wp_json_encode( self::config() ) . ';', 'before' );
	}

	/**
	 * Shortcode output.
	 *
	 * @return string
	 */
	public static function render() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		self::enqueue();
		$s = MPVR_Settings::all();
		$n = count( $s['questions'] );
		ob_start();
		include MPVR_DIR . 'includes/view-recorder.php';
		return (string) ob_get_clean();
	}
}
