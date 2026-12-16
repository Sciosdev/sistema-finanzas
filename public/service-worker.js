const FINANCE_CACHE = 'finanzas-app-v2';
const FINANCE_CORE_ASSETS = new Map([
  ['/manifest.webmanifest', ['manifest', 'application/manifest+json', 'application/json']],
  ['/images/favicon.ico', ['image', 'image/x-icon', 'image/vnd.microsoft.icon']],
  ['/images/logo-sm.png', ['image', 'image/png']],
  ['/images/finanzas-192.png', ['image', 'image/png']],
  ['/images/finanzas-512.png', ['image', 'image/png']]
]);

// Limitar la caché a recursos públicos. Un fetch de la aplicación puede traer datos de la cuenta.
function publicAsset(url) {
  if (url.search && !/^\?v=\d+\.\d+\.\d+$/.test(url.search)) return;
  if (/^\/css\/finance-[a-z-]+\.css$/.test(url.pathname)) return ['style', 'text/css'];
  if (/^\/js\/finance-[a-z-]+\.js$/.test(url.pathname)) return ['script', 'text/javascript', 'application/javascript'];
  if (url.search) return;

  if (url.pathname === '/fonts/orbita/inter-latin.woff2') return ['font', 'font/woff2'];
  if (/^\/build\/assets\/[\w.-]+-[\w-]{8}\.css$/.test(url.pathname)) return ['style', 'text/css'];
  if (/^\/build\/assets\/[\w.-]+-[\w-]{8}\.js$/.test(url.pathname)) return ['script', 'text/javascript', 'application/javascript'];
  return FINANCE_CORE_ASSETS.get(url.pathname);
}

async function updateAsset(request, response, asset) {
  const type = (response.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase();
  const policy = response.headers.get('Cache-Control') || '';
  const vary = response.headers.get('Vary') || '';
  const cache = await caches.open(FINANCE_CACHE);
  if (response.status !== 200 || response.redirected || response.type !== 'basic'
    || !asset.slice(1).includes(type) || response.headers.has('Content-Disposition')
    || /\b(?:no-store|no-cache|private|must-revalidate)\b/i.test(policy)
    || /\*|\b(?:cookie|authorization)\b/i.test(vary)) {
    await cache.delete(request);
    return;
  }

  await cache.put(request, response);
}

self.addEventListener('install', (event) => {
  event.waitUntil(Promise.allSettled(Array.from(FINANCE_CORE_ASSETS, async ([path, asset]) => {
    const request = new Request(path, { credentials: 'omit' });
    await updateAsset(request, await fetch(request), asset);
  })).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  // v1 también guardaba respuestas privadas. Conservar las cachés ajenas de este origen.
  event.waitUntil(caches.delete('finanzas-app-v1').then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin) return;

  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(() =>
      new Response('Sin conexión. Vuelve a abrir Finanzas cuando tengas internet o red local.', {
        status: 503,
        headers: { 'Content-Type': 'text/plain; charset=UTF-8', 'Cache-Control': 'no-store' }
      })
    ));
    return;
  }

  const asset = publicAsset(url);
  if (!asset || request.destination !== asset[0] || request.cache === 'no-store'
    || request.headers.has('Authorization') || request.headers.has('Range')) return;

  const network = fetch(request);
  event.waitUntil(network.then(response => updateAsset(request, response.clone(), asset)).catch(() => undefined));
  event.respondWith(network.catch(async () =>
    await caches.match(request, { cacheName: FINANCE_CACHE }) || Response.error()
  ));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  event.waitUntil(clients.openWindow('/finanzas'));
});
