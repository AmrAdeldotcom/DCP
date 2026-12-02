#!/usr/bin/env node
'use strict';

const readline = require('node:readline');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const crypto = require('node:crypto');
const net = require('node:net');
const { chromium } = require('playwright-core');

const profileDir = process.env.DCP_BROWSER_PROFILE_DIR;
const executablePath = process.env.DCP_BROWSER_EXECUTABLE_PATH || chromium.executablePath();
const maxSnapshotChars = 24000;
const safeKeys = new Set([
  'Enter', 'Tab', 'Escape', 'Space', 'ArrowUp', 'ArrowDown', 'ArrowLeft',
  'ArrowRight', 'Home', 'End', 'PageUp', 'PageDown', 'Backspace', 'Delete'
]);

let context = null;
let activePage = null;
let chain = Promise.resolve();

function reply(id, result, error) {
  const message = error
    ? { id, error: { code: -32000, message: String(error.message || error).slice(0, 700) } }
    : { id, result };
  process.stdout.write(JSON.stringify(message) + '\n');
}

function safeUrl(raw) {
  try { const u = new URL(raw); return u.origin + u.pathname; } catch { return ''; }
}

function isPrivateHost(host) {
  const h = String(host || '').toLowerCase().replace('[', '').replace(']', '');
  if (h === 'localhost' || h.endsWith('.local') || h.endsWith('.internal') || h.endsWith('.lan') || h.endsWith('.home.arpa')) return true;
  const family = net.isIP(h);
  if (family === 4) {
    const p = h.split('.').map(Number);
    return p[0] === 0 || p[0] === 10 || p[0] === 127 || (p[0] === 169 && p[1] === 254) || (p[0] === 172 && p[1] >= 16 && p[1] <= 31) || (p[0] === 192 && p[1] === 168) || (p[0] === 100 && p[1] >= 64 && p[1] <= 127) || p[0] >= 224;
  }
  if (family === 6) return h === '::1' || h.startsWith('fc') || h.startsWith('fd') || h.startsWith('fe80:') || h.startsWith('::ffff:127.');
  return false;
}

function requirePage() {
  if (!context) throw new Error('DCP Browser is not started. Call browser.launch first.');
  if (!activePage || activePage.isClosed()) {
    const pages = context.pages();
    activePage = pages[pages.length - 1] || null;
  }
  if (!activePage) throw new Error('No active browser tab.');
  return activePage;
}

async function uniqueLocator(locator, label) {
  const count = await locator.count();
  if (count !== 1) throw new Error(label + ' matched ' + count + ' elements; use a more specific accessible role/name.');
  if (!(await locator.isVisible())) throw new Error(label + ' is not visible.');
  return locator;
}

async function rejectSensitive(locator, accessibleLabel = '') {
  const details = await locator.evaluate(el => ({
    tag: String(el.tagName || '').toLowerCase(),
    type: String(el.getAttribute('type') || '').toLowerCase(),
    autocomplete: String(el.getAttribute('autocomplete') || '').toLowerCase(),
    associatedLabel: String(el.labels && el.labels[0] ? el.labels[0].innerText : '')
  }));
  const sensitiveName = [accessibleLabel, details.associatedLabel, await locator.getAttribute('name').catch(() => ''), await locator.getAttribute('id').catch(() => ''), await locator.getAttribute('placeholder').catch(() => ''), await locator.getAttribute('aria-label').catch(() => '')].join(' ');
  if (details.type === 'password' || ['current-password', 'new-password', 'one-time-code', 'cc-number', 'cc-csc'].includes(details.autocomplete) || /password|passcode|otp|one.?time.?code|verification.?code|security.?code|secret|credit.?card|cvv|cvc/i.test(sensitiveName)) {
    throw new Error('Credential and verification-code fields are blocked by DCP Browser. The owner must enter them manually until an explicit owner-approved handoff flow is implemented.');
  }
  return details;
}

