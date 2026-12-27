import type { Config, Context } from '@netlify/functions';

const METRICS_ORIGIN = 'https://umami.doknets.fr';

function visitorIp(req: Request, context: Context): string {
  const forwarded = req.headers.get('x-forwarded-for');
  if (forwarded) {
    const first = forwarded.split(',')[0]?.trim();
    if (first) return first;
  }
  return context.ip || '';
}

function copyHeader(from: Headers, to: Headers, name: string) {
  const value = from.get(name);
  if (value) to.set(name, value);
}

export default async (req: Request, context: Context) => {
  const path = new URL(req.url).pathname.replace(/\/$/, '') || '/';
  const method = req.method.toUpperCase();

  let upstreamPath = '';
  if (path === '/m/s.js' && (method === 'GET' || method === 'HEAD')) {
    upstreamPath = '/script.js';
  } else if (path === '/m/api/send' && method === 'POST') {
    upstreamPath = '/api/send';
  } else {
    return new Response('Not found', { status: 404 });
  }

  const headers = new Headers();
  copyHeader(req.headers, headers, 'accept');
  copyHeader(req.headers, headers, 'user-agent');
  copyHeader(req.headers, headers, 'accept-language');
  copyHeader(req.headers, headers, 'content-type');
  copyHeader(req.headers, headers, 'x-umami-website-id');
  copyHeader(req.headers, headers, 'x-umami-hostname');
  copyHeader(req.headers, headers, 'x-umami-cache');

  const ip = visitorIp(req, context);
  if (ip) {
    headers.set('x-forwarded-for', ip);
    headers.set('x-real-ip', ip);
  }

  const upstream = await fetch(`${METRICS_ORIGIN}${upstreamPath}`, {
    method: method === 'HEAD' ? 'GET' : method,
    headers,
    body: method === 'POST' ? await req.arrayBuffer() : undefined,
    redirect: 'manual',
  });

  const responseHeaders = new Headers();
  const contentType = upstream.headers.get('content-type');
  if (contentType) responseHeaders.set('content-type', contentType);
  responseHeaders.set(
    'cache-control',
    path === '/m/s.js' ? 'public, max-age=86400' : 'no-store'
  );
  responseHeaders.set('x-content-type-options', 'nosniff');

  return new Response(method === 'HEAD' ? null : upstream.body, {
    status: upstream.status,
    headers: responseHeaders,
  });
};

export const config: Config = {
  path: ['/m/s.js', '/m/api/send', '/m/api/send/'],
  method: ['GET', 'HEAD', 'POST'],
};
