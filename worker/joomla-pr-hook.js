/**
 * Telegram -> GitHub bridge for pr-test-bot.
 *
 * Telegram sends every update here. The update goes into Workers KV and the
 * workflow is woken up with only the KV key, so message text never lands in the
 * event payload of the (public) repository.
 */

const SECRET_HEADER = 'X-Telegram-Bot-Api-Secret-Token';
const PENDING_PREFIX = '/pending/';
const GITHUB_WEBHOOK_PATH = '/github-webhook';

export default {
  async fetch(request, env) {
    const url = new URL(request.url);

    if (request.method === 'GET' && url.pathname.startsWith(PENDING_PREFIX)) {
      return fetchPending(request, env, url);
    }

    if (request.method === 'POST' && url.pathname === GITHUB_WEBHOOK_PATH) {
      return receiveGitHubWebhook(request, env);
    }

    if (request.method !== 'POST') {
      return new Response('ok');
    }

    if (request.headers.get(SECRET_HEADER) !== env.TELEGRAM_SECRET) {
      return new Response('forbidden', { status: 403 });
    }

    const update = await request.text();
    const key = crypto.randomUUID().replace(/-/g, '');

    await env.UPDATES.put(key, update, { expirationTtl: 3600 });

    const response = await fetch(`https://api.github.com/repos/${env.REPO}/dispatches`, {
      method: 'POST',
      headers: {
        'Authorization': `Bearer ${env.GH_TOKEN}`,
        'Accept': 'application/vnd.github+json',
        'User-Agent': 'pr-bot-hook',
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({ event_type: 'telegram', client_payload: { key } }),
    });

    if (!response.ok) {
      const detail = await response.text();
      await env.UPDATES.delete(key);

      // A non-2xx answer makes Telegram retry, so the update is not lost.
      return new Response(`dispatch failed: ${response.status} ${detail}`, { status: 502 });
    }

    return new Response('ok', { status: 200 });
  },

  async scheduled(controller, env, ctx) {
    ctx.waitUntil(triggerGitHubPoll(env));
  },
};

async function fetchPending(request, env, url) {
  if (request.headers.get('X-Bot-Secret') !== env.BOT_SECRET) {
    return new Response('forbidden', { status: 403 });
  }

  const key = url.pathname.slice(PENDING_PREFIX.length);
  const stored = await env.UPDATES.get(key);

  if (stored === null) {
    return new Response('not found', { status: 404 });
  }

  await env.UPDATES.delete(key);

  return new Response(stored, {
    headers: { 'Content-Type': 'application/json; charset=utf-8' },
  });
}

async function receiveGitHubWebhook(request, env) {
  if (!env.GITHUB_WEBHOOK_SECRET) {
    return new Response('not configured', { status: 503 });
  }

  const raw = await request.text();
  const signature = request.headers.get('X-Hub-Signature-256') || '';
  const expected = await hmacSignature(raw, env.GITHUB_WEBHOOK_SECRET);

  if (!constantTimeEqual(signature, expected)) {
    return new Response('forbidden', { status: 403 });
  }

  const event = request.headers.get('X-GitHub-Event') || '';
  const delivery = request.headers.get('X-GitHub-Delivery') || '';
  const key = crypto.randomUUID().replace(/-/g, '');

  await env.UPDATES.put(key, JSON.stringify({
    github_event: JSON.parse(raw),
    event,
    delivery,
  }), { expirationTtl: 3600 });

  const response = await dispatch(env, 'github', key);

  if (!response.ok) {
    await env.UPDATES.delete(key);
    return new Response('dispatch failed', { status: 502 });
  }

  return new Response('ok', { status: 200 });
}

async function triggerGitHubPoll(env) {
  return fetch('https://api.github.com/repos/' + env.REPO + '/actions/workflows/github-poll.yml/dispatches', {
    method: 'POST',
    headers: {
      'Authorization': 'Bearer ' + env.GH_TOKEN,
      'Accept': 'application/vnd.github+json',
      'User-Agent': 'pr-bot-hook',
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({ ref: 'main', inputs: { poll_github: 'true' } }),
  });
}

async function dispatch(env, eventType, key) {
  return fetch(`https://api.github.com/repos/${env.REPO}/dispatches`, {
    method: 'POST',
    headers: {
      'Authorization': `Bearer ${env.GH_TOKEN}`,
      'Accept': 'application/vnd.github+json',
      'User-Agent': 'pr-bot-hook',
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({ event_type: eventType, client_payload: { key } }),
  });
}

async function hmacSignature(value, secret) {
  const key = await crypto.subtle.importKey(
    'raw',
    // Tolerate an accidental leading/trailing newline when the secret is copied
    // between GitHub and the Worker; GitHub signs the trimmed intended value.
    new TextEncoder().encode((secret || '').trim()),
    { name: 'HMAC', hash: 'SHA-256' },
    false,
    ['sign']
  );
  const digest = await crypto.subtle.sign('HMAC', key, new TextEncoder().encode(value));
  const hex = [...new Uint8Array(digest)].map((byte) => byte.toString(16).padStart(2, '0')).join('');

  return `sha256=${hex}`;
}

function constantTimeEqual(left, right) {
  if (left.length !== right.length) return false;

  let result = 0;
  for (let index = 0; index < left.length; index += 1) {
    result |= left.charCodeAt(index) ^ right.charCodeAt(index);
  }

  return result === 0;
}
