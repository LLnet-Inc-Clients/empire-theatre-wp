/* Empire Theatre: pickup ordering (menu → cart → checkout → status). No dependencies. */
( function () {
	'use strict';
	var C = window.EMPIRE_ORDER;
	var root = document.querySelector( '[data-empire-order]' );
	if ( ! C || ! root ) {
		return;
	}
	var S = C.strings;
	var app = root.querySelector( '.empire-order__app' );
	var OPEN = [ 'awaiting_confirmation', 'new', 'accepted', 'ready' ];
	var menu = null;
	var state = null;
	var cart = [];
	var quote = null;
	var quoteTimer = null;
	var pollTimer = null;

	/* ------------------------------------------------------------ helpers */

	function h( tag, attrs, kids ) {
		var el = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) {
				return;
			}
			if ( k === 'text' ) {
				el.textContent = v;
			} else if ( k.slice( 0, 2 ) === 'on' ) {
				el.addEventListener( k.slice( 2 ), v );
			} else if ( v === true ) {
				el.setAttribute( k, '' );
			} else {
				el.setAttribute( k, v );
			}
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c ) {
				el.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
			}
		} );
		return el;
	}
	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( s ).replace( /%(\d\$)?[sd]/g, function ( m, pos ) {
			return pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
		} );
	}
	function money( c ) {
		var n = ( c / 100 ).toFixed( 2 );
		return C.lang === 'fr' ? n.replace( '.', ',' ) + ' $' : '$' + n;
	}
	function hm( t ) {
		var p = t.split( ':' );
		var H = parseInt( p[ 0 ], 10 );
		var M = p[ 1 ];
		if ( C.lang === 'fr' ) {
			return H + ' h ' + M;
		}
		var ap = H >= 12 ? 'pm' : 'am';
		var h12 = H % 12 || 12;
		return h12 + ( M === '00' ? '' : ':' + M ) + ' ' + ap;
	}
	function when( local ) {
		if ( ! local ) {
			return '';
		}
		var d = local.slice( 0, 10 );
		var t = local.slice( 11, 16 );
		var day = d;
		C.days.forEach( function ( x ) {
			if ( x.date === d ) {
				day = x.label;
			}
		} );
		return day + ' ' + fmt( S.at, hm( t ) );
	}
	function name( o ) {
		return C.lang === 'fr' && o.name_fr ? o.name_fr : o.name;
	}
	function label( o ) {
		return C.lang === 'fr' && o.label_fr ? o.label_fr : o.label;
	}
	function api( path, opts ) {
		opts = opts || {};
		var init = { method: opts.method || 'GET', headers: { Accept: 'application/json' } };
		if ( opts.body ) {
			init.headers[ 'Content-Type' ] = 'application/json';
			init.body = JSON.stringify( opts.body );
		}
		return fetch( C.rest + path, init ).then( function ( r ) {
			return r.json().catch( function () { return {}; } ).then( function ( j ) {
				if ( ! r.ok ) {
					var err = new Error( ( j && j.message ) || S.error );
					err.status = r.status;
					throw err;
				}
				return j;
			} );
		} );
	}
	function clear( el ) {
		while ( el.firstChild ) {
			el.removeChild( el.firstChild );
		}
	}
	function itemById( id ) {
		var hit = null;
		( menu || [] ).forEach( function ( s ) {
			s.items.forEach( function ( i ) {
				if ( i.id === id ) {
					hit = i;
				}
			} );
		} );
		return hit;
	}
	function payload() {
		return cart.map( function ( l ) {
			return { item_id: l.item_id, qty: l.qty, size: l.size, options: l.options };
		} );
	}

	/* --------------------------------------------------------------- menu */

	function loadMenu() {
		api( 'order/menu' ).then( function ( r ) {
			state = r.state;
			menu = r.sections;
			try {
				cart = JSON.parse( sessionStorage.getItem( 'empireCart' ) || '[]' ).filter( function ( l ) {
					return itemById( l.item_id );
				} );
			} catch ( e ) {
				cart = [];
			}
			showMenu();
		} ).catch( function ( e ) {
			app.textContent = e.message;
		} );
	}

	function showMenu() {
		clear( app );
		var list = h( 'div', { class: 'eo-menu' } );
		menu.forEach( function ( s ) {
			var ul = h( 'ul', { class: 'eo-items' } );
			s.items.forEach( function ( i ) {
				var price = i.sizes.length ? i.sizes.map( function ( z ) { return label( z ) + ' ' + money( z.price_cents ); } ).join( ' · ' ) : money( i.price_cents );
				ul.appendChild( h( 'li', { class: 'eo-item' }, [
					i.photo ? h( 'img', { src: i.photo, alt: '', loading: 'lazy', width: 64, height: 64 } ) : null,
					h( 'div', { class: 'eo-item__text' }, [
						h( 'b', { text: name( i ) } ),
						h( 'small', { text: price } )
					] ),
					i.sold_out
						? h( 'span', { class: 'empire-badge', text: S.soldOut } )
						: h( 'button', { type: 'button', class: 'empire-pill is-blue is-small', 'aria-label': S.add + ': ' + name( i ), onclick: function () { addItem( i ); } }, [ S.add ] )
				] ) );
			} );
			list.appendChild( h( 'section', { class: 'eo-section', id: 'order-' + s.slug }, [
				h( 'h2', { class: 'empire-hd empire-h3', text: C.lang === 'fr' && s.name_fr ? s.name_fr : s.name } ),
				ul
			] ) );
		} );
		app.appendChild( h( 'div', { class: 'eo-layout' }, [ list, h( 'aside', { class: 'eo-cart', 'aria-label': S.yourOrder } ) ] ) );
		renderCart();
	}

	function addItem( item ) {
		if ( ! item.sizes.length && ! item.options.length ) {
			addLine( { item_id: item.id, name: name( item ), size: '', options: {}, qty: 1, desc: '' } );
			return;
		}
		var dlg = h( 'dialog', { class: 'eo-dialog empire-block', 'aria-label': name( item ) } );
		var err = h( 'p', { class: 'eo-error', role: 'alert' } );
		var form = h( 'form', { method: 'dialog' } );
		form.appendChild( h( 'h2', { class: 'empire-hd empire-h3', text: name( item ) } ) );
		if ( item.sizes.length ) {
			var fs = h( 'fieldset', {}, [ h( 'legend', { text: S.choose + ' · ' + S.required } ) ] );
			item.sizes.forEach( function ( z, n ) {
				fs.appendChild( h( 'label', { class: 'eo-choice' }, [
					h( 'input', { type: 'radio', name: 'size', value: z.label, required: true, checked: n === 0 } ),
					h( 'span', { text: label( z ) } ),
					h( 'b', { text: money( z.price_cents ) } )
				] ) );
			} );
			form.appendChild( fs );
		}
		item.options.forEach( function ( g ) {
			var single = g.max === 1;
			var leg = label( g ) + ( g.required ? ' · ' + S.required : '' ) + ( single ? '' : ' · ' + fmt( S.upTo, g.max ) );
			var fs = h( 'fieldset', { 'data-key': g.key, 'data-max': g.max, 'data-required': g.required ? '1' : '' }, [ h( 'legend', { text: leg } ) ] );
			g.choices.forEach( function ( c ) {
				fs.appendChild( h( 'label', { class: 'eo-choice' }, [
					h( 'input', { type: single ? 'radio' : 'checkbox', name: 'opt-' + g.key, value: c.label } ),
					h( 'span', { text: label( c ) } ),
					c.price_cents ? h( 'small', { text: '+' + money( c.price_cents ) } ) : null
				] ) );
			} );
			form.appendChild( fs );
		} );
		var qty = h( 'input', { type: 'number', min: 1, max: 20, value: 1, inputmode: 'numeric' } );
		form.appendChild( h( 'label', { class: 'eo-choice' }, [ h( 'span', { text: S.qty } ), qty ] ) );
		form.appendChild( err );
		form.appendChild( h( 'div', { class: 'empire-row' }, [
			h( 'button', { type: 'submit', class: 'empire-pill is-blue', value: 'add' }, [ S.addToOrder ] ),
			h( 'button', { type: 'button', class: 'empire-pill is-outline', onclick: function () { dlg.close(); } }, [ S.back ] )
		] ) );
		form.addEventListener( 'submit', function ( e ) {
			var options = {};
			var desc = [];
			var bad = '';
			form.querySelectorAll( 'fieldset[data-key]' ).forEach( function ( fs ) {
				var picked = Array.prototype.slice.call( fs.querySelectorAll( 'input:checked' ) ).map( function ( x ) { return x.value; } );
				if ( fs.getAttribute( 'data-required' ) && ! picked.length ) {
					bad = fs.querySelector( 'legend' ).textContent;
				}
				if ( picked.length > parseInt( fs.getAttribute( 'data-max' ), 10 ) ) {
					bad = fs.querySelector( 'legend' ).textContent;
				}
				options[ fs.getAttribute( 'data-key' ) ] = picked;
				desc = desc.concat( picked );
			} );
			if ( bad ) {
				e.preventDefault();
				err.textContent = bad;
				return;
			}
			var size = form.querySelector( 'input[name=size]:checked' );
			addLine( {
				item_id: item.id,
				name: name( item ),
				size: size ? size.value : '',
				options: options,
				qty: Math.max( 1, Math.min( 20, parseInt( qty.value, 10 ) || 1 ) ),
				desc: ( size ? size.value + ( desc.length ? ', ' : '' ) : '' ) + desc.join( ', ' )
			} );
		} );
		dlg.addEventListener( 'close', function () { dlg.remove(); } );
		dlg.appendChild( form );
		document.body.appendChild( dlg );
		dlg.showModal();
	}

	function addLine( line ) {
		var key = JSON.stringify( [ line.item_id, line.size, line.options ] );
		var same = cart.filter( function ( l ) { return JSON.stringify( [ l.item_id, l.size, l.options ] ) === key; } )[ 0 ];
		if ( same ) {
			same.qty = Math.min( 20, same.qty + line.qty );
		} else {
			cart.push( line );
		}
		changed();
	}

	function changed() {
		try {
			sessionStorage.setItem( 'empireCart', JSON.stringify( cart ) );
		} catch ( e ) {}
		renderCart();
		clearTimeout( quoteTimer );
		quoteTimer = setTimeout( getQuote, 250 );
	}

	function getQuote() {
		if ( ! cart.length ) {
			quote = null;
			renderCart();
			return;
		}
		api( 'order/quote', { method: 'POST', body: { items: payload(), lang: C.lang } } ).then( function ( q ) {
			quote = q;
			quote.error = '';
			renderCart();
		} ).catch( function ( e ) {
			quote = { error: e.message };
			renderCart();
		} );
	}

	function totals( q ) {
		return h( 'div', { class: 'eo-totals' }, [
			h( 'span', { text: S.subtotal } ), h( 'span', { text: money( q.subtotal ) } ),
			h( 'span', { text: S.tax + ( q.tax_note ? ' (' + q.tax_note + ')' : '' ) } ), h( 'span', { text: money( q.tax ) } ),
			h( 'span', { class: 'is-total', text: S.total } ), h( 'span', { class: 'is-total', text: money( q.total ) } )
		] );
	}

	function renderCart() {
		var box = app.querySelector( '.eo-cart' );
		if ( ! box ) {
			return;
		}
		clear( box );
		box.appendChild( h( 'h2', { class: 'empire-hd', text: S.yourOrder } ) );
		if ( ! cart.length ) {
			box.appendChild( h( 'p', { class: 'empire-muted', text: S.empty } ) );
			return;
		}
		var ul = h( 'ul', { class: 'eo-lines' } );
		cart.forEach( function ( l, n ) {
			ul.appendChild( h( 'li', { class: 'eo-line' }, [
				h( 'b', { text: l.name } ),
				h( 'span', { class: 'eo-qty' }, [
					h( 'button', { type: 'button', 'aria-label': S.remove + ': ' + l.name, onclick: function () { l.qty--; if ( l.qty < 1 ) { cart.splice( n, 1 ); } changed(); } }, [ '−' ] ),
					h( 'span', { 'aria-label': S.qty, text: String( l.qty ) } ),
					h( 'button', { type: 'button', 'aria-label': S.add + ': ' + l.name, onclick: function () { l.qty = Math.min( 20, l.qty + 1 ); changed(); } }, [ '+' ] )
				] ),
				l.desc ? h( 'small', { text: l.desc } ) : null
			] ) );
		} );
		box.appendChild( ul );
		var err = h( 'p', { class: 'eo-error', role: 'alert' } );
		box.appendChild( err );
		var over = quote && ! quote.error && quote.subtotal > C.max;
		if ( quote && quote.error ) {
			err.textContent = quote.error;
		} else if ( quote ) {
			box.appendChild( totals( quote ) );
			if ( over ) {
				err.textContent = fmt( S.tooBig, money( C.max ), C.phone );
			}
		}
		box.appendChild( h( 'button', {
			type: 'button',
			class: 'empire-pill is-red is-big',
			disabled: ! quote || !! quote.error || over,
			onclick: showCheckout
		}, [ S.checkout ] ) );
	}

	/* ----------------------------------------------------------- checkout */

	function showCheckout() {
		clear( app );
		var err = h( 'p', { class: 'eo-error', role: 'alert' } );
		var timeSel = h( 'select', { name: 'time' } );
		var daySel = h( 'select', { name: 'day', onchange: function () { loadSlots( daySel.value, timeSel ); } } );
		C.days.forEach( function ( d ) {
			daySel.appendChild( h( 'option', { value: d.date, text: d.label } ) );
		} );
		var later = h( 'div', { class: 'eo-inline' }, [
			h( 'label', {}, [ S.day, daySel ] ),
			h( 'label', {}, [ S.time, timeSel ] )
		] );
		var asapOk = state && state.asap_available;
		var pickupFs = h( 'fieldset', {}, [ h( 'legend', { text: S.pickup } ) ] );
		if ( asapOk ) {
			pickupFs.appendChild( h( 'label', { class: 'eo-choice' }, [ h( 'input', { type: 'radio', name: 'when', value: 'asap', checked: true, onchange: function () { later.hidden = true; } } ), h( 'span', { text: fmt( S.asap, state.prep_minutes ) } ) ] ) );
			pickupFs.appendChild( h( 'label', { class: 'eo-choice' }, [ h( 'input', { type: 'radio', name: 'when', value: 'later', onchange: function () { later.hidden = false; loadSlots( daySel.value, timeSel ); } } ), h( 'span', { text: S.later } ) ] ) );
			later.hidden = true;
		} else {
			loadSlots( daySel.value, timeSel );
		}
		pickupFs.appendChild( later );

		var dining = null;
		if ( C.dining.length > 1 ) {
			dining = h( 'fieldset', {}, [ h( 'legend', { text: S.dining } ) ] );
			C.dining.forEach( function ( d, n ) {
				dining.appendChild( h( 'label', { class: 'eo-choice' }, [ h( 'input', { type: 'radio', name: 'dining', value: d, checked: n === 0 } ), h( 'span', { text: S[ d ] || d } ) ] ) );
			} );
		}
		var form = h( 'form', { class: 'eo-form', novalidate: true }, [
			h( 'button', { type: 'button', class: 'empire-pill is-outline is-small', onclick: showMenu }, [ '← ' + S.back ] ),
			quote ? totals( quote ) : null,
			pickupFs,
			dining,
			h( 'label', {}, [ S.name, h( 'input', { type: 'text', name: 'name', required: true, autocomplete: 'name', maxlength: 80 } ) ] ),
			h( 'div', { class: 'eo-inline' }, [
				h( 'label', {}, [ S.phone, h( 'input', { type: 'tel', name: 'phone', required: true, autocomplete: 'tel', inputmode: 'tel', placeholder: '705-555-0123' } ) ] ),
				h( 'label', {}, [ S.email, h( 'input', { type: 'email', name: 'email', required: true, autocomplete: 'email' } ) ] )
			] ),
			h( 'label', {}, [ S.notes, h( 'textarea', { name: 'notes', maxlength: 500, placeholder: S.notesHint } ) ] ),
			h( 'p', { class: 'empire-hp', 'aria-hidden': 'true' }, [ h( 'label', {}, [ 'Website', h( 'input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off' } ) ] ) ] ),
			h( 'p', { class: 'empire-small', text: S.payNote } ),
			h( 'p', { class: 'empire-small empire-muted', text: S.firstNote } ),
			err,
			h( 'button', { type: 'submit', class: 'empire-pill is-red is-big' }, [ S.place ] )
		] );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( ! form.reportValidity() ) {
				return;
			}
			var w = form.querySelector( 'input[name=when]:checked' );
			var asap = w ? w.value === 'asap' : false;
			if ( ! asap && ! timeSel.value ) {
				err.textContent = S.noSlots;
				return;
			}
			var btn = form.querySelector( 'button[type=submit]' );
			btn.disabled = true;
			btn.textContent = S.placing;
			err.textContent = '';
			var dEl = form.querySelector( 'input[name=dining]:checked' );
			api( 'order', {
				method: 'POST',
				body: {
					items: payload(),
					lang: C.lang,
					name: form.elements['name'].value,
					phone: form.elements['phone'].value,
					email: form.elements['email'].value,
					notes: form.elements['notes'].value,
					dining: dEl ? dEl.value : ( C.dining[ 0 ] || 'takeout' ),
					pickup_at: asap ? '' : timeSel.value,
					website: form.elements['website'].value
				}
			} ).then( function ( o ) {
				cart = [];
				try {
					sessionStorage.removeItem( 'empireCart' );
					localStorage.setItem( 'empireOrder', o.public_id );
				} catch ( x ) {}
				var u = new URL( window.location.href );
				u.searchParams.set( 'order', o.public_id );
				history.replaceState( null, '', u.toString() );
				showStatus( o );
				poll( o.public_id );
			} ).catch( function ( x ) {
				err.textContent = x.message;
				btn.disabled = false;
				btn.textContent = S.place;
			} );
		} );
		app.appendChild( form );
		form.querySelector( 'input[name=name]' ).focus();
	}

	function loadSlots( date, sel ) {
		clear( sel );
		sel.appendChild( h( 'option', { value: '', text: '…' } ) );
		api( 'order/slots?date=' + encodeURIComponent( date ) ).then( function ( r ) {
			clear( sel );
			if ( ! r.slots.length ) {
				sel.appendChild( h( 'option', { value: '', text: S.noSlots } ) );
				return;
			}
			r.slots.forEach( function ( s ) {
				sel.appendChild( h( 'option', { value: s, text: hm( s.slice( 11, 16 ) ) } ) );
			} );
		} ).catch( function () {
			clear( sel );
			sel.appendChild( h( 'option', { value: '', text: S.error } ) );
		} );
	}

	/* ------------------------------------------------------------- status */

	function statusText( o ) {
		var key = 'st_' + o.status;
		var t = S[ key ] || o.status;
		if ( o.status === 'accepted' ) {
			return fmt( t, when( o.ready_at || o.pickup_at ) );
		}
		if ( o.status === 'declined' ) {
			return fmt( t, o.reason || '' );
		}
		return t;
	}

	function showStatus( o ) {
		clear( app );
		var good = [ 'accepted', 'ready', 'picked_up' ].indexOf( o.status ) > -1;
		var bad = [ 'declined', 'expired', 'cancelled', 'no_show' ].indexOf( o.status ) > -1;
		var items = h( 'ul', { class: 'eo-lines' } );
		( o.items || [] ).forEach( function ( i ) {
			var opts = ( i.options || [] ).map( function ( x ) { return x.choice; } );
			items.appendChild( h( 'li', { text: i.qty + ' × ' + i.name + ( i.size ? ' ' + i.size : '' ) + ( opts.length ? ' (' + opts.join( ', ' ) + ')' : '' ) } ) );
		} );
		app.appendChild( h( 'div', { class: 'eo-status' + ( good ? ' is-good' : bad ? ' is-bad' : '' ), role: 'status' }, [
			h( 'p', { class: 'empire-eyebrow is-red', text: fmt( S.orderNo, o.order ) } ),
			h( 'p', { class: 'empire-hd', text: statusText( o ) } ),
			items,
			h( 'p', {}, [ h( 'b', { text: S.total + ' ' + o.total } ) ] ),
			h( 'p', { class: 'empire-small', text: S.payNote } ),
			OPEN.indexOf( o.status ) > -1 ? h( 'p', { class: 'empire-small empire-muted', text: S.refresh } ) : null,
			h( 'p', {}, [ h( 'a', { href: 'tel:' + C.tel.replace( /^tel:/, '' ), text: C.phone } ) ] ),
			! OPEN.includes( o.status ) && C.app ? h( 'button', { type: 'button', class: 'empire-pill is-blue', onclick: startOver }, [ S.newOrder ] ) : null
		] ) );
	}

	function startOver() {
		var u = new URL( window.location.href );
		u.searchParams.delete( 'order' );
		history.replaceState( null, '', u.toString() );
		try {
			localStorage.removeItem( 'empireOrder' );
		} catch ( e ) {}
		clearTimeout( pollTimer );
		loadMenu();
	}

	function poll( id ) {
		clearTimeout( pollTimer );
		pollTimer = setTimeout( function () {
			api( 'order/status/' + encodeURIComponent( id ) ).then( function ( o ) {
				showStatus( o );
				if ( OPEN.indexOf( o.status ) > -1 ) {
					poll( id );
				}
			} ).catch( function () {
				poll( id );
			} );
		}, 20000 );
	}

	/* --------------------------------------------------------------- boot */

	var id = new URLSearchParams( window.location.search ).get( 'order' );
	if ( id && /^[A-Za-z0-9]{12}$/.test( id ) ) {
		if ( ! app ) {
			app = h( 'div', { class: 'empire-order__app', 'aria-live': 'polite' } );
			root.appendChild( app );
		}
		api( 'order/status/' + id ).then( function ( o ) {
			showStatus( o );
			if ( OPEN.indexOf( o.status ) > -1 ) {
				poll( id );
			}
		} ).catch( function () {
			app.textContent = S.notFound;
		} );
	} else if ( id === 'invalid' && app ) {
		app.textContent = S.notFound;
	} else if ( C.app && app ) {
		loadMenu();
	}
}() );
