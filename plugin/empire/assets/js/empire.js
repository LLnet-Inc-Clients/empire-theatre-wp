/* Empire Theatre: small front-end helpers (no dependencies). */
( function () {
	'use strict';
	var C = window.EMPIRE || { rest: '/wp-json/empire/v1/', lang: 'en', i18n: {} };
	var T = C.i18n || {};

	// Trailer: load YouTube only when asked (keeps pages light and private).
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest && e.target.closest( '.empire-trailer__btn' );
		if ( ! btn ) {
			return;
		}
		var f = document.createElement( 'iframe' );
		f.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent( btn.getAttribute( 'data-yt' ) ) + '?autoplay=1&rel=0';
		f.title = btn.getAttribute( 'data-title' ) || 'Trailer';
		f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
		f.allowFullscreen = true;
		btn.replaceWith( f );
		f.focus();
	} );

	// Share buttons.
	document.querySelectorAll( '.empire-share' ).forEach( function ( box ) {
		var url = box.getAttribute( 'data-url' );
		var title = box.getAttribute( 'data-title' );
		var native = box.querySelector( '.empire-share__native' );
		if ( native && navigator.share ) {
			native.hidden = false;
			native.addEventListener( 'click', function () {
				navigator.share( { title: title, url: url } ).catch( function () {} );
			} );
		}
		var copy = box.querySelector( '.empire-share__copy' );
		if ( copy ) {
			copy.addEventListener( 'click', function () {
				var done = function () {
					var s = copy.querySelector( '.screen-reader-text' );
					var old = s.textContent;
					s.textContent = T.copied || 'Link copied';
					copy.setAttribute( 'aria-live', 'polite' );
					copy.title = T.copied || 'Link copied';
					setTimeout( function () { s.textContent = old; copy.title = ''; }, 2500 );
				};
				if ( navigator.clipboard ) {
					navigator.clipboard.writeText( url ).then( done );
				} else {
					window.prompt( '', url );
				}
			} );
		}
	} );

	// "Tell me when it opens".
	document.querySelectorAll( 'form.empire-notify' ).forEach( function ( form ) {
		var msg = form.querySelector( '.empire-notify__msg' );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( ! form.reportValidity() ) {
				return;
			}
			var btn = form.querySelector( 'button[type=submit]' );
			btn.disabled = true;
			msg.textContent = T.sending || '…';
			fetch( C.rest + 'notify', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( {
					email: form.email.value,
					consent: form.consent.checked,
					film_id: parseInt( form.getAttribute( 'data-film' ), 10 ),
					lang: C.lang === 'fr' ? 'fr' : 'en',
					website: form.website.value
				} )
			} ).then( function ( r ) {
				return r.json().then( function ( j ) { return { ok: r.ok, j: j }; } );
			} ).then( function ( res ) {
				msg.textContent = res.ok ? ( T.thanks || 'Thanks!' ) : ( res.j && res.j.message ) || T.error;
				if ( res.ok ) {
					form.reset();
				}
			} ).catch( function () {
				msg.textContent = T.error || 'Error';
			} ).finally( function () {
				btn.disabled = false;
			} );
		} );
	} );
}() );
