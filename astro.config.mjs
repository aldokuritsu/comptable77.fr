// @ts-check
import { defineConfig } from 'astro/config';

const METRICS_ORIGIN = 'https://umami.doknets.fr';

/** Relais local pour `astro dev` et `astro preview`. En production, voir public/m/relay.php. */
function metricsProxy() {
  const forwardVisitor = {
    target: METRICS_ORIGIN,
    changeOrigin: true,
    configure(proxy) {
      proxy.on('proxyReq', (proxyReq, req) => {
        const forwarded = req.headers['x-forwarded-for'];
        const ip =
          (typeof forwarded === 'string' && forwarded.split(',')[0].trim()) ||
          req.socket?.remoteAddress ||
          '';
        if (ip) {
          proxyReq.setHeader('X-Forwarded-For', ip);
          proxyReq.setHeader('X-Real-IP', ip);
        }
        if (req.headers['user-agent']) {
          proxyReq.setHeader('User-Agent', req.headers['user-agent']);
        }
        if (req.headers['accept-language']) {
          proxyReq.setHeader('Accept-Language', req.headers['accept-language']);
        }
      });
    },
  };

  return {
    '/m/s.js': {
      ...forwardVisitor,
      rewrite: () => '/script.js',
    },
    '/m/api/send': {
      ...forwardVisitor,
      rewrite: () => '/api/send',
    },
  };
}

export default defineConfig({
  site: 'https://comptable77.fr',
  trailingSlash: 'always',
  build: {
    format: 'directory',
  },
  vite: {
    server: { proxy: metricsProxy() },
    preview: { proxy: metricsProxy() },
  },
});
