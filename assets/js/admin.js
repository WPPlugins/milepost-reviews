/* Milepost Reviews: admin helpers (copy buttons, color pickers, review site rows). */
( function ( $ ) {
	'use strict';
	var t = window.mpvrAdmin || {};

	$( function () {
		if ( $.fn.wpColorPicker ) {
			$( '.mpvr-color' ).wpColorPicker();
		}

		$( document ).on( 'click', '.mpvr-copy-btn', function () {
			var btn = $( this );
			var el = document.getElementById( btn.data( 'target' ) );
			if ( ! el ) {
				return;
			}
			var text = 'value' in el ? el.value : el.textContent;
			var done = function () {
				var old = btn.text();
				btn.text( t.copied || 'Copied!' );
				setTimeout( function () {
					btn.text( old );
				}, 1800 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( text ).then( done );
			} else {
				var ta = $( '<textarea>' ).val( text ).appendTo( 'body' ).select();
				try {
					document.execCommand( 'copy' );
				} catch ( e ) {}
				ta.remove();
				done();
			}
		} );

		var wrap = $( '#mpvr-sites' );
		function renumber() {
			var base = wrap.data( 'name' );
			wrap.find( '.mpvr-site-row' ).each( function ( i ) {
				$( this ).find( 'input' ).eq( 0 ).attr( 'name', base + '[' + i + '][label]' );
				$( this ).find( 'input' ).eq( 1 ).attr( 'name', base + '[' + i + '][url]' );
			} );
			$( '#mpvr-add-site' ).prop( 'disabled', wrap.find( '.mpvr-site-row' ).length >= 6 );
		}
		$( '#mpvr-add-site' ).on( 'click', function () {
			var row = $( '<div class="mpvr-site-row">' );
			row.append( $( '<input type="text">' ).attr( 'placeholder', t.label ) );
			row.append( ' ' ).append( $( '<input type="url" class="regular-text">' ).attr( 'placeholder', t.url ) );
			row.append( ' ' ).append( $( '<button type="button" class="button mpvr-remove-site">' ).text( t.remove ) );
			wrap.append( row );
			renumber();
			row.find( 'input' ).first().trigger( 'focus' );
		} );
		wrap.on( 'click', '.mpvr-remove-site', function () {
			$( this ).closest( '.mpvr-site-row' ).remove();
			renumber();
		} );
		if ( wrap.length ) {
			renumber();
		}
	} );
}( jQuery ) );
