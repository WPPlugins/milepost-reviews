<?php
/**
 * Recorder markup. Variables: $s (settings), $n (number of questions).
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="mpvr" id="mpvr">
	<div class="mpvr-layout">
		<?php if ( $n > 0 ) : ?>
		<aside class="mpvr-side" aria-label="<?php esc_attr_e( 'Your questions guide', 'milepost-reviews' ); ?>">
			<div class="mpvr-side-box">
				<div class="mpvr-side-title">
					<?php
					/* translators: %d: number of questions. */
					echo esc_html( sprintf( _n( 'Your %d Question Guide', 'Your %d Questions Guide', $n, 'milepost-reviews' ), $n ) );
					?>
				</div>
				<div class="mpvr-side-sub"><?php echo wp_kses( __( 'You will be asked each of these questions one at a time as you record. Click <strong>Next Question</strong> as you go. Skip any that do not apply to you.', 'milepost-reviews' ), array( 'strong' => array() ) ); ?></div>
				<ol class="mpvr-side-list" id="mpvr-side-list">
					<?php foreach ( $s['questions'] as $mpvr_i => $mpvr_q ) : ?>
					<li><span class="mpvr-qs-num"><?php echo esc_html( (string) ( $mpvr_i + 1 ) ); ?></span><span class="mpvr-qs-body"><span class="mpvr-qs-tag"></span><?php echo esc_html( $mpvr_q ); ?></span></li>
					<?php endforeach; ?>
				</ol>
			</div>
		</aside>
		<?php endif; ?>

		<div class="mpvr-card" id="mpvr-card">
			<div class="mpvr-stage" data-stage="start">
				<div class="mpvr-start-grid">
					<div>
						<h3 class="mpvr-title"><?php esc_html_e( 'Before You Start', 'milepost-reviews' ); ?></h3>
						<ul class="mpvr-tips">
							<li><?php esc_html_e( 'Find a quiet spot and face a window or a light, so your face is easy to see.', 'milepost-reviews' ); ?></li>
							<li><?php esc_html_e( 'Set your phone or laptop down at eye level. On a phone, turning it sideways looks best.', 'milepost-reviews' ); ?></li>
							<?php if ( $n > 0 ) : ?>
							<li>
								<?php
								/* translators: %d: number of questions. */
								echo wp_kses( sprintf( _n( 'You will answer <strong>%d short question</strong> in <strong>one continuous video</strong>.', 'You will answer <strong>%d short questions</strong> in <strong>one continuous video</strong>. Keep recording the whole time. When you finish an answer, just click <strong>Next Question</strong> and keep talking.', $n, 'milepost-reviews' ), $n ), array( 'strong' => array() ) );
								?>
							</li>
							<?php endif; ?>
							<li>
								<?php
								/* translators: %d: maximum minutes. */
								echo esc_html( sprintf( __( 'You have up to %d minutes, but most great reviews take 3 to 5. It does not need to be perfect. Just be yourself.', 'milepost-reviews' ), (int) $s['max_minutes'] ) );
								?>
							</li>
							<?php if ( $s['enable_transcript'] && $s['enable_written'] ) : ?>
							<li><?php esc_html_e( 'On a computer, you can choose to have your words written down as you talk, so you can also post them as a written review with one click.', 'milepost-reviews' ); ?></li>
							<?php endif; ?>
							<li><?php esc_html_e( 'You will get to watch it back and re-record before sending.', 'milepost-reviews' ); ?></li>
						</ul>
					</div>
					<div class="mpvr-start-cta">
						<div class="mpvr-cam-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="44" height="44"><path d="M3 7.5A2.5 2.5 0 0 1 5.5 5h8A2.5 2.5 0 0 1 16 7.5v1.3l4.2-2.4a.6.6 0 0 1 .9.5v10.2a.6.6 0 0 1-.9.5L16 15.2v1.3a2.5 2.5 0 0 1-2.5 2.5h-8A2.5 2.5 0 0 1 3 16.5z" fill="currentColor"/></svg></div>
						<button type="button" class="mpvr-btn mpvr-btn--primary mpvr-btn--lg" id="mpvr-cam-on"><?php esc_html_e( 'Turn On My Camera', 'milepost-reviews' ); ?></button>
						<div class="mpvr-small"><?php esc_html_e( 'Your browser will ask for permission to use your camera and microphone.', 'milepost-reviews' ); ?></div>
					</div>
				</div>
			</div>

			<div class="mpvr-stage" data-stage="cam" hidden>
				<div class="mpvr-cam-grid">
					<div class="mpvr-live-wrap">
						<div class="mpvr-live-holder"><video id="mpvr-live" class="mpvr-live" muted playsinline autoplay></video></div>
						<div class="mpvr-recbadge" id="mpvr-recbadge" hidden><span class="mpvr-dot" aria-hidden="true"></span><span id="mpvr-recword"><?php esc_html_e( 'Recording', 'milepost-reviews' ); ?></span>&nbsp;<span id="mpvr-time">0:00</span> / <span id="mpvr-maxtime">0:00</span></div>
						<div class="mpvr-countdown" id="mpvr-countdown" hidden aria-live="assertive"></div>
					</div>
					<div class="mpvr-controls">
						<button type="button" class="mpvr-btn mpvr-btn--primary mpvr-btn--lg" id="mpvr-start"><?php esc_html_e( '● Start Recording', 'milepost-reviews' ); ?></button>
						<button type="button" class="mpvr-btn mpvr-btn--primary mpvr-btn--lg" id="mpvr-stop" hidden><?php esc_html_e( '■ Stop Recording', 'milepost-reviews' ); ?></button>
						<button type="button" class="mpvr-btn mpvr-btn--ghost mpvr-btn--lg" id="mpvr-pause" hidden></button>
						<button type="button" class="mpvr-btn mpvr-btn--ghost" id="mpvr-cancel"><?php esc_html_e( 'Cancel', 'milepost-reviews' ); ?></button>
					</div>
					<?php if ( $s['enable_transcript'] && $s['enable_written'] ) : ?>
					<div class="mpvr-talk-opt" id="mpvr-talk-opt" hidden>
						<input type="checkbox" id="mpvr-talk-ok">
						<label for="mpvr-talk-ok"><?php echo wp_kses( __( '<strong>Optional:</strong> write down my words as I talk, so I can also post them as a written review. Your browser\'s speech service turns your voice into text, and some browsers (such as Chrome and Edge) send the audio to Google or Microsoft to do this.', 'milepost-reviews' ), array( 'strong' => array() ) ); ?></label>
					</div>
					<?php endif; ?>
					<div class="mpvr-livetext" id="mpvr-livetext" hidden><strong><?php esc_html_e( '✎ Writing down your words:', 'milepost-reviews' ); ?></strong> <span id="mpvr-livetext-words"></span></div>
					<?php if ( $n > 0 ) : ?>
					<div class="mpvr-prompt">
						<div class="mpvr-qnum" id="mpvr-qnum"></div>
						<div class="mpvr-q" id="mpvr-q" aria-live="polite"></div>
						<div class="mpvr-qnav">
							<button type="button" class="mpvr-qbtn" id="mpvr-qprev"><?php esc_html_e( '← Back', 'milepost-reviews' ); ?></button>
							<button type="button" class="mpvr-qbtn mpvr-qbtn--next" id="mpvr-qnext"></button>
						</div>
						<div class="mpvr-hint" id="mpvr-hint"><?php echo wp_kses( __( 'Click <strong>Start Recording</strong>, answer this question, then click <strong>Next Question</strong> and keep talking. There is no need to stop between questions. Click <strong>Stop Recording</strong> after your last answer.', 'milepost-reviews' ), array( 'strong' => array() ) ); ?></div>
					</div>
					<?php endif; ?>
				</div>
			</div>

			<div class="mpvr-stage" data-stage="review" hidden>
				<div class="mpvr-resume-note" id="mpvr-resume-note" role="status" hidden></div>
				<div class="mpvr-review-grid">
					<div>
						<h3 class="mpvr-title"><?php esc_html_e( 'Watch It Back', 'milepost-reviews' ); ?></h3>
						<video id="mpvr-playback" class="mpvr-playback" controls playsinline></video>
						<div class="mpvr-row"><button type="button" class="mpvr-btn mpvr-btn--ghost" id="mpvr-redo"><?php esc_html_e( '↺ Re-record', 'milepost-reviews' ); ?></button></div>
						<div class="mpvr-save-row" id="mpvr-save-row" hidden>
							<a class="mpvr-btn mpvr-btn--ghost" id="mpvr-save" download><?php esc_html_e( '⤓ Save a Copy of My Video', 'milepost-reviews' ); ?></a>
							<div class="mpvr-small"><?php esc_html_e( 'Sending not working? Save a copy and send it to us another way.', 'milepost-reviews' ); ?></div>
						</div>
					</div>
					<form class="mpvr-form" id="mpvr-form" novalidate>
						<h3 class="mpvr-title"><?php esc_html_e( 'Send Your Video', 'milepost-reviews' ); ?></h3>
						<div class="mpvr-field"><label for="mpvr-name"><?php esc_html_e( 'Your name', 'milepost-reviews' ); ?></label><input type="text" id="mpvr-name" autocomplete="name" required maxlength="80"></div>
						<div class="mpvr-field"><label for="mpvr-email"><?php esc_html_e( 'Your email', 'milepost-reviews' ); ?></label><input type="email" id="mpvr-email" autocomplete="email" required maxlength="120"></div>
						<div class="mpvr-hp" aria-hidden="true"><label for="mpvr-website"><?php esc_html_e( 'Website', 'milepost-reviews' ); ?></label><input type="text" id="mpvr-website" tabindex="-1" autocomplete="off"></div>
						<div class="mpvr-consent"><input type="checkbox" id="mpvr-consent" required><label for="mpvr-consent"><?php echo esc_html( MPVR_Settings::consent_text() ); ?></label></div>
						<div class="mpvr-formerr" id="mpvr-formerr" role="alert" hidden></div>
						<button type="submit" class="mpvr-btn mpvr-btn--primary mpvr-btn--lg mpvr-btn--block" id="mpvr-submit"><?php esc_html_e( 'Send My Video Review →', 'milepost-reviews' ); ?></button>
					</form>
				</div>
			</div>

			<div class="mpvr-stage" data-stage="upload" hidden>
				<h3 class="mpvr-title"><?php esc_html_e( 'Sending Your Video…', 'milepost-reviews' ); ?></h3>
				<div class="mpvr-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="mpvr-bar"><div class="mpvr-bar-fill" id="mpvr-bar-fill"></div></div>
				<div class="mpvr-pct" id="mpvr-pct"></div>
				<?php if ( $s['enable_written'] ) : ?>
				<div class="mpvr-while"><?php echo wp_kses( __( '✎ <strong>While you wait:</strong> your written review is just below. Write or edit it now, then use the buttons under it to share it. Changes you make before the upload finishes are sent with your video.', 'milepost-reviews' ), array( 'strong' => array() ) ); ?></div>
				<?php endif; ?>
				<div class="mpvr-small"><?php esc_html_e( 'Please keep this page open while your video sends. If your connection drops or you close the page, do not worry. Your video is saved on this device, and you can come back to this page later to finish sending it.', 'milepost-reviews' ); ?></div>
			</div>

			<div class="mpvr-stage mpvr-done" data-stage="done" hidden>
				<div class="mpvr-done-icon" aria-hidden="true">✔</div>
				<h3 class="mpvr-title"><?php esc_html_e( 'Thank You! Your Video Was Sent.', 'milepost-reviews' ); ?></h3>
				<p><?php echo esc_html( $s['done_message'] ); ?></p>
			</div>

			<?php if ( $s['enable_written'] ) : ?>
			<div class="mpvr-written" id="mpvr-written" hidden>
				<h3 class="mpvr-title"><?php esc_html_e( 'Your Written Review', 'milepost-reviews' ); ?></h3>
				<div class="mpvr-written-intro" id="mpvr-written-intro"></div>
				<label class="mpvr-sr" for="mpvr-text"><?php esc_html_e( 'Your written review', 'milepost-reviews' ); ?></label>
				<textarea id="mpvr-text" rows="9" placeholder="<?php esc_attr_e( 'Type your written review here', 'milepost-reviews' ); ?>"></textarea>
				<?php if ( $s['enable_ai_tip'] ) : ?>
				<div class="mpvr-ai-note"><?php echo wp_kses( __( '<strong>Tip:</strong> Want it polished without editing it yourself? Copy your text into your favorite AI tool and ask it to "fix the grammar and punctuation without changing my words or meaning." Then paste the result back here.', 'milepost-reviews' ), array( 'strong' => array() ) ); ?></div>
				<?php endif; ?>
				<div class="mpvr-copy-row">
					<?php foreach ( $s['review_sites'] as $mpvr_site ) : ?>
						<?php /* translators: %s: review site name, such as Google. */ $mpvr_label = sprintf( __( 'Copy & Post on %s ↗', 'milepost-reviews' ), $mpvr_site['label'] ); ?>
					<button type="button" class="mpvr-btn mpvr-btn--primary mpvr-copy" data-url="<?php echo esc_url( $mpvr_site['url'] ); ?>" data-name="<?php echo esc_attr( $mpvr_site['label'] ); ?>"><?php echo esc_html( $mpvr_label ); ?></button>
					<?php endforeach; ?>
					<button type="button" class="mpvr-btn mpvr-btn--ghost mpvr-copy" data-url="" data-name=""><?php esc_html_e( 'Copy Text', 'milepost-reviews' ); ?></button>
				</div>
				<div class="mpvr-copy-status" id="mpvr-copy-status" role="status"></div>
			</div>
			<?php endif; ?>

			<div class="mpvr-error" id="mpvr-error" role="alert" hidden>
				<div class="mpvr-error-label"><?php esc_html_e( 'We hit a snag:', 'milepost-reviews' ); ?></div>
				<div class="mpvr-error-msg" id="mpvr-error-msg"></div>
				<button type="button" class="mpvr-btn mpvr-btn--ghost" id="mpvr-error-retry"><?php esc_html_e( 'Try Again', 'milepost-reviews' ); ?></button>
			</div>
		</div>
	</div>
</div>
