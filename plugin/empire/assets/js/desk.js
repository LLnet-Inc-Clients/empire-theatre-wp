/* Empire order desk. Plain JS, no build step. */
(function () {
	'use strict';
	var C = window.EMPIRE_DESK;
	var $ = function (s) { return document.querySelector(s); };
	var state = { orders: [], seen: {}, audio: null, ringing: false, paused: false };

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function money(c) { return '$' + (c / 100).toFixed(2); }
	function when(local) {
		var d = new Date(local.replace(' ', 'T'));
		return d.toLocaleString([], { weekday: 'short', hour: 'numeric', minute: '2-digit' });
	}

	function api(path, body) {
		return fetch(C.rest + path, {
			method: body ? 'POST' : 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' },
			body: body ? JSON.stringify(body) : undefined
		}).then(function (r) {
			if (r.status === 401 || r.status === 403) { location.reload(); throw new Error('Signed out'); }
			return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || 'Error'); return j; });
		});
	}

	/* Sound: a two-note chime repeated while an order waits. */
	function chime() {
		if (!state.audio) return;
		var ctx = state.audio, t = ctx.currentTime;
		[880, 660].forEach(function (f, i) {
			var o = ctx.createOscillator(), g = ctx.createGain();
			o.frequency.value = f; o.type = 'sine';
			g.gain.setValueAtTime(0.0001, t + i * 0.35);
			g.gain.exponentialRampToValueAtTime(0.6, t + i * 0.35 + 0.02);
			g.gain.exponentialRampToValueAtTime(0.0001, t + i * 0.35 + 0.33);
			o.connect(g); g.connect(ctx.destination);
			o.start(t + i * 0.35); o.stop(t + i * 0.35 + 0.35);
		});
	}
	setInterval(function () { if (state.ringing) chime(); }, 4000);

	$('#unlockBtn').addEventListener('click', function () {
		try { state.audio = new (window.AudioContext || window.webkitAudioContext)(); chime(); } catch (e) {}
		$('#unlock').hidden = true;
	});

	function itemLines(o) {
		return o.items.map(function (i) {
			var opts = i.options.length ? ' <small>(' + i.options.map(function (x) { return esc(x.choice); }).join(', ') + ')</small>' : '';
			return '<li><b>' + i.qty + ' ×</b> ' + esc(i.name) + (i.size ? ' ' + esc(i.size) : '') + opts + '</li>';
		}).join('');
	}

	function card(o) {
		var actions = '';
		if (o.status === 'new') {
			actions =
				(o.call_to_confirm ? '<p class="warn">First-time customer: call <a href="tel:' + esc(o.phone) + '">' + esc(o.phone_display) + '</a> to confirm.</p><label class="chk"><input type="checkbox" data-confirm="' + o.id + '"> I called and confirmed</label>' : '') +
				'<div class="row">' +
				[15, 25, 40].map(function (m) { return '<button data-act="accept" data-id="' + o.id + '" data-in="' + m + '">Ready in ' + m + ' min</button>'; }).join('') +
				(o.asap ? '' : '<button data-act="accept" data-id="' + o.id + '">Ready at ' + esc(when(o.pickup_at)) + '</button>') +
				'</div><div class="row"><button class="ghost" data-act="decline" data-id="' + o.id + '">Decline…</button></div>';
		} else if (o.status === 'accepted') {
			actions = '<div class="row"><button data-act="ready" data-id="' + o.id + '">It’s ready</button><button class="ghost" data-act="picked_up" data-id="' + o.id + '">Picked up</button></div>';
		} else if (o.status === 'ready') {
			actions = '<div class="row"><button data-act="picked_up" data-id="' + o.id + '">Picked up</button><button class="ghost" data-act="no_show" data-id="' + o.id + '">No-show</button></div>';
		} else if (o.status === 'awaiting_confirmation') {
			actions = '<p class="muted">Waiting for the customer to confirm by email (first order).</p>';
		}
		var label = { 'new': 'NEW', accepted: 'Accepted · ready ' + (o.ready_at ? when(o.ready_at) : ''), ready: 'Ready at counter', awaiting_confirmation: 'Unconfirmed', picked_up: 'Picked up', no_show: 'No-show', declined: 'Declined', expired: 'Expired', cancelled: 'Cancelled' }[o.status] || o.status;
		return '<article class="card s-' + esc(o.status) + '">' +
			'<header><b>' + esc(o.number) + '</b> <span class="tag">' + esc(label) + '</span><span class="tot">' + esc(o.total) + '</span></header>' +
			'<p class="who">' + esc(o.name) + ' · <a href="tel:' + esc(o.phone) + '">' + esc(o.phone_display) + '</a></p>' +
			'<p class="when">' + (o.asap ? 'ASAP, about ' : 'Pickup ') + esc(when(o.pickup_at)) + ' · ' + (o.dining === 'eatin' ? 'Eat-in' : 'Take-out') + '</p>' +
			'<ul>' + itemLines(o) + '</ul>' +
			(o.notes ? '<p class="notes">Note: ' + esc(o.notes) + '</p>' : '') +
			(o.decline_reason ? '<p class="muted">' + esc(o.decline_reason) + '</p>' : '') +
			actions + '</article>';
	}

	function render(data) {
		var s = data.state;
		state.paused = s.paused;
		$('#state').textContent = !s.enabled ? 'Online ordering is OFF (not launched yet)' :
			s.paused ? 'Paused until ' + when(s.paused_until) : 'Taking orders' + (s.kitchen_open ? '' : ' (kitchen closed: scheduled orders only)');
		$('#state').className = 'state ' + (!s.enabled ? 'off' : s.paused ? 'paused' : 'on');
		$('#pause').textContent = s.paused ? 'Resume orders' : 'Pause orders';
		$('#open').innerHTML = data.open.length ? data.open.map(card).join('') : '<p class="muted">No open orders.</p>';
		$('#done').innerHTML = data.today.length ? data.today.map(card).join('') : '<p class="muted">Nothing yet today.</p>';
		var waiting = data.open.filter(function (o) { return o.status === 'new'; });
		state.ringing = waiting.length > 0;
		waiting.forEach(function (o) {
			if (!state.seen[o.id] && 'Notification' in window && Notification.permission === 'granted' && document.hidden) {
				try { new Notification('New order ' + o.number, { body: o.name + ' · ' + o.total }); } catch (e) {}
			}
			state.seen[o.id] = 1;
		});
		document.title = (waiting.length ? '(' + waiting.length + ') ' : '') + 'Empire order desk';
	}

	function load() { return api('desk/orders').then(render).catch(function (e) { $('#state').textContent = e.message; }); }

	function act(id, body) { return api('desk/orders/' + id, body).then(load).catch(function (e) { alertBox(e.message); }); }

	function alertBox(msg) {
		var f = $('#dlgForm');
		f.innerHTML = '<p>' + esc(msg) + '</p><div class="row"><button value="ok">OK</button></div>';
		$('#dlg').showModal();
	}

	function declineDialog(id) {
		var f = $('#dlgForm');
		var reasons = ['Kitchen is closing', 'Too busy right now', 'An item is sold out', 'Couldn’t reach you to confirm'];
		f.innerHTML = '<h3>Decline order</h3><p>The customer gets this reason by email.</p>' +
			reasons.map(function (r) { return '<button type="button" class="reason" data-r="' + esc(r) + '">' + esc(r) + '</button>'; }).join('') +
			'<label>Other reason <input id="other" type="text" maxlength="200"></label>' +
			'<div class="row"><button type="button" id="sendOther">Decline with this reason</button><button value="cancel" class="ghost">Keep the order</button></div>';
		f.querySelectorAll('.reason').forEach(function (b) {
			b.addEventListener('click', function () { $('#dlg').close(); act(id, { action: 'decline', reason: b.dataset.r }); });
		});
		$('#sendOther').addEventListener('click', function () {
			var r = $('#other').value.trim(); if (!r) return;
			$('#dlg').close(); act(id, { action: 'decline', reason: r });
		});
		$('#dlg').showModal();
	}

	document.addEventListener('click', function (e) {
		var b = e.target.closest('button[data-act]');
		if (!b) return;
		var id = b.dataset.id, a = b.dataset.act;
		if (a === 'decline') return declineDialog(id);
		var body = { action: a };
		if (a === 'accept') {
			if (b.dataset['in']) body.ready_in = parseInt(b.dataset['in'], 10);
			var c = document.querySelector('[data-confirm="' + id + '"]');
			if (c) {
				if (!c.checked) return alertBox('Call the customer first, then tick “I called and confirmed”.');
				body.phone_confirmed = true;
			}
		}
		b.disabled = true;
		act(id, body);
	});

	$('#pause').addEventListener('click', function () {
		if (state.paused) return api('desk/pause', { minutes: 0 }).then(load);
		var f = $('#dlgForm');
		f.innerHTML = '<h3>Pause online orders</h3><p>New orders stop; the website says you’re busy.</p>' +
			[30, 60, 90, 180].map(function (m) { return '<button type="button" class="reason" data-m="' + m + '">For ' + (m < 60 ? m + ' minutes' : m / 60 + ' hour' + (m > 60 ? 's' : '')) + '</button>'; }).join('') +
			'<div class="row"><button value="cancel" class="ghost">Cancel</button></div>';
		f.querySelectorAll('.reason').forEach(function (b) {
			b.addEventListener('click', function () { $('#dlg').close(); api('desk/pause', { minutes: parseInt(b.dataset.m, 10) }).then(load); });
		});
		$('#dlg').showModal();
	});

	/* Push alerts. */
	function b64ToBytes(s) {
		var p = '='.repeat((4 - s.length % 4) % 4), b = atob((s + p).replace(/-/g, '+').replace(/_/g, '/'));
		var a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) a[i] = b.charCodeAt(i); return a;
	}
	var isIOS = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
	var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
	if (isIOS && !standalone) {
		$('#hint').hidden = false;
		$('#hint').textContent = 'For alerts on this iPhone or iPad: tap Share, then “Add to Home Screen”, open the order desk from the new icon, and tap “Turn on alerts”.';
	}
	if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
		$('#alerts').hidden = true;
	} else {
		navigator.serviceWorker.register(C.sw, { scope: C.scope }).then(function (reg) {
			return reg.pushManager.getSubscription();
		}).then(function (sub) { if (sub) $('#alerts').textContent = 'Alerts are on · test'; });
	}
	$('#alerts').addEventListener('click', function () {
		Notification.requestPermission().then(function (p) {
			if (p !== 'granted') throw new Error('Alerts were not allowed. Turn notifications on for this app in Settings.');
			return navigator.serviceWorker.ready;
		}).then(function (reg) {
			return reg.pushManager.getSubscription().then(function (s) {
				return s || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToBytes(C.vapid) });
			});
		}).then(function (sub) {
			var label = (isIOS ? 'iPhone/iPad' : navigator.platform || 'Device') + ' · ' + new Date().toLocaleDateString();
			return api('desk/push', { endpoint: sub.endpoint, label: label });
		}).then(function () {
			$('#alerts').textContent = 'Alerts are on · test';
			return api('desk/test-alert', {});
		}).catch(function (e) { alertBox(e.message); });
	});

	if (navigator.serviceWorker) navigator.serviceWorker.addEventListener('message', load);
	document.addEventListener('visibilitychange', function () { if (!document.hidden) load(); });
	load();
	setInterval(load, 15000);
})();