async function run(method, params = {}) {
  switch (method) {
    case 'browser.launch': {
      if (context) return { started: true, already_running: true, tabs: context.pages().length };
      if (!profileDir || !path.isAbsolute(profileDir)) throw new Error('DCP_BROWSER_PROFILE_DIR must be an absolute owner-managed profile path.');
      if (!executablePath || !fs.existsSync(executablePath)) throw new Error('DCP_BROWSER_EXECUTABLE_PATH does not point to an installed browser.');
      fs.mkdirSync(profileDir, { recursive: true, mode: 0o700 });
      context = await chromium.launchPersistentContext(profileDir, {
        executablePath,
        headless: false,
        viewport: { width: 1440, height: 900 },
        args: ['--no-first-run', '--no-default-browser-check'],
        acceptDownloads: false
      });
      const allowPrivate = process.env.DCP_BROWSER_ALLOW_PRIVATE_NETWORKS === 'true';
      await context.route('**/*', async route => {
        try {
          const u = new URL(route.request().url());
          if (!['http:', 'https:'].includes(u.protocol) || (!allowPrivate && isPrivateHost(u.hostname))) return route.abort('blockedbyclient');
          return route.continue();
        } catch { return route.abort('blockedbyclient'); }
      });
      activePage = context.pages()[0] || await context.newPage();
      context.on('page', page => { activePage = page; });
      return { started: true, tabs: context.pages().length, profile: 'DCP-managed isolated profile' };
    }
    case 'browser.status': {
      if (!context) return { started: false, tabs: 0 };
      const pages = context.pages();
      const active = activePage && !activePage.isClosed() ? activePage : (pages[pages.length - 1] || null);
      activePage = active;
      return {
        started: true,
        tabs: pages.length,
        active: active ? { url: safeUrl(active.url()), title: await active.title().catch(() => '') } : null
      };
    }
    case 'browser.tabs': {
      if (!context) return { tabs: [] };
      const pages = context.pages();
      const tabs = [];
      for (let i = 0; i < pages.length; i++) {
        tabs.push({ index: i, url: safeUrl(pages[i].url()), title: await pages[i].title().catch(() => '') });
      }
      return { tabs };
    }
    case 'browser.navigate': {
      const page = requirePage();
      const url = new URL(String(params.url || ''));
      if (!['http:', 'https:'].includes(url.protocol)) throw new Error('Only HTTP and HTTPS navigation is allowed.');
      const response = await page.goto(url.href, { waitUntil: 'domcontentloaded', timeout: 30000 });
      return { url: safeUrl(page.url()), title: await page.title(), status: response ? response.status() : null };
    }
    case 'browser.snapshot': {
      const page = requirePage();
      const rawSnapshot = await page.locator('body').ariaSnapshot({ timeout: 10000 }).catch(async () => await page.locator('body').innerText({ timeout: 10000 }));
      const snapshot = String(rawSnapshot || '').replace(/^(\s*-\s*(?:textbox|searchbox|combobox|spinbutton)\s+"[^"]+"):\s*.*$/gm, '$1: [value hidden]');
      return {
        url: safeUrl(page.url()),
        title: await page.title(),
        snapshot: snapshot.slice(0, maxSnapshotChars),
        truncated: snapshot.length > maxSnapshotChars
      };
    }
    case 'browser.click': {
      const page = requirePage();
      const role = String(params.role || 'button');
      const name = String(params.name || '');
      if (!name) throw new Error('Accessible element name is required.');
      const locator = await uniqueLocator(page.getByRole(role, { name, exact: true }), role + ' "' + name + '"');
      await locator.click({ timeout: 12000 });
      return { clicked: true, role, name, url: safeUrl(page.url()), title: await page.title() };
    }
    case 'browser.fill': {
      const page = requirePage();
      const label = String(params.label || '');
      const value = String(params.value ?? '');
      if (!label) throw new Error('Accessible label is required.');
      const locator = await uniqueLocator(page.getByLabel(label, { exact: true }), 'field "' + label + '"');
      const details = await rejectSensitive(locator, label);
      if (!['input', 'textarea', 'select'].includes(details.tag)) throw new Error('Target is not a supported form field.');
      await locator.fill(value, { timeout: 12000 });
      return { filled: true, label, url: safeUrl(page.url()) };
    }
    case 'browser.type': {
      const page = requirePage();
      const locator = await uniqueLocator(page.locator(':focus'), 'focused field');
      await rejectSensitive(locator);
      await locator.pressSequentially(String(params.text || ''), { timeout: 12000 });
      return { typed: true, url: safeUrl(page.url()) };
    }
    case 'browser.press': {
      const page = requirePage();
      const key = String(params.key || '');
      if (!safeKeys.has(key)) throw new Error('This key is not allowed by the initial DCP Browser key policy.');
      await page.keyboard.press(key);
      return { pressed: key, url: safeUrl(page.url()) };
    }
    case 'browser.screenshot': {
      const page = requirePage();
      const masks = ['input[type="password"]', 'input[autocomplete="one-time-code"]', 'input[autocomplete^="cc-"]', 'input[name*="otp" i]', 'input[id*="otp" i]', 'input[name*="card" i]', 'input[id*="card" i]', 'input[name*="cvv" i]', 'input[id*="cvv" i]', 'input[name*="cvc" i]', 'input[id*="cvc" i]', 'input[placeholder*="verification" i]', 'input[placeholder*="security code" i]'].map(selector => page.locator(selector));
      const bytes = await page.screenshot({ type: 'png', fullPage: false, animations: 'disabled', mask: masks });
      if (params.metadata_only === true) return { screenshot_bytes: bytes.length, mime_type: 'image/png', url: safeUrl(page.url()), title: await page.title() };
      return { image_base64: bytes.toString('base64'), mime_type: 'image/png', url: safeUrl(page.url()), title: await page.title() };
    }
    case 'browser.close': {
      if (context) await context.close();
      context = null;
      activePage = null;
      return { closed: true };
    }
    default:
      throw new Error('Unknown DCP Browser method: ' + method);
  }
}

async function shutdown() {
  try { if (context) await context.close(); } catch {}
  context = null;
  activePage = null;
}

if (process.env.DCP_BROWSER_BRIDGE_MODE === 'http') {
  const port = Number(process.env.DCP_BROWSER_BRIDGE_PORT || 60778);
  const expectedToken = String(process.env.DCP_BROWSER_BRIDGE_TOKEN || '');
  if (!Number.isInteger(port) || port < 1024 || port > 65535 || expectedToken.length < 32) {
    process.stderr.write('DCP Browser Bridge requires a valid loopback port and 32+ character internal token.\n');
    process.exit(2);
  }
  const authorized = req => {
    const header = String(req.headers.authorization || '');
    if (!header.startsWith('Bearer ')) return false;
    const supplied = Buffer.from(header.slice(7));
    const expected = Buffer.from(expectedToken);
    return supplied.length === expected.length && crypto.timingSafeEqual(supplied, expected);
  };
  const sendJson = (res, status, payload) => {
    const body = Buffer.from(JSON.stringify(payload));
    res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8', 'Content-Length': body.length, 'Cache-Control': 'no-store' });
    res.end(body);
  };
  const server = http.createServer(async (req, res) => {
    if (req.socket.remoteAddress !== '127.0.0.1' && req.socket.remoteAddress !== '::1' && req.socket.remoteAddress !== '::ffff:127.0.0.1') {
      return sendJson(res, 403, { error: { message: 'Loopback clients only.' } });
    }
    if (!authorized(req)) return sendJson(res, 401, { error: { message: 'Unauthorized.' } });
    if (req.method === 'GET' && req.url === '/health') {
      return sendJson(res, 200, { ok: true, browser_started: Boolean(context), tabs: context ? context.pages().length : 0 });
    }
    if (req.method === 'POST' && req.url === '/shutdown') {
      sendJson(res, 200, { ok: true, shutting_down: true });
      await shutdown();
      server.close(() => process.exit(0));
      setTimeout(() => process.exit(0), 1500).unref();
      return;
    }
    if (req.method !== 'POST' || req.url !== '/v1/execute') return sendJson(res, 404, { error: { message: 'Not found.' } });
    let raw = '';
    try {
      for await (const chunk of req) {
        raw += chunk.toString('utf8');
        if (raw.length > 1024 * 1024) return sendJson(res, 413, { error: { message: 'Request exceeds 1 MiB.' } });
      }
      const request = JSON.parse(raw);
      const task = chain.then(() => run(String(request.method || ''), request.params || {}));
      chain = task.catch(() => {});
      const result = await task;
      return sendJson(res, 200, { id: request.id ?? null, result });
    } catch (error) {
      return sendJson(res, 200, { error: { code: -32000, message: String(error.message || error).slice(0, 700) } });
    }
  });
  server.listen(port, '127.0.0.1', () => process.stderr.write('DCP Browser Bridge listening on 127.0.0.1:' + port + '\n'));
  const parentPid = Number(process.env.DCP_BROWSER_PARENT_PID || 0);
  if (parentPid > 0) {
    const parentWatch = setInterval(() => {
      try { process.kill(parentPid, 0); }
      catch { shutdown().finally(() => server.close(() => process.exit(0))); }
    }, 5000);
    parentWatch.unref();
  }
  process.on('SIGTERM', async () => { await shutdown(); server.close(() => process.exit(0)); setTimeout(() => process.exit(0), 1500).unref(); });
  process.on('SIGINT', async () => { await shutdown(); server.close(() => process.exit(0)); setTimeout(() => process.exit(0), 1500).unref(); });
} else {
  const rl = readline.createInterface({ input: process.stdin, crlfDelay: Infinity, terminal: false });
  rl.on('line', line => {
    chain = chain.then(async () => {
      let request;
      try {
        request = JSON.parse(line);
        const result = await run(String(request.method || ''), request.params || {});
        reply(request.id ?? null, result, null);
      } catch (error) {
        reply(request && request.id !== undefined ? request.id : null, null, error);
      }
    });
  });
  rl.on('close', shutdown);
  process.on('SIGTERM', async () => { await shutdown(); process.exit(0); });
  process.on('SIGINT', async () => { await shutdown(); process.exit(0); });
}
