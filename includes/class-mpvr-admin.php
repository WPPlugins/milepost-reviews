<?php
/**
 * Settings screens.
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin pages.
 */
class MPVR_Admin {

	const SLUG = 'mpvr-settings';

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_mpvr_test_drive', array( __CLASS__, 'test_drive' ) );
		add_action( 'admin_notices', array( __CLASS__, 'access_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MPVR_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the Settings page under the Video Reviews menu.
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . MPVR_Reviews::POST_TYPE,
			__( 'Video Review Settings', 'milepost-reviews' ),
			__( 'Settings', 'milepost-reviews' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'milepost-reviews' ) . '</a>' );
		return $links;
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		$url = admin_url( 'edit.php?post_type=' . MPVR_Reviews::POST_TYPE . '&page=' . self::SLUG );
		return $tab ? add_query_arg( 'tab', $tab, $url ) : $url;
	}

	/**
	 * Admin CSS and JS, only on our screens.
	 */
	public static function assets() {
		$screen = get_current_screen();
		if ( ! $screen || MPVR_Reviews::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'mpvr-admin', MPVR_URL . 'assets/css/admin.css', array(), MPVR_VERSION );
		wp_enqueue_script( 'mpvr-admin', MPVR_URL . 'assets/js/admin.js', array( 'wp-color-picker' ), MPVR_VERSION, true );
		wp_localize_script(
			'mpvr-admin',
			'mpvrAdmin',
			array(
				'copied' => __( 'Copied!', 'milepost-reviews' ),
				'label'  => __( 'Site name (for example Google)', 'milepost-reviews' ),
				'url'    => __( 'Review page link', 'milepost-reviews' ),
				'remove' => __( 'Remove', 'milepost-reviews' ),
			)
		);
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'start'         => __( 'Getting Started', 'milepost-reviews' ),
			'questions'     => __( 'Questions & Recording', 'milepost-reviews' ),
			'written'       => __( 'Written Reviews', 'milepost-reviews' ),
			'appearance'    => __( 'Text & Colors', 'milepost-reviews' ),
			'storage'       => __( 'Storage', 'milepost-reviews' ),
			'notifications' => __( 'Email Alerts', 'milepost-reviews' ),
			'advanced'      => __( 'Advanced', 'milepost-reviews' ),
		);
	}

	/**
	 * Render the settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'start'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab selection only.
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'start';
		}
		$s   = MPVR_Settings::all();
		$opt = MPVR_Settings::OPTION;
		echo '<div class="wrap mpvr-admin"><h1>' . esc_html__( 'Milepost Reviews', 'milepost-reviews' ) . '</h1>';
		settings_errors();
		self::drive_notice();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $key ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		if ( 'start' === $tab ) {
			self::tab_start();
			echo '</div>';
			return;
		}

		echo '<form method="post" action="options.php">';
		settings_fields( 'mpvr_settings_group' );
		echo '<input type="hidden" name="' . esc_attr( $opt ) . '[_tab]" value="' . esc_attr( $tab ) . '">';
		echo '<table class="form-table" role="presentation">';
		call_user_func( array( __CLASS__, 'tab_' . $tab ), $s, $opt );
		echo '</table>';
		submit_button();
		echo '</form>';
		if ( 'storage' === $tab ) {
			self::drive_guide( $s );
		}
		echo '</div>';
	}

	/**
	 * Result of the Drive connection test.
	 */
	private static function drive_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display of a result message only.
		$r = isset( $_GET['mpvr_drive'] ) ? sanitize_key( wp_unslash( $_GET['mpvr_drive'] ) ) : '';
		if ( 'ok' === $r ) {
			$folder = get_transient( 'mpvr_drive_test_msg' );
			/* translators: %s: Google Drive folder name. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( '✔ Connected! Videos will be saved to your Google Drive folder "%s".', 'milepost-reviews' ), (string) $folder ) ) . '</p></div>';
		} elseif ( 'fail' === $r ) {
			$msg = get_transient( 'mpvr_drive_test_msg' );
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Connection failed:', 'milepost-reviews' ) . '</strong> ' . esc_html( (string) $msg ) . '</p></div>';
		}
	}

	/**
	 * Row helper: checkbox.
	 *
	 * @param string $opt   Option name.
	 * @param string $key   Key.
	 * @param mixed  $value Current value.
	 * @param string $label Label.
	 */
	private static function checkbox( $opt, $key, $value, $label ) {
		echo '<label><input type="checkbox" name="' . esc_attr( $opt . '[' . $key . ']' ) . '" value="1"' . checked( 1, (int) $value, false ) . '> ' . esc_html( $label ) . '</label>';
	}

	/**
	 * Getting started tab.
	 */
	private static function tab_start() {
		$count = wp_count_posts( MPVR_Reviews::POST_TYPE );
		?>
		<div class="mpvr-card-admin">
			<h2><?php esc_html_e( '1. Add the recorder to a page', 'milepost-reviews' ); ?></h2>
			<p><?php esc_html_e( 'Copy this shortcode and paste it into any page or post (use a Shortcode block in the block editor):', 'milepost-reviews' ); ?></p>
			<p><code class="mpvr-code" id="mpvr-sc">[milepost_reviews]</code> <button type="button" class="button mpvr-copy-btn" data-target="mpvr-sc"><?php esc_html_e( 'Copy', 'milepost-reviews' ); ?></button></p>
			<p class="description"><?php esc_html_e( 'Add your own heading and a short thank-you message above it on the page. The shortcode shows the questions guide, the recorder and the written review box.', 'milepost-reviews' ); ?></p>
		</div>
		<div class="mpvr-card-admin">
			<h2><?php esc_html_e( '2. Make it yours', 'milepost-reviews' ); ?></h2>
			<ul class="mpvr-list">
				<li><a href="<?php echo esc_url( self::url( 'questions' ) ); ?>"><?php esc_html_e( 'Write your own questions', 'milepost-reviews' ); ?></a></li>
				<li><a href="<?php echo esc_url( self::url( 'written' ) ); ?>"><?php esc_html_e( 'Add your review site links (Google, Trustpilot, Facebook and more)', 'milepost-reviews' ); ?></a></li>
				<li><a href="<?php echo esc_url( self::url( 'appearance' ) ); ?>"><?php esc_html_e( 'Set your business name, permission wording and colors', 'milepost-reviews' ); ?></a></li>
				<li><a href="<?php echo esc_url( self::url( 'storage' ) ); ?>"><?php esc_html_e( 'Choose where videos are saved (your host or your Google Drive)', 'milepost-reviews' ); ?></a></li>
				<li><a href="<?php echo esc_url( self::url( 'notifications' ) ); ?>"><?php esc_html_e( 'Choose who gets an email for each new review', 'milepost-reviews' ); ?></a></li>
			</ul>
		</div>
		<div class="mpvr-card-admin">
			<h2><?php esc_html_e( '3. See your reviews', 'milepost-reviews' ); ?></h2>
			<p>
				<?php
				/* translators: %d: number of reviews. */
				echo esc_html( sprintf( _n( 'You have %d review so far.', 'You have %d reviews so far.', (int) $count->publish, 'milepost-reviews' ), (int) $count->publish ) );
				?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . MPVR_Reviews::POST_TYPE ) ); ?>"><?php esc_html_e( 'View all reviews', 'milepost-reviews' ); ?></a>
			</p>
		</div>
		<div class="mpvr-card-admin mpvr-updates">
			<h2><?php esc_html_e( 'Get updates and new tools', 'milepost-reviews' ); ?></h2>
			<p><?php esc_html_e( 'Want to hear about new features for Milepost Reviews, plus future plugins that make running your business online easier and more profitable? Join the updates list.', 'milepost-reviews' ); ?></p>
			<p><a class="button button-primary" href="https://watchmanadvisors.com/milepost-reviews/" target="_blank" rel="noopener"><?php esc_html_e( 'Join the Updates List', 'milepost-reviews' ); ?></a> <span class="mpvr-small-note"><?php esc_html_e( 'No spam. Unsubscribe anytime.', 'milepost-reviews' ); ?></span></p>
			<p><?php esc_html_e( 'Need help or have an idea?', 'milepost-reviews' ); ?> <a href="https://watchmanadvisors.com/support/" target="_blank" rel="noopener"><?php esc_html_e( 'Contact support', 'milepost-reviews' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Questions tab.
	 *
	 * @param array  $s   Settings.
	 * @param string $opt Option name.
	 */
	private static function tab_questions( $s, $opt ) {
		?>
		<tr><th scope="row"><label for="mpvr-questions"><?php esc_html_e( 'Questions', 'milepost-reviews' ); ?></label></th><td>
			<textarea id="mpvr-questions" class="large-text" rows="10" name="<?php echo esc_attr( $opt ); ?>[questions]"><?php echo esc_textarea( implode( "\n", $s['questions'] ) ); ?></textarea>
			<p class="description"><?php esc_html_e( 'One question per line, in the order you want them asked (up to 20). Leave empty to record without questions.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<tr><th scope="row"><label for="mpvr-max"><?php esc_html_e( 'Longest recording', 'milepost-reviews' ); ?></label></th><td>
			<input id="mpvr-max" type="number" min="1" max="30" class="small-text" name="<?php echo esc_attr( $opt ); ?>[max_minutes]" value="<?php echo esc_attr( (string) $s['max_minutes'] ); ?>"> <?php esc_html_e( 'minutes', 'milepost-reviews' ); ?>
			<p class="description"><?php esc_html_e( 'Recording stops automatically at this length. Paused time does not count.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Features', 'milepost-reviews' ); ?></th><td>
			<?php self::checkbox( $opt, 'enable_pause', $s['enable_pause'], __( 'Show a Pause / Resume button while recording', 'milepost-reviews' ) ); ?><br>
			<?php self::checkbox( $opt, 'enable_transcript', $s['enable_transcript'], __( 'Offer reviewers the option to have their words written down while they record (computers only, off by default)', 'milepost-reviews' ) ); ?>
			<p class="description"><?php esc_html_e( 'When turned on, each reviewer sees an unchecked box and decides for themselves. It uses the speech recognition built into the reviewer\'s browser. In Chrome and Edge, the browser sends the audio to its own speech service. It is never used on phones, because it can interrupt the video\'s sound there.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<?php
	}

	/**
	 * Written reviews tab.
	 *
	 * @param array  $s   Settings.
	 * @param string $opt Option name.
	 */
	private static function tab_written( $s, $opt ) {
		$sites = $s['review_sites'];
		if ( empty( $sites ) ) {
			$sites = array(
				array(
					'label' => '',
					'url'   => '',
				),
			);
		}
		?>
		<tr><th scope="row"><?php esc_html_e( 'Written review box', 'milepost-reviews' ); ?></th><td>
			<?php self::checkbox( $opt, 'enable_written', $s['enable_written'], __( 'After recording, show an editable written review (filled in from the transcript) with copy buttons', 'milepost-reviews' ) ); ?><br>
			<?php self::checkbox( $opt, 'enable_ai_tip', $s['enable_ai_tip'], __( 'Show a tip about polishing the text with an AI tool', 'milepost-reviews' ) ); ?>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Your review sites', 'milepost-reviews' ); ?></th><td>
			<p class="description" style="margin-bottom:10px"><?php esc_html_e( 'Each site gets a "Copy & Post" button that copies the written review and opens your review page there. Add up to 6.', 'milepost-reviews' ); ?></p>
			<div id="mpvr-sites" data-name="<?php echo esc_attr( $opt ); ?>[review_sites]">
				<?php foreach ( $sites as $i => $site ) : ?>
				<div class="mpvr-site-row">
					<input type="text" placeholder="<?php esc_attr_e( 'Site name (for example Google)', 'milepost-reviews' ); ?>" name="<?php echo esc_attr( $opt . '[review_sites][' . $i . '][label]' ); ?>" value="<?php echo esc_attr( $site['label'] ); ?>">
					<input type="url" class="regular-text" placeholder="<?php esc_attr_e( 'Review page link', 'milepost-reviews' ); ?>" name="<?php echo esc_attr( $opt . '[review_sites][' . $i . '][url]' ); ?>" value="<?php echo esc_attr( $site['url'] ); ?>">
					<button type="button" class="button mpvr-remove-site"><?php esc_html_e( 'Remove', 'milepost-reviews' ); ?></button>
				</div>
				<?php endforeach; ?>
			</div>
			<p><button type="button" class="button" id="mpvr-add-site"><?php esc_html_e( '+ Add a review site', 'milepost-reviews' ); ?></button></p>
			<p class="description"><?php esc_html_e( 'Tip: for Google, search for your business, click "Write a review", and copy that page\'s link.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<?php
	}

	/**
	 * Text and colors tab.
	 *
	 * @param array  $s   Settings.
	 * @param string $opt Option name.
	 */
	private static function tab_appearance( $s, $opt ) {
		?>
		<tr><th scope="row"><label for="mpvr-biz"><?php esc_html_e( 'Business name', 'milepost-reviews' ); ?></label></th><td>
			<input id="mpvr-biz" type="text" class="regular-text" name="<?php echo esc_attr( $opt ); ?>[business_name]" value="<?php echo esc_attr( $s['business_name'] ); ?>">
		</td></tr>
		<tr><th scope="row"><label for="mpvr-consent-text"><?php esc_html_e( 'Permission wording', 'milepost-reviews' ); ?></label></th><td>
			<textarea id="mpvr-consent-text" class="large-text" rows="3" name="<?php echo esc_attr( $opt ); ?>[consent_text]" placeholder="<?php echo esc_attr( MPVR_Settings::consent_text() ); ?>"><?php echo esc_textarea( $s['consent_text'] ); ?></textarea>
			<p class="description"><?php esc_html_e( 'The checkbox people must tick before sending. Leave empty to use the wording shown.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<tr><th scope="row"><label for="mpvr-done"><?php esc_html_e( 'Thank-you message', 'milepost-reviews' ); ?></label></th><td>
			<textarea id="mpvr-done" class="large-text" rows="3" name="<?php echo esc_attr( $opt ); ?>[done_message]"><?php echo esc_textarea( $s['done_message'] ); ?></textarea>
			<p class="description"><?php esc_html_e( 'Shown after the video is sent.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Colors', 'milepost-reviews' ); ?></th><td class="mpvr-colors">
			<p><label><?php esc_html_e( 'Buttons', 'milepost-reviews' ); ?><br><input type="text" class="mpvr-color" name="<?php echo esc_attr( $opt ); ?>[color_primary]" value="<?php echo esc_attr( $s['color_primary'] ); ?>" data-default-color="#e05b4b"></label></p>
			<p><label><?php esc_html_e( 'Dark panels', 'milepost-reviews' ); ?><br><input type="text" class="mpvr-color" name="<?php echo esc_attr( $opt ); ?>[color_dark]" value="<?php echo esc_attr( $s['color_dark'] ); ?>" data-default-color="#101c2b"></label></p>
			<p><label><?php esc_html_e( 'Highlights', 'milepost-reviews' ); ?><br><input type="text" class="mpvr-color" name="<?php echo esc_attr( $opt ); ?>[color_accent]" value="<?php echo esc_attr( $s['color_accent'] ); ?>" data-default-color="#c9a54c"></label></p>
			<p class="description"><?php esc_html_e( 'Buttons use white text and dark panels use white text, so pick colors dark enough for white text to be easy to read.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<?php
	}

	/**
	 * Storage tab.
	 *
	 * @param array  $s   Settings.
	 * @param string $opt Option name.
	 */
	private static function tab_storage( $s, $opt ) {
		$folder = self::host_folder();
		$list   = admin_url( 'edit.php?post_type=' . MPVR_Reviews::POST_TYPE );
		$kses   = array(
			'strong' => array(),
			'code'   => array(),
			'a'      => array( 'href' => array() ),
		);
		?>
		<tr><th scope="row"><?php esc_html_e( 'Save videos to', 'milepost-reviews' ); ?></th><td>
			<label class="mpvr-choice"><input type="radio" name="<?php echo esc_attr( $opt ); ?>[storage]" value="local" <?php checked( 'local', $s['storage'] ); ?>> <strong><?php esc_html_e( 'Save to your Host', 'milepost-reviews' ); ?></strong></label>
			<div class="mpvr-choice-info">
				<p><?php esc_html_e( 'No setup needed. Each video is uploaded and stored in a private folder on your web hosting server (the same server this WordPress site runs on). It uses your hosting disk space: about 10 MB per minute of video.', 'milepost-reviews' ); ?></p>
				<p>
					<?php
					/* translators: %s: link to the Video Reviews list. */
					echo wp_kses( sprintf( __( '<strong>To watch or download a video:</strong> go to <a href="%s">Video Reviews &gt; All Reviews</a>, then click <strong>Download video</strong> under the person\'s name (or open the review to watch it).', 'milepost-reviews' ), esc_url( $list ) ), $kses );
					?>
				</p>
				<p>
					<?php
					/* translators: %s: folder path on the server. */
					echo wp_kses( sprintf( __( '<strong>Folder on your server:</strong> <code>%s</code>', 'milepost-reviews' ), esc_html( $folder ) ), $kses );
					?>
				</p>
				<p class="description"><?php esc_html_e( 'For privacy, every video is encrypted as it is saved, and the folder is blocked from the public web. Files in this folder (for example in your host\'s File Manager or FTP) are encrypted and will not play. Always watch or download videos from the Video Reviews screen, where only logged-in administrators can open them.', 'milepost-reviews' ); ?></p>
				<?php if ( ! MPVR_Crypto::available() ) : ?>
					<div class="mpvr-warn-box"><p><strong>&#9888; <?php esc_html_e( 'Action needed: your server is missing PHP\'s OpenSSL extension, which this plugin needs to store videos securely. Visitors cannot send videos until your host turns it on.', 'milepost-reviews' ); ?></strong></p></div>
				<?php endif; ?>
				<?php self::access_check_box(); ?>
			</div>
			<label class="mpvr-choice"><input type="radio" name="<?php echo esc_attr( $opt ); ?>[storage]" value="drive" <?php checked( 'drive', $s['storage'] ); ?>> <strong><?php esc_html_e( 'Save to your Google Drive', 'milepost-reviews' ); ?></strong></label>
			<div class="mpvr-choice-info">
				<p><?php esc_html_e( 'Each video is sent to a folder you choose in your own Google Drive, with a text file of the written review beside it. Uses your Google storage instead of your hosting space. Takes about 10 minutes to set up.', 'milepost-reviews' ); ?></p>
				<p class="mpvr-note-box">
					<?php
					echo wp_kses( __( '<strong>To use Google Drive, fill in the two fields below.</strong> The <a href="#mpvr-drive-guide">Connect your Google Drive</a> steps at the bottom of this page show you exactly where to get each one.', 'milepost-reviews' ), $kses );
					?>
				</p>
			</div>
		</td></tr>
		<tr><th scope="row"><label for="mpvr-folder"><?php esc_html_e( 'Google Drive folder', 'milepost-reviews' ); ?></label></th><td>
			<input id="mpvr-folder" type="text" class="large-text" name="<?php echo esc_attr( $opt ); ?>[drive_folder_id]" value="<?php echo esc_attr( $s['drive_folder_id'] ); ?>" placeholder="https://drive.google.com/drive/folders/...">
			<p class="description"><?php echo wp_kses( __( '<strong>How to get it:</strong> open drive.google.com, create or open the folder you want your videos in, then copy the web address from your browser\'s address bar (it contains <code>/folders/</code>) and paste it here. Then click <strong>Save Changes</strong>, which adds your folder to the script in step 2 below.', 'milepost-reviews' ), $kses ); ?></p>
		</td></tr>
		<tr><th scope="row"><label for="mpvr-drive-url"><?php esc_html_e( 'Web app URL', 'milepost-reviews' ); ?></label></th><td>
			<input id="mpvr-drive-url" type="url" class="large-text" name="<?php echo esc_attr( $opt ); ?>[drive_url]" value="<?php echo esc_attr( $s['drive_url'] ); ?>" placeholder="https://script.google.com/macros/s/.../exec">
			<p class="description"><?php echo wp_kses( __( '<strong>How to get it:</strong> follow <a href="#mpvr-drive-guide">steps 1 to 5 below</a>. At step 5, after you click Deploy, Google shows a <strong>Web app URL</strong> starting with <code>https://script.google.com/macros/s/</code> and ending in <code>/exec</code>. Copy it and paste it here.', 'milepost-reviews' ), $kses ); ?></p>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Backup copy', 'milepost-reviews' ); ?></th><td>
			<?php self::checkbox( $opt, 'drive_keep_local', $s['drive_keep_local'], __( 'When using Google Drive, also keep a copy of each video on your host', 'milepost-reviews' ) ); ?>
			<p class="description"><?php esc_html_e( 'If Google Drive is ever unreachable, the video is saved on your host instead, so no review is lost.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<?php
	}

	/**
	 * Where videos saved on the host live, shown relative to the WordPress folder.
	 *
	 * @return string
	 */
	private static function host_folder() {
		$dir  = wp_normalize_path( trailingslashit( MPVR_Storage::video_dir() ) );
		$root = wp_normalize_path( ABSPATH );
		if ( 0 === strpos( $dir, $root ) ) {
			/* translators: %s: folder path inside the WordPress folder. */
			return sprintf( __( '(your WordPress folder, often public_html)/%s', 'milepost-reviews' ), substr( $dir, strlen( $root ) ) );
		}
		return $dir;
	}

	/**
	 * Show whether the server blocks direct access to the private folder.
	 */
	private static function access_check_box() {
		$status = MPVR_Storage::direct_access_status();
		if ( 'blocked' === $status ) {
			echo '<p class="mpvr-note-box"><strong>&#10004; ' . esc_html__( 'Checked: your server blocks direct access to this folder.', 'milepost-reviews' ) . '</strong></p>';
			return;
		}
		if ( 'open' !== $status ) {
			return;
		}
		$up   = wp_upload_dir( null, false );
		$path = trailingslashit( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ) ) . 'milepost-reviews/';
		?>
		<div class="mpvr-warn-box">
			<p><strong>&#9888; <?php esc_html_e( 'Action needed: your server does not block direct access to the video folder.', 'milepost-reviews' ); ?></strong></p>
			<p><?php esc_html_e( 'This usually means your site runs on Nginx, which ignores the protection file this plugin adds. Videos are encrypted and their file names are long and random, but for full protection do one of these:', 'milepost-reviews' ); ?></p>
			<ol>
				<li><?php esc_html_e( 'Ask your host to add this rule to your Nginx site settings:', 'milepost-reviews' ); ?><br><code>location ^~ <?php echo esc_html( $path ); ?> { deny all; }</code></li>
				<li><?php esc_html_e( 'Or choose "Save to your Google Drive" below, so videos are not stored on this server.', 'milepost-reviews' ); ?></li>
			</ol>
		</div>
		<?php
	}

	/**
	 * Warn on the plugin's screens if local videos are not protected.
	 */
	public static function access_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || MPVR_Reviews::POST_TYPE !== $screen->post_type || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( 'local' !== MPVR_Settings::get( 'storage' ) || 'open' !== MPVR_Storage::direct_access_status() ) {
			return;
		}
		$url = admin_url( 'edit.php?post_type=' . MPVR_Reviews::POST_TYPE . '&page=mpvr-settings&tab=storage' );
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Milepost Reviews: your server does not block direct access to the video folder.', 'milepost-reviews' ) . '</strong> <a href="' . esc_url( $url ) . '">' . esc_html__( 'See how to fix it', 'milepost-reviews' ) . '</a></p></div>';
	}

	/**
	 * Offer of free setup help from the plugin author.
	 */
	private static function help_box() {
		?>
		<div class="mpvr-help-box">
			<p><strong><?php esc_html_e( 'Want it done for you?', 'milepost-reviews' ); ?></strong></p>
			<p><?php esc_html_e( 'Trent Jessee, the creator of Milepost Reviews, can set up Google Drive storage for you. Reach out to schedule a free consult call to see if it is a good fit. The done-for-you setup is a one-time fee of $100.', 'milepost-reviews' ); ?></p>
			<p><a class="button button-primary" href="https://watchmanadvisors.com/milepost-reviews/#gvrp-setup" target="_blank" rel="noopener"><?php esc_html_e( 'Request a Free Consult', 'milepost-reviews' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Step-by-step Google Drive guide with the ready-to-paste script.
	 *
	 * @param array $s Settings.
	 */
	private static function drive_guide( $s ) {
		?>
		<div class="mpvr-card-admin mpvr-guide" id="mpvr-drive-guide">
			<h2><?php esc_html_e( 'Connect your Google Drive', 'milepost-reviews' ); ?></h2>
			<?php self::help_box(); ?>
			<?php if ( '' === $s['drive_folder_id'] ) : ?>
			<p class="mpvr-warn"><?php esc_html_e( 'First paste your Google Drive folder link above and click Save Changes. The script below then fills in your folder automatically.', 'milepost-reviews' ); ?></p>
			<?php endif; ?>
			<ol class="mpvr-steps">
				<li>
				<?php
				echo wp_kses(
					__( 'Sign in to the Google account that owns your folder, go to <a href="https://script.google.com/" target="_blank" rel="noopener">script.google.com</a> and click <strong>New project</strong>. Name it "Video Reviews Bridge".', 'milepost-reviews' ),
					array(
						'a'      => array(
							'href'   => array(),
							'target' => array(),
							'rel'    => array(),
						),
						'strong' => array(),
					)
				);
				?>
					</li>
				<li><?php echo wp_kses( __( 'Delete the sample code, then copy the code below and paste it in. Press <strong>Ctrl+S</strong> (or <strong>Cmd+S</strong>) to save.', 'milepost-reviews' ), array( 'strong' => array() ) ); ?>
					<textarea class="mpvr-script" id="mpvr-script" rows="12" readonly><?php echo esc_textarea( MPVR_Drive::script_code() ); ?></textarea>
					<p><button type="button" class="button button-primary mpvr-copy-btn" data-target="mpvr-script"><?php esc_html_e( 'Copy the code', 'milepost-reviews' ); ?></button> <span class="description"><?php esc_html_e( 'It contains a private key unique to your site. Do not share it.', 'milepost-reviews' ); ?></span></p>
				</li>
				<li><?php echo wp_kses( __( 'In the left panel, click <strong>+</strong> next to <strong>Services</strong>, choose <strong>Drive API</strong> and click <strong>Add</strong>.', 'milepost-reviews' ), array( 'strong' => array() ) ); ?></li>
				<li><?php echo wp_kses( __( 'Choose <strong>testSetup</strong> in the menu at the top and click <strong>Run</strong>. Approve the permissions. If Google says the app is not verified, click <strong>Advanced</strong>, then <strong>Go to</strong> your project. This is normal for your own script.', 'milepost-reviews' ), array( 'strong' => array() ) ); ?></li>
				<li>
				<?php
				echo wp_kses(
					__( 'Click <strong>Deploy &gt; New deployment</strong>, click the gear icon and choose <strong>Web app</strong>. Set <em>Execute as</em> to <strong>Me</strong> and <em>Who has access</em> to <strong>Anyone</strong>. Click <strong>Deploy</strong> and copy the <strong>Web app URL</strong>.', 'milepost-reviews' ),
					array(
						'strong' => array(),
						'em'     => array(),
					)
				);
				?>
					</li>
				<li><?php esc_html_e( 'Paste that URL into the Web app URL field above, choose "Save to your Google Drive", and click Save Changes. Then test the connection:', 'milepost-reviews' ); ?>
					<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mpvr_test_drive' ), 'mpvr_test_drive' ) ); ?>"><?php esc_html_e( 'Test Google Drive connection', 'milepost-reviews' ); ?></a></p>
				</li>
			</ol>
			<p class="description"><?php esc_html_e( 'If you ever change the script, use Deploy > Manage deployments, click the pencil icon, choose New version and Deploy. That keeps the same web app URL.', 'milepost-reviews' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Notifications tab.
	 *
	 * @param array  $s   Settings.
	 * @param string $opt Option name.
	 */
	private static function tab_notifications( $s, $opt ) {
		?>
		<tr><th scope="row"><?php esc_html_e( 'New review email', 'milepost-reviews' ); ?></th><td>
			<?php self::checkbox( $opt, 'notify_enabled', $s['notify_enabled'], __( 'Email me when someone sends a review', 'milepost-reviews' ) ); ?>
		</td></tr>
		<tr><th scope="row"><label for="mpvr-emails"><?php esc_html_e( 'Send it to', 'milepost-reviews' ); ?></label></th><td>
			<input id="mpvr-emails" type="text" class="large-text" name="<?php echo esc_attr( $opt ); ?>[notify_emails]" value="<?php echo esc_attr( $s['notify_emails'] ); ?>">
			<p class="description"><?php esc_html_e( 'Separate several addresses with commas. The email includes the reviewer\'s details, their written review and links to the video.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Thank the reviewer', 'milepost-reviews' ); ?></th><td>
			<?php self::checkbox( $opt, 'reviewer_email', $s['reviewer_email'], __( 'Send the reviewer a thank-you email using your thank-you message', 'milepost-reviews' ) ); ?>
		</td></tr>
		<?php
	}

	/**
	 * Advanced tab.
	 *
	 * @param array  $s   Settings.
	 * @param string $opt Option name.
	 */
	private static function tab_advanced( $s, $opt ) {
		?>
		<tr><th scope="row"><label for="mpvr-rl"><?php esc_html_e( 'Spam protection', 'milepost-reviews' ); ?></label></th><td>
			<input id="mpvr-rl" type="number" min="1" max="1000" class="small-text" name="<?php echo esc_attr( $opt ); ?>[rate_limit_hour]" value="<?php echo esc_attr( (string) $s['rate_limit_hour'] ); ?>"> <?php esc_html_e( 'uploads per hour for the whole site', 'milepost-reviews' ); ?><br>
			<input type="number" min="1" max="100" class="small-text" name="<?php echo esc_attr( $opt ); ?>[rate_limit_ip_hour]" value="<?php echo esc_attr( (string) $s['rate_limit_ip_hour'] ); ?>"> <?php esc_html_e( 'uploads per hour from one visitor', 'milepost-reviews' ); ?>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e( 'When deleting the plugin', 'milepost-reviews' ); ?></th><td>
			<?php self::checkbox( $opt, 'delete_on_uninstall', $s['delete_on_uninstall'], __( 'Also delete all reviews, videos saved on your host, and settings', 'milepost-reviews' ) ); ?>
			<p class="description"><?php esc_html_e( 'Videos in your Google Drive are never deleted by the plugin.', 'milepost-reviews' ); ?></p>
		</td></tr>
		<?php
	}

	/**
	 * "Test Google Drive connection" button handler.
	 */
	public static function test_drive() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'milepost-reviews' ), 403 );
		}
		check_admin_referer( 'mpvr_test_drive' );
		$r = MPVR_Drive::ping();
		if ( is_wp_error( $r ) ) {
			set_transient( 'mpvr_drive_test_msg', $r->get_error_message(), 120 );
			$status = 'fail';
		} else {
			set_transient( 'mpvr_drive_test_msg', sanitize_text_field( $r['folder'] ?? '' ), 120 );
			$status = 'ok';
		}
		wp_safe_redirect( add_query_arg( 'mpvr_drive', $status, self::url( 'storage' ) ) );
		exit;
	}
}
