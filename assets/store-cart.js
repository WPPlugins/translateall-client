(() => {
	const config = window.ledtranslateStoreCart;
	const apiFetch = window.wp?.apiFetch;
	if (!config?.language || !apiFetch?.use) return;

	const root = new URL(config.restRoot, window.location.href);
	const cartRoute = /^\/wc\/store(?:\/v\d+)?\/(?:cart(?:\/|$)|checkout(?:\/|$)|batch\/?$)/;
	const isBatch = /^\/wc\/store(?:\/v\d+)?\/batch\/?$/;

	const localize = (target, isPath) => {
		if (typeof target !== 'string' || (isPath && (!target.startsWith('/') || target.startsWith('//')))) return null;
		let url;
		try {
			url = new URL(target, window.location.origin);
		} catch {
			return null;
		}
		if (url.origin !== window.location.origin) return null;
		const route = isPath ? url.pathname : url.pathname.startsWith(root.pathname)
			? url.searchParams.get('rest_route') ?? '/' + url.pathname.slice(root.pathname.length).replace(/^\/+/, '')
			: '';
		if (!cartRoute.test(route)) return null;
		url.searchParams.set('ledtaal', config.language);
		return { route, target: isPath ? url.pathname + url.search : url.href };
	};

	apiFetch.use((options, next) => {
		const key = typeof options.url === 'string' ? 'url' : 'path';
		const request = localize(options[key], key === 'path');
		if (!request) return next(options);
		const updated = { ...options, [key]: request.target };
		if (isBatch.test(request.route) && Array.isArray(options.data?.requests)) {
			updated.data = { ...options.data, requests: options.data.requests.map(child => {
				const path = localize(child?.path, true);
				return path ? { ...child, path: path.target } : child;
			}) };
		}
		return next(updated);
	});
})();
