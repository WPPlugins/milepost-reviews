=== Milepost – Guided Video Reviews & Testimonials ===
Contributors: tjessee
Tags: video reviews, testimonials, video testimonials, reviews, google drive
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Collect video testimonials with an on-screen question guide. Customers record on your page, and you get the video plus a written review.

== Description ==

A milepost is the marker on the trail where you stop and see how far you have come. Milepost Reviews gives your customers that moment: a few guided questions that help them look back on their journey with you, appreciate their progress, and share a story that inspires the next person.

Most people want to leave you a video testimonial. They just freeze when the camera turns on and do not know what to say.

Milepost Reviews fixes that. Add one shortcode to any page and your customers, clients or students can record a video review right in their browser, while your own questions appear on screen one at a time. They answer, click **Next Question**, and keep talking. One continuous video, no editing, no apps to install.

**What your reviewers get**

* Your questions shown one at a time while they record, plus a questions guide beside the recorder so they can see what is coming.
* A 3-2-1 countdown, a Pause / Resume button and a recording timer.
* A chance to watch it back and re-record before sending.
* An optional transcript: if you turn it on and the reviewer opts in, their spoken words are written down as they talk (on computers), so they can post the same review as a written review on Google, Facebook, Trustpilot or any site you choose, with one click.
* Uploads that survive bad connections. Videos are sent in small pieces, pick up where they left off, and stay saved on the reviewer's device until they arrive, even if the page is closed.
* Large, high-contrast text and buttons that are easy to read and use.

**What you get**

* A **Video Reviews** screen in your dashboard with every review: name, email, length, the written review and the video.
* An email the moment a review arrives, with the written review and a link to the video.
* Videos saved to **your website** (no setup) or to **your own Google Drive folder** (guided 10-minute setup, no Google Cloud project or API keys needed).
* Videos recorded as MP4 in Chrome, Edge and Safari (WebM in Firefox), at a size that uploads quickly.

**Make it yours**

* Write your own questions (up to 20) or record without questions.
* Add "Copy & Post" buttons for up to 6 review sites.
* Set your business name, permission wording, thank-you message and colors.
* Choose the longest recording time and turn features on or off.
* Optionally send reviewers a thank-you email.

**Privacy friendly**

Videos are stored in a private folder that is not publicly reachable, and only administrators can watch them. The plugin adds suggested text to your privacy policy and works with the WordPress personal data export and erase tools.

== Installation ==

1. Install and activate the plugin from **Plugins > Add New**.
2. Go to **Video Reviews > Settings** and write your questions.
3. Create a page, add a **Shortcode** block and paste `[milepost_reviews]`.
4. Publish the page and send the link to your customers.

To save videos to Google Drive instead of your website, open **Video Reviews > Settings > Storage** and follow the steps shown there.

== Frequently Asked Questions ==

= Do my reviewers need an account? =

No. Anyone with the page link can record and send a review. If you want only certain people to use it, protect the page with a password or your membership plugin.

= Which browsers work? =

Current versions of Chrome, Edge, Safari and Firefox on computers, iPhone, iPad and Android. Apps that open links inside themselves (like Facebook or Instagram) sometimes block the camera. Reviewers are told how to open the page in their browser if that happens.

= The camera will not turn on. What should I tell my reviewer? =

Usually another app is using the camera (Zoom, Teams, Skype), or the browser was told not to allow it. The recorder explains both cases on screen. Turning off video in the other app, or clicking the camera icon in the address bar and choosing Allow, fixes it.

= Where are videos stored? =

By default, in a private folder inside your website's uploads folder (wp-content/uploads/milepost-reviews/). Every video is encrypted (AES-256) as it arrives, before anything is written to disk, using a random key created for your site and kept in your database. Stored files never contain the visitor's original bytes, so they cannot hold code and cannot be watched even if someone reaches the folder. The sub-folder and file names are long and random, and on Apache and LiteSpeed servers an .htaccess rule also blocks direct access. The plugin tests whether your server blocks direct access to the folder and, if it does not (for example on Nginx), shows the exact rule to add, such as `location ^~ /wp-content/uploads/milepost-reviews/ { deny all; }`.

Watch and download videos from the Video Reviews screen, where they are decrypted for logged-in administrators. Files opened directly in your host's File Manager or by FTP are encrypted and will not play. If you choose Google Drive storage, videos arrive in your Drive as normal, playable files. The plugin needs PHP's OpenSSL extension, which almost every host includes.

= How big are the videos? =

About 10 MB per minute. A 5-minute review is roughly 50 MB.

= My host limits upload size. Will long videos fail? =

No. Videos are sent in 2 MB pieces, so the usual upload limits do not apply.

= Is the transcript accurate? =

It is a helpful first draft. Reviewers can edit it before posting. It is off by default, each reviewer chooses whether to use it, it uses the speech recognition built into the reviewer's browser, and it is turned off on phones, because there it can interfere with the video's sound.

= Can someone set up Google Drive for me? =

Yes. The plugin's author offers an optional done-for-you Google Drive setup for a one-time fee of $100. Use the "Request a Free Consult" button on the Storage settings tab, or visit https://watchmanadvisors.com/support/ to schedule a free consult call first. Saving videos to your host needs no setup at all.

= Does it work with page caching? =

Yes. The upload endpoints do not depend on login cookies or nonces in the page, so cached pages work.

== External services ==

This plugin can connect to services outside your website in the cases below. Nothing is sent to any of them unless noted.

**Google Apps Script and Google Drive (only if you choose "Save to your Google Drive" storage)**

When a site administrator turns on Google Drive storage, the website sends each submitted video, the reviewer's name and email address, the written review, the recording length and basic browser information to a Google Apps Script web app that the administrator creates in their own Google account. That script saves the video and a text file into the administrator's Google Drive folder. Data is sent from your web server only while a review is being submitted, and when an administrator clicks "Test Google Drive connection". The script code is generated by the plugin and shown on the Storage settings tab.

* Google Terms of Service: https://policies.google.com/terms
* Google Privacy Policy: https://policies.google.com/privacy
* Google Apps Script terms: https://developers.google.com/apps-script/terms

**Speech recognition built into the reviewer's browser (optional, off by default)**

This is off unless the site owner turns it on. Even then, each reviewer sees an unchecked box and must choose to turn it on before recording. Only then does the recorder use the Web Speech API built into the reviewer's browser. The plugin does not send audio anywhere itself. Some browsers, such as Google Chrome and Microsoft Edge, send the audio to their own speech service to turn it into text. Site owners control this in Video Reviews > Settings > Questions & Recording.

* Google Privacy Policy (Chrome): https://policies.google.com/privacy
* Microsoft Privacy Statement (Edge): https://privacy.microsoft.com/privacystatement
* Apple Privacy Policy (Safari): https://www.apple.com/legal/privacy/

**Links to the plugin author (Watchman Advisors)**

The settings screens include a "Join the Updates List" button, a "Request a Free Consult" button and support links that open pages on watchmanadvisors.com in a new tab, only when an administrator clicks them. The plugin does not send any data to Watchman Advisors.

* Watchman Advisors website: https://watchmanadvisors.com/

**Review sites you add**

The "Copy & Post" buttons open the review page links you enter (for example your Google or Trustpilot review page) in a new tab when the reviewer clicks them. Nothing is sent to those sites by the plugin.

== Screenshots ==

1. The recorder with the questions guide beside it.
2. Recording, with the current question and the Next Question button.
3. Watch it back, then send.
4. The written review with Copy & Post buttons.
5. The Video Reviews screen in the dashboard.
6. Settings: your own questions.
7. Settings: guided Google Drive setup.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
