/* Empire order desk service worker. Pushes carry no data: show a fixed alert. */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (event) {
	event.waitUntil(
		self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
			list.forEach(function (c) { c.postMessage('refresh'); });
			return self.registration.showNotification('New order waiting', {
				body: 'Open the order desk to accept or decline.',
				tag: 'empire-order',
				renotify: true,
				requireInteraction: true,
				icon: '/wp-content/plugins/empire/assets/img/desk-192.png'
			});
		})
	);
});

self.addEventListener('notificationclick', function (event) {
	event.notification.close();
	var url = self.registration.scope;
	event.waitUntil(
		self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
			for (var i = 0; i < list.length; i++) {
				if (list[i].url.indexOf(url) === 0 && 'focus' in list[i]) return list[i].focus();
			}
			return self.clients.openWindow(url);
		})
	);
});
