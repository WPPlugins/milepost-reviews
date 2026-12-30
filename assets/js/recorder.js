/**
 * Milepost Reviews: front-end recorder.
 *
 * Records one continuous video while showing the site owner's questions,
 * optionally writes down the speaker's words, keeps the recording on the
 * device (IndexedDB) until it is safely sent, and uploads it in resumable
 * pieces to the site's REST API.
 */
( function () {
	'use strict';

	var root = document.getElementById( 'mpvr' );
	var cfg = window.mpvrConfig;
	if ( ! root || ! cfg ) {
		return;
	}
	var T = cfg.i18n || {};
	var prompts = cfg.questions || [];
	var MAX = Math.max( 60, Number( cfg.maxSeconds ) || 600 );
	var KEEP_DAYS = 6;
	var CHUNK = 2097152;

	function $( id ) {
		return document.getElementById( id );
	}
	function on( id, ev, fn ) {
		var el = $( id );
		if ( el ) {
			el.addEventListener( ev, fn );
		}
	}
	function setText( id, text ) {
		var el = $( id );
		if ( el ) {
			el.textContent = text;
		}
	}
	function show( id, visible ) {
		var el = $( id );
		if ( el ) {
			el.hidden = ! visible;
		}
	}
	function fill( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( str || '' ).replace( /%(?:(\d+)\$)?[sd]/g, function ( m, pos ) {
			var v = pos ? args[ Number( pos ) - 1 ] : args[ i++ ];
			return v === undefined ? '' : String( v );
		} ).replace( /%%/g, '%' );
	}
	function fmt( n ) {
		return Math.floor( n / 60 ) + ':' + ( '0' + ( n % 60 ) ).slice( -2 );
	}

	var stream = null;
	var recorder = null;
	var parts = [];
	var blob = null;
	var mime = '';
	var qi = 0;
	var secs = 0;
	var timer = null;
	var busy = false;
	var paused = false;
	var meta = null;
	var HINT0 = $( 'mpvr-hint' ) ? $( 'mpvr-hint' ).innerHTML : '';

	/* ---------- Saved on this device (IndexedDB) ---------- */
	var DB = null;
	function db() {
		if ( DB ) {
			return DB;
		}
		DB = new Promise( function ( res ) {
			try {
				var r = indexedDB.open( cfg.storeKey || 'mpvr', 1 );
				r.onupgradeneeded = function () {
					r.result.createObjectStore( 'kv' );
				};
				r.onsuccess = function () {
					res( r.result );
				};
				r.onerror = function () {
					res( null );
				};
			} catch ( e ) {
				res( null );
			}
		} );
		return DB;
	}
	function dbDo( mode, fn ) {
		return db().then( function ( d ) {
			if ( ! d ) {
				return null;
			}
			return new Promise( function ( res ) {
				try {
					var tx = d.transaction( 'kv', mode );
					var out = fn( tx.objectStore( 'kv' ) );
					tx.oncomplete = function () {
						res( out ? out.result : null );
					};
					tx.onerror = function () {
						res( null );
					};
					tx.onabort = function () {
						res( null );
					};
				} catch ( e ) {
					res( null );
				}
			} );
		} );
	}
	function saveKV( key, val ) {
		return dbDo( 'readwrite', function ( st ) {
			st.put( val, key );
		} );
	}
	function loadKV( key ) {
		return dbDo( 'readonly', function ( st ) {
			return st.get( key );
		} );
	}
	function clearSaved() {
		return dbDo( 'readwrite', function ( st ) {
			st.delete( 'blob' );
			st.delete( 'meta' );
		} );
	}
	function saveMeta() {
		if ( meta ) {
			saveKV( 'meta', meta );
		}
	}

	/* ---------- Writing down the speaker's words ---------- */
	var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
	var mobile = /Android|iPhone|iPad|iPod/i.test( navigator.userAgent ) || ( navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1 );
	var canTalk = !! ( cfg.transcript && SR && ! mobile );
	var talk = null;
	var listening = false;
	var finals = [];
	var interim = '';
	var textEdited = false;
	var talkFailed = '';
	var textBox = $( 'mpvr-text' );

	function tidy( t ) {
		t = String( t || '' ).trim();
		if ( ! t ) {
			return '';
		}
		t = t.charAt( 0 ).toUpperCase() + t.slice( 1 );
		if ( ! /[.!?]$/.test( t ) ) {
			t += '.';
		}
		return t;
	}
	function transcript() {
		var t = finals.join( ' ' );
		if ( interim ) {
			t += ' ' + tidy( interim );
		}
		return t.replace( / *\n\n */g, '\n\n' ).replace( /\n{3,}/g, '\n\n' ).replace( /\bi\b/g, 'I' ).replace( / {2,}/g, ' ' ).trim();
	}
	function showLive() {
		var t = transcript().replace( /\n+/g, ' ' );
		setText( 'mpvr-livetext-words', t ? ( t.length > 160 ? '…' + t.slice( t.length - 160 ) : t ) : T.liveEmpty );
		if ( ! listening && ! textEdited && textBox ) {
			textBox.value = transcript();
			saveText();
		}
	}
	function talkChosen() {
		var box = $( 'mpvr-talk-ok' );
		return !! ( canTalk && box && box.checked );
	}
	function listenOn() {
		if ( ! talkChosen() || talkFailed ) {
			return;
		}
		listening = true;
		try {
			talk = new SR();
			talk.continuous = true;
			talk.interimResults = true;
			talk.lang = document.documentElement.lang || navigator.language || 'en-US';
			talk.onresult = function ( ev ) {
				interim = '';
				for ( var i = ev.resultIndex; i < ev.results.length; i++ ) {
					var r = ev.results[ i ];
					if ( r.isFinal ) {
						var f = tidy( r[ 0 ].transcript );
						if ( f ) {
							finals.push( f );
						}
					} else {
						interim += r[ 0 ].transcript;
					}
				}
				showLive();
			};
			talk.onerror = function ( ev ) {
				var er = ev ? ev.error : '';
				if ( er === 'no-speech' || er === 'aborted' ) {
					return;
				}
				talkFailed = er || 'error';
				listening = false;
				show( 'mpvr-livetext', false );
			};
			talk.onend = function () {
				if ( listening ) {
					try {
						talk.start();
					} catch ( e ) {}
				}
			};
			talk.start();
			if ( ! finals.length ) {
				setText( 'mpvr-livetext-words', T.liveEmpty );
			}
			show( 'mpvr-livetext', true );
		} catch ( e ) {
			canTalk = false;
			listening = false;
		}
	}
	function stopListening() {
		listening = false;
		show( 'mpvr-livetext', false );
		if ( talk ) {
			try {
				talk.stop();
			} catch ( e ) {}
		}
	}
	function deviceInfo() {
		var ua = navigator.userAgent;
		var br = 'Unknown browser';
		if ( /Edg\//.test( ua ) ) {
			br = 'Edge';
		} else if ( /Firefox\//.test( ua ) ) {
			br = 'Firefox';
		} else if ( /OPR\//.test( ua ) ) {
			br = 'Opera';
		} else if ( /Chrome\//.test( ua ) ) {
			br = navigator.brave ? 'Brave' : 'Chrome';
		} else if ( /Safari\//.test( ua ) ) {
			br = 'Safari';
		}
		var os = /iPhone|iPad|iPod/.test( ua ) ? 'iPhone/iPad' : ( /Android/.test( ua ) ? 'Android' : ( /Mac/.test( ua ) ? 'Mac' : ( /Windows/.test( ua ) ? 'Windows' : 'other device' ) ) );
		var tr = ! cfg.transcript ? 'auto-transcript off' : ( canTalk && ! talkChosen() ? 'auto-transcript not chosen' : canTalk ? ( talkFailed ? 'auto-transcript failed (' + talkFailed + ')' : 'auto-transcript on' ) : 'auto-transcript not available' );
		return br + ' on ' + os + ', ' + tr;
	}
	function saveText() {
		if ( meta && textBox ) {
			meta.text = textBox.value;
			saveMeta();
		}
	}
	function setIntro() {
		if ( ! textBox ) {
			return;
		}
		var has = !! textBox.value.trim();
		var msg;
		if ( ! cfg.transcript || ( canTalk && ! talkChosen() ) ) {
			msg = T.introOff;
		} else if ( canTalk && talkFailed && ! has ) {
			msg = T.introFailed;
		} else if ( canTalk ) {
			msg = has ? T.introOk : T.introMissed;
		} else if ( mobile ) {
			msg = T.introMobile;
		} else {
			msg = T.introNoSupport;
		}
		setText( 'mpvr-written-intro', msg );
	}

	/* ---------- Copy & Post buttons ---------- */
	function copyText() {
		var t = textBox ? textBox.value.trim() : '';
		if ( ! t ) {
			return false;
		}
		textBox.focus();
		textBox.select();
		try {
			document.execCommand( 'copy' );
		} catch ( e ) {}
		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( t ).catch( function () {} );
		}
		return true;
	}
	Array.prototype.forEach.call( root.querySelectorAll( '.mpvr-copy' ), function ( btn ) {
		btn.addEventListener( 'click', function () {
			if ( ! copyText() ) {
				setText( 'mpvr-copy-status', T.copyEmpty );
				return;
			}
			var url = btn.getAttribute( 'data-url' );
			if ( url ) {
				window.open( url, '_blank', 'noopener' );
				setText( 'mpvr-copy-status', fill( T.copiedTo, btn.getAttribute( 'data-name' ) ) );
			} else {
				setText( 'mpvr-copy-status', T.copied );
			}
		} );
	} );
	if ( textBox ) {
		textBox.addEventListener( 'input', function () {
			textEdited = true;
			saveText();
			setText( 'mpvr-copy-status', '' );
		} );
	}

	/* ---------- Screens ---------- */
	function showSaveLink() {
		var a = $( 'mpvr-save' );
		if ( ! blob || ! a ) {
			return;
		}
		a.href = URL.createObjectURL( blob );
		a.setAttribute( 'download', T.fileName + '.' + ( blob.type === 'video/mp4' ? 'mp4' : 'webm' ) );
		show( 'mpvr-save-row', true );
	}
	function stage( name ) {
		show( 'mpvr-written', cfg.written && ( name === 'review' || name === 'upload' || name === 'done' ) );
		if ( name !== 'review' ) {
			show( 'mpvr-resume-note', false );
		}
		if ( name !== 'cam' ) {
			syncSide( false );
		}
		Array.prototype.forEach.call( root.querySelectorAll( '.mpvr-stage' ), function ( s ) {
			s.hidden = s.getAttribute( 'data-stage' ) !== name;
		} );
		show( 'mpvr-error', false );
	}
	function fail( msg ) {
		stopCam();
		Array.prototype.forEach.call( root.querySelectorAll( '.mpvr-stage' ), function ( s ) {
			s.hidden = true;
		} );
		setText( 'mpvr-error-msg', msg );
		show( 'mpvr-error', true );
		busy = false;
	}

	var side = $( 'mpvr-side-list' );
	function syncSide( active ) {
		if ( ! side ) {
			return;
		}
		Array.prototype.forEach.call( side.children, function ( li, i ) {
			var cur = active && i === qi;
			var done = active && i < qi;
			li.className = cur ? 'is-current' : ( done ? 'is-done' : '' );
			if ( cur ) {
				li.setAttribute( 'aria-current', 'step' );
				side.scrollTop = Math.max( 0, li.offsetTop - side.offsetTop - 40 );
			} else {
				li.removeAttribute( 'aria-current' );
			}
			var tag = li.querySelector( '.mpvr-qs-tag' );
			if ( tag ) {
				tag.textContent = cur ? T.now + ' ' : ( done ? T.done + ' ' : '' );
			}
		} );
	}
	function showQ() {
		if ( ! prompts.length ) {
			return;
		}
		var last = qi === prompts.length - 1;
		setText( 'mpvr-qnum', fill( T.questionOf, qi + 1, prompts.length ) );
		setText( 'mpvr-q', prompts[ qi ] );
		$( 'mpvr-qprev' ).disabled = qi === 0;
		$( 'mpvr-qnext' ).disabled = last;
		setText( 'mpvr-qnext', last ? T.last : fill( T.next, qi + 2, prompts.length ) );
		syncSide( true );
	}
	setText( 'mpvr-maxtime', fmt( MAX ) );

	/* ---------- Camera and recording ---------- */
	function pickType() {
		var list = [ 'video/mp4;codecs=avc1,mp4a', 'video/mp4;codecs=avc1.42E01E,mp4a.40.2', 'video/mp4;codecs=avc1,opus', 'video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm' ];
		if ( ! window.MediaRecorder || ! MediaRecorder.isTypeSupported ) {
			return '';
		}
		for ( var i = 0; i < list.length; i++ ) {
			if ( MediaRecorder.isTypeSupported( list[ i ] ) ) {
				return list[ i ];
			}
		}
		return '';
	}
	function stopCam() {
		if ( stream ) {
			stream.getTracks().forEach( function ( t ) {
				t.stop();
			} );
			stream = null;
		}
		clearInterval( timer );
	}

	on( 'mpvr-cam-on', 'click', function () {
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia || ! window.MediaRecorder ) {
			fail( T.noSupport );
			return;
		}
		navigator.mediaDevices.getUserMedia( {
			video: { width: { ideal: 1280 }, height: { ideal: 720 }, facingMode: 'user' },
			audio: { echoCancellation: true, noiseSuppression: true }
		} ).then( function ( s ) {
			stream = s;
			var live = $( 'mpvr-live' );
			live.srcObject = s;
			var p = live.play();
			if ( p && p.catch ) {
				p.catch( function () {} );
			}
			qi = 0;
			show( 'mpvr-start', true );
			show( 'mpvr-stop', false );
			show( 'mpvr-recbadge', false );
			show( 'mpvr-pause', false );
			if ( $( 'mpvr-hint' ) ) {
				$( 'mpvr-hint' ).hidden = false;
				$( 'mpvr-hint' ).innerHTML = HINT0;
			}
			show( 'mpvr-talk-opt', canTalk );
			stage( 'cam' );
			showQ();
			root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} ).catch( function ( err ) {
			var en = err ? err.name : '';
			if ( en === 'NotAllowedError' || en === 'SecurityError' ) {
				fail( T.camBlocked );
			} else if ( en === 'NotFoundError' || en === 'OverconstrainedError' ) {
				fail( T.camMissing );
			} else if ( en === 'NotReadableError' || en === 'TrackStartError' || en === 'AbortError' ) {
				fail( T.camBusy );
			} else {
				fail( T.camOther );
			}
		} );
	} );

	on( 'mpvr-qprev', 'click', function () {
		if ( qi > 0 ) {
			qi -= 1;
			showQ();
		}
	} );
	on( 'mpvr-qnext', 'click', function () {
		if ( qi < prompts.length - 1 ) {
			if ( listening || paused ) {
				finals.push( '\n\n' );
			}
			qi += 1;
			showQ();
		}
	} );

	on( 'mpvr-start', 'click', function () {
		if ( ! stream ) {
			return;
		}
		show( 'mpvr-start', false );
		show( 'mpvr-talk-opt', false );
		setText( 'mpvr-hint', T.hintRecording );
		var n = 3;
		var cd = $( 'mpvr-countdown' );
		cd.textContent = n;
		cd.hidden = false;
		var t = setInterval( function () {
			n -= 1;
			if ( n > 0 ) {
				cd.textContent = n;
				return;
			}
			clearInterval( t );
			cd.hidden = true;
			begin();
		}, 1000 );
	} );

	function begin() {
		var type = pickType();
		var opts = { videoBitsPerSecond: 1200000, audioBitsPerSecond: 96000 };
		if ( type ) {
			opts.mimeType = type;
		}
		parts = [];
		try {
			recorder = new MediaRecorder( stream, opts );
		} catch ( e ) {
			try {
				recorder = new MediaRecorder( stream );
			} catch ( e2 ) {
				fail( T.noRecorder );
				return;
			}
		}
		mime = recorder.mimeType || type || 'video/webm';
		recorder.ondataavailable = function ( e ) {
			if ( e.data && e.data.size ) {
				parts.push( e.data );
			}
		};
		recorder.onstop = function () {
			clearInterval( timer );
			blob = new Blob( parts, { type: mime.split( ';' )[ 0 ] } );
			stopListening();
			paused = false;
			show( 'mpvr-pause', false );
			if ( textBox ) {
				textBox.value = transcript();
			}
			setText( 'mpvr-copy-status', '' );
			setIntro();
			stopCam();
			var pb = $( 'mpvr-playback' );
			if ( pb.src ) {
				URL.revokeObjectURL( pb.src );
			}
			pb.src = URL.createObjectURL( blob );
			show( 'mpvr-formerr', false );
			show( 'mpvr-save-row', false );
			meta = { secs: secs, size: blob.size, t: Date.now(), token: '', name: '', email: '', text: textBox ? textBox.value : '' };
			clearSaved().then( function () {
				saveKV( 'blob', blob );
				saveMeta();
			} );
			stage( 'review' );
		};
		recorder.start( 1000 );
		textEdited = false;
		finals = [];
		interim = '';
		talkFailed = '';
		listenOn();
		secs = 0;
		setText( 'mpvr-time', '0:00' );
		show( 'mpvr-recbadge', true );
		show( 'mpvr-stop', true );
		paused = false;
		show( 'mpvr-pause', !! cfg.pause && typeof recorder.pause === 'function' );
		setPauseUI( false );
		timer = setInterval( function () {
			if ( recorder.state !== 'recording' ) {
				return;
			}
			secs += 1;
			setText( 'mpvr-time', fmt( secs ) );
			if ( secs >= MAX ) {
				stopRec();
			}
		}, 1000 );
	}
	function stopRec() {
		clearInterval( timer );
		if ( recorder && recorder.state !== 'inactive' ) {
			recorder.stop();
		}
	}
	on( 'mpvr-stop', 'click', stopRec );

	function setPauseUI( isPaused ) {
		var btn = $( 'mpvr-pause' );
		btn.textContent = isPaused ? T.resume : T.pause;
		btn.classList.toggle( 'is-resume', isPaused );
		$( 'mpvr-stop' ).classList.toggle( 'is-quiet', isPaused );
		setText( 'mpvr-recword', isPaused ? T.paused : T.recording );
		$( 'mpvr-recbadge' ).classList.toggle( 'is-paused', isPaused );
		if ( $( 'mpvr-hint' ) ) {
			$( 'mpvr-hint' ).hidden = false;
			$( 'mpvr-hint' ).textContent = isPaused ? T.hintPaused : T.hintRecording;
		}
	}
	on( 'mpvr-pause', 'click', function () {
		if ( ! recorder ) {
			return;
		}
		if ( recorder.state === 'recording' ) {
			try {
				recorder.pause();
			} catch ( e ) {
				return;
			}
			paused = true;
			listening = false;
			if ( talk ) {
				try {
					talk.stop();
				} catch ( e ) {}
			}
			setPauseUI( true );
		} else if ( recorder.state === 'paused' ) {
			try {
				recorder.resume();
			} catch ( e ) {
				return;
			}
			paused = false;
			listenOn();
			setPauseUI( false );
		}
	} );

	on( 'mpvr-cancel', 'click', function () {
		stopListening();
		if ( recorder && recorder.state !== 'inactive' ) {
			recorder.onstop = null;
			recorder.stop();
		}
		stopCam();
		stage( 'start' );
	} );
	on( 'mpvr-redo', 'click', function () {
		blob = null;
		meta = null;
		clearSaved();
		show( 'mpvr-save-row', false );
		$( 'mpvr-cam-on' ).click();
	} );
	on( 'mpvr-error-retry', 'click', function () {
		stage( 'start' );
	} );

	/* ---------- Upload ---------- */
	function wait( ms ) {
		return new Promise( function ( ok ) {
			setTimeout( ok, ms );
		} );
	}
	function api( path, opts ) {
		// Works with pretty permalinks (/wp-json/...) and plain ones (?rest_route=...).
		var q = path.indexOf( '?' ), url;
		if ( q === -1 ) {
			url = cfg.rest + path;
		} else {
			url = cfg.rest + path.slice( 0, q ) + ( cfg.rest.indexOf( '?' ) === -1 ? '?' : '&' ) + path.slice( q + 1 );
		}
		return fetch( url, opts ).then( function ( r ) {
			return r.json().catch( function () {
				return { ok: false, error: '', retry: r.status >= 500 };
			} ).then( function ( j ) {
				j = j || {};
				if ( r.status === 404 && j.expired ) {
					var x = new Error( j.error );
					x.expired = true;
					throw x;
				}
				j.status = r.status;
				return j;
			} );
		} );
	}
	function postJSON( path, body ) {
		return api( path, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			credentials: 'omit',
			body: JSON.stringify( body )
		} );
	}

	var upStart = 0;
	var upBase = 0;
	var shown = 0;
	var ceiling = 0;
	var leftTxt = '';
	var ticker = null;
	function pctOf( n ) {
		return Math.min( 100, ( n / blob.size ) * 100 );
	}
	function render() {
		var p = Math.floor( shown );
		$( 'mpvr-bar-fill' ).style.width = p + '%';
		$( 'mpvr-bar' ).setAttribute( 'aria-valuenow', p );
		setText( 'mpvr-pct', fill( T.uploaded, p ) + ( leftTxt ? ' · ' + leftTxt : '' ) );
	}
	function startTicker() {
		clearInterval( ticker );
		ticker = setInterval( function () {
			if ( ! busy ) {
				clearInterval( ticker );
				return;
			}
			if ( shown < ceiling - 1 ) {
				shown += Math.max( 0.25, ( ceiling - shown ) * 0.05 );
				render();
			}
		}, 300 );
	}
	function progress( done ) {
		var el = ( Date.now() - upStart ) / 1000;
		var sent = done - upBase;
		if ( done >= blob.size ) {
			leftTxt = T.finishing;
			shown = 100;
			ceiling = 100;
			render();
			return;
		}
		if ( sent > 0 && el > 3 ) {
			var rem = ( blob.size - done ) / ( sent / el );
			leftTxt = rem > 90 ? fill( T.minutesLeft, Math.round( rem / 60 ) ) : ( rem > 25 ? T.underMinute : T.almost );
		}
		shown = Math.max( shown, pctOf( done ) );
		ceiling = Math.min( 95, pctOf( done + CHUNK ) );
		render();
	}
	function received( token ) {
		return api( '/' + token, { method: 'GET', credentials: 'omit', cache: 'no-store' } ).then( function ( r ) {
			if ( ! r.ok ) {
				throw new Error( r.error || T.uploadFailed );
			}
			return Number( r.received ) || 0;
		} );
	}
	function sendFrom( token, start, tries ) {
		if ( start >= blob.size ) {
			return Promise.resolve( true );
		}
		var piece = blob.slice( start, Math.min( start + CHUNK, blob.size ) );
		return api( '/' + token + '/chunk?offset=' + start, {
			method: 'POST',
			headers: { 'Content-Type': 'application/octet-stream' },
			credentials: 'omit',
			body: piece
		} ).then( function ( r ) {
			if ( r.ok ) {
				var next = Number( r.received ) || 0;
				meta.next = next;
				saveMeta();
				progress( next );
				return sendFrom( token, next, 0 );
			}
			if ( ( r.retry || r.status === 409 || r.status >= 500 ) && tries < 4 ) {
				return wait( 1500 * ( tries + 1 ) ).then( function () {
					return received( token );
				} ).then( function ( n ) {
					return sendFrom( token, n, tries + 1 );
				} );
			}
			throw new Error( r.error || T.uploadFailed );
		}, function ( err ) {
			if ( err && err.expired ) {
				throw err;
			}
			if ( tries < 5 ) {
				return wait( 2000 * ( tries + 1 ) ).then( function () {
					return received( token );
				} ).then( function ( n ) {
					return sendFrom( token, n, tries + 1 );
				} );
			}
			throw err;
		} );
	}
	function finish( token, tries ) {
		return postJSON( '/' + token + '/finish', {
			text: textBox ? textBox.value.slice( 0, 20000 ) : '',
			device: deviceInfo()
		} ).then( function ( r ) {
			if ( r.ok ) {
				return r;
			}
			if ( ( r.retry || r.status >= 500 ) && tries < 12 ) {
				return wait( 2500 ).then( function () {
					return finish( token, tries + 1 );
				} );
			}
			throw new Error( r.error || T.uploadFailed );
		} );
	}
	function initUpload() {
		return postJSON( '', {
			name: meta.name,
			email: meta.email,
			consent: true,
			website: $( 'mpvr-website' ).value,
			mimeType: blob.type,
			size: blob.size,
			seconds: meta.secs
		} ).then( function ( r ) {
			if ( ! r.ok ) {
				var x = new Error( r.error || T.uploadFailed );
				x.final = true;
				throw x;
			}
			CHUNK = Number( r.chunk ) || CHUNK;
			meta.token = r.token;
			saveMeta();
			return { token: r.token, start: 0 };
		} );
	}
	function friendly( ex ) {
		var m = ex ? String( ex.message || '' ) : '';
		if ( ! m || /fetch|network|load failed|json/i.test( m ) ) {
			m = T.netDrop;
		}
		return m;
	}
	function startUpload() {
		busy = true;
		leftTxt = T.starting;
		shown = 5;
		ceiling = Math.min( 95, Math.max( 12, pctOf( CHUNK ) ) );
		render();
		stage( 'upload' );
		startTicker();
		var go = meta.token ? received( meta.token ).then( function ( n ) {
			return { token: meta.token, start: n };
		}, function ( ex ) {
			if ( ex && ex.expired ) {
				meta.token = '';
				return initUpload();
			}
			throw ex;
		} ) : initUpload();
		go.then( function ( b ) {
			upBase = b.start;
			upStart = Date.now();
			leftTxt = T.sending;
			progress( upBase );
			return sendFrom( b.token, b.start, 0 ).then( function () {
				progress( blob.size );
				return finish( b.token, 0 );
			} );
		} ).then( function () {
			busy = false;
			meta = null;
			clearSaved();
			stage( 'done' );
		} ).catch( function ( ex ) {
			busy = false;
			if ( ex && ex.expired && meta ) {
				meta.token = '';
				saveMeta();
			}
			showSaveLink();
			stage( 'review' );
			setText( 'mpvr-formerr', ex && ex.final ? friendly( ex ) : friendly( ex ) + ' ' + T.stillSaved );
			show( 'mpvr-formerr', true );
		} );
	}
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( busy ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );
	on( 'mpvr-form', 'input', function () {
		show( 'mpvr-formerr', false );
	} );
	on( 'mpvr-form', 'submit', function ( e ) {
		e.preventDefault();
		var name = $( 'mpvr-name' ).value.trim();
		var email = $( 'mpvr-email' ).value.trim();
		var msg = '';
		if ( ! name ) {
			msg = T.needName;
		} else if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email ) ) {
			msg = T.needEmail;
		} else if ( ! $( 'mpvr-consent' ).checked ) {
			msg = T.needConsent;
		} else if ( ! blob || ! blob.size ) {
			msg = T.emptyVideo;
		}
		if ( msg ) {
			setText( 'mpvr-formerr', msg );
			show( 'mpvr-formerr', true );
			return;
		}
		show( 'mpvr-formerr', false );
		if ( ! meta ) {
			meta = { secs: secs, size: blob.size, t: Date.now(), token: '' };
		}
		meta.name = name;
		meta.email = email;
		saveText();
		saveMeta();
		startUpload();
	} );

	/* ---------- Welcome back: resume a saved recording ---------- */
	Promise.all( [ loadKV( 'meta' ), loadKV( 'blob' ) ] ).then( function ( v ) {
		var m = v[ 0 ];
		var bl = v[ 1 ];
		if ( ! m ) {
			return;
		}
		if ( ! bl || Date.now() - m.t > KEEP_DAYS * 86400000 ) {
			clearSaved();
			return;
		}
		meta = m;
		blob = bl;
		secs = m.secs || 0;
		$( 'mpvr-playback' ).src = URL.createObjectURL( blob );
		if ( m.name ) {
			$( 'mpvr-name' ).value = m.name;
		}
		if ( m.email ) {
			$( 'mpvr-email' ).value = m.email;
		}
		if ( textBox ) {
			textBox.value = m.text || '';
		}
		textEdited = true;
		setIntro();
		setText( 'mpvr-resume-note', m.token ? T.welcomeToken : T.welcomeSaved );
		stage( 'review' );
		show( 'mpvr-resume-note', true );
		showSaveLink();
	} );
}() );
