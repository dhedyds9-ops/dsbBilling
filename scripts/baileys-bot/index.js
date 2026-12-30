/* eslint-disable no-console */
'use strict';
/**
 * =============================================================================
 *   dsBilling - Self-Hosted WhatsApp Gateway (Baileys Multi-Device)
 *
 *   Ini adalah "kaki" Node.js untuk gateway WhatsApp milik dsBilling.
 *   SEMUA logika bisnis (bot command, template, anti-spam, riwayat pesan,
 *   broadcast) tetap ada di backend Laravel (Single Source of Truth).
 *   Proses ini hanya: koneksi WA + kirim pesan + forward pesan masuk.
 *
 *   Kontrak yang dipakai SAMA PERSIS dengan driver Laravel
 *   App\Services\Notifications\WhatsApp\Drivers\BaileysRestWaDriver:
 *
 *   OUTGOING (Laravel -> bot), auth: header "Authorization: Bearer <API_TOKEN>"
 *     POST /client/{session}/send-text      body {to, text}
 *     POST /client/{session}/send-image     body {to, imageUrl, caption}
 *     POST /client/{session}/send-document  body {to, documentUrl, fileName, caption}
 *     GET  /client/{session}/status         -> { status:'connected', user:{...} }
 *     GET  /health                          -> { ok:true, session, connected }
 *     `to` = nomor 62xxxx atau JID xxxx@s.whatsapp.net
 *     Balasan sukses: { ok:true, messageID:"..." }  |  gagal: HTTP 4xx/5xx {ok:false,error}
 *
 *   INCOMING (bot -> Laravel):
 *     POST {DSBILLING_BASE_URL}/api/whatsapp/webhook/baileys/{sigToken}
 *     body meniru bentuk Baileys asli: { key:{remoteJid,id,fromMe},
 *                                        pushName, message:{conversation}, messageTimestamp }
 *
 *   Fitur: QR login terminal · auto-reconnect · sesi tersimpan · anti-ban
 *          (rate limit per menit + cooldown per nomor + daily cap) yang
 *          dipersist ke disk agar tidak reset saat restart.
 *
 *   Instalasi:
 *     $ cd scripts/baileys-bot
 *     $ copy .env.example .env   (edit sesuai)
 *     $ npm install
 *     $ npm start                (scan QR)
 *
 *   Lihat README.md di folder ini untuk setup PM2 / systemd.
 * =============================================================================
 */
import 'dotenv/config';

import path from 'node:path';
import fs from 'node:fs';
import http from 'node:http';
import { fileURLToPath } from 'node:url';
import axios from 'axios';
import pino from 'pino';
import qrcode from 'qrcode-terminal';
import QRCode from 'qrcode';
import makeWASocket, {
  useMultiFileAuthState,
  DisconnectReason,
  fetchLatestBaileysVersion,
  makeCacheableSignalKeyStore,
  jidDecode,
  delay,
  getContentType,
} from '@whiskeysockets/baileys';

// Baileys 7.x ESM-only: __dirname tidak tersedia, direkonstruksi dari import.meta.url.
const __dirname = path.dirname(fileURLToPath(import.meta.url));

const logger = pino({ level: process.env.LOG_LEVEL || 'info' });

// ----------------------------------------------------------------------------
// ENV
// ----------------------------------------------------------------------------
const env = (k, d) => process.env[k] ?? d;
const DSBILLING_BASE_URL = String(env('DSBILLING_BASE_URL', 'http://localhost:8000')).replace(/\/+$/, '');
const DSBILLING_WEBHOOK_SIGTOKEN = String(env('DSBILLING_WEBHOOK_SIGTOKEN', ''));
const SESSION_NAME = String(env('SESSION_NAME', 'dsbilling'));
const SESSION_FOLDER = path.resolve(__dirname, String(env('SESSION_FOLDER', './auth_sessions')));
const API_TOKEN = String(env('API_TOKEN', ''));
const HTTP_HOST = String(env('HTTP_HOST', '127.0.0.1'));
const HTTP_PORT = Number(env('HTTP_PORT', 3000));
const MAX_MSG_PER_MINUTE = Number(env('MAX_MSG_PER_MINUTE', 60));
const BROADCAST_DELAY_MS = Number(env('BROADCAST_DELAY_MS', 1200));
const SAME_NUMBER_COOLDOWN_S = Number(env('SAME_NUMBER_COOLDOWN_S', 90));
const MAX_DAILY_PER_NUMBER = Number(env('MAX_DAILY_PER_NUMBER', 20));
const RATE_STATE_FILE = path.resolve(SESSION_FOLDER, `ratelimit-${SESSION_NAME}.json`);

if (!DSBILLING_WEBHOOK_SIGTOKEN || DSBILLING_WEBHOOK_SIGTOKEN.length < 16) {
  console.error('[CONFIG][FATAL] DSBILLING_WEBHOOK_SIGTOKEN minimal 16 karakter. Isi dengan substr(md5(APP_KEY_LARAVEL+\':baileys\'),0,24)');
  process.exit(1);
}

if (!fs.existsSync(SESSION_FOLDER)) fs.mkdirSync(SESSION_FOLDER, { recursive: true });

// ----------------------------------------------------------------------------
// RATE LIMIT (anti-ban) — dipersist supaya tidak reset saat restart
// ----------------------------------------------------------------------------
class SlidingWindow {
  constructor(windowMs = 60000, maxEvents = 60) { this.wMs = windowMs; this.max = maxEvents; this.bucket = []; }
  acquire(n = 1) {
    const now = Date.now();
    this.bucket = this.bucket.filter(t => t > now - this.wMs);
    if (this.bucket.length + n <= this.max) {
      for (let i = 0; i < n; i++) this.bucket.push(now);
      return true;
    }
    return false;
  }
  load(bucket) { const now = Date.now(); this.bucket = (bucket || []).filter(t => t > now - this.wMs); }
}
const globalPerMinute = new SlidingWindow(60000, MAX_MSG_PER_MINUTE);
const sentByNumber = new Map(); // phone -> {lastSentTs, todayCount, todayDate}

function loadRateState() {
  try {
    if (!fs.existsSync(RATE_STATE_FILE)) return;
    const s = JSON.parse(fs.readFileSync(RATE_STATE_FILE, 'utf8'));
    globalPerMinute.load(s.bucket);
    for (const [k, v] of Object.entries(s.numbers || {})) sentByNumber.set(k, v);
    logger.info('[RATE] state dipulihkan dari disk');
  } catch (e) { logger.warn({ err: String(e.message || e) }, '[RATE] gagal load state'); }
}
function saveRateState() {
  try {
    const numbers = {};
    for (const [k, v] of sentByNumber.entries()) numbers[k] = v;
    fs.writeFileSync(RATE_STATE_FILE, JSON.stringify({ bucket: globalPerMinute.bucket, numbers }));
  } catch (e) { logger.warn({ err: String(e.message || e) }, '[RATE] gagal simpan state'); }
}

/** normalisasi nomor Indonesia -> 628xxxxx (tanpa +, tanpa spasi) */
function normalizePhone(raw) {
  if (!raw) return '';
  let s = String(raw).replace(/[^0-9]/g, '');
  if (s.startsWith('62')) s = s;
  else if (s.startsWith('0')) s = '62' + s.slice(1);
  else if (s.startsWith('8')) s = '62' + s;
  else return s;
  return /^628[0-9]{8,14}$/.test(s) ? s : '';
}

/** cek boleh kirim? jika tidak, kembalikan alasan */
function canSendTo(phoneNorm, priorityHigh = false) {
  if (!phoneNorm) return { ok: false, reason: 'invalid_phone' };
  if (priorityHigh) return { ok: true };
  const now = Date.now();
  const per = sentByNumber.get(phoneNorm) ?? { lastSentTs: 0, todayCount: 0, todayDate: '' };
  const today = new Date().toISOString().slice(0, 10);
  if (per.todayDate !== today) { per.todayDate = today; per.todayCount = 0; }
  if (per.todayCount >= MAX_DAILY_PER_NUMBER) return { ok: false, reason: 'daily_cap' };
  if (per.lastSentTs + SAME_NUMBER_COOLDOWN_S * 1000 > now) return { ok: false, reason: 'cooldown' };
  if (!globalPerMinute.acquire(1)) return { ok: false, reason: 'throttled_minute' };
  return { ok: true, per };
}

function markSent(phoneNorm) {
  const today = new Date().toISOString().slice(0, 10);
  const n = sentByNumber.get(phoneNorm) ?? { lastSentTs: 0, todayCount: 0, todayDate: today };
  n.lastSentTs = Date.now();
  if (n.todayDate !== today) { n.todayDate = today; n.todayCount = 0; }
  n.todayCount += 1;
  sentByNumber.set(phoneNorm, n);
}

function decodeJid(jid) {
  if (!jid) return '';
  try {
    const d = jidDecode(jid);
    if (d) return d.user;
  } catch (_) { /* noop */ }
  return String(jid).split('@')[0] || '';
}

// ----------------------------------------------------------------------------
// FORWARD pesan masuk ke backend dsBilling (bentuk payload = Baileys asli)
// ----------------------------------------------------------------------------
let isConnected = false;
let meInfo = null;
let currentQr = null; // QR terakhir dari event connection.update (untuk pairing via UI)

async function forwardToBackend(jid, msgText, pushName, msgId) {
  const phone = normalizePhone(decodeJid(jid));
  if (!phone) return;
  const body = {
    key: { remoteJid: jid, id: msgId || '', fromMe: false },
    pushName: pushName || '',
    message: { conversation: msgText },
    messageTimestamp: Math.floor(Date.now() / 1000),
  };
  const url = `${DSBILLING_BASE_URL}/api/whatsapp/webhook/baileys/${DSBILLING_WEBHOOK_SIGTOKEN}`;
  const hdr = { 'Content-Type': 'application/json', 'x-wa-bot-session': SESSION_NAME };
  try {
    logger.debug({ phone, text_len: msgText.length }, '[dsBilling] forward incoming');
    await axios.post(url, body, { headers: hdr, timeout: 15000, validateStatus: () => true });
  } catch (e) {
    logger.warn({ err: String(e && e.message || e) }, '[dsBilling] forward gagal');
  }
}

// ----------------------------------------------------------------------------
// FALLBACK LOKAL — hanya bila backend dsBilling offline (mode maintenance)
//   Reply command sebenarnya (tagihan/status/bayar/gangguan) dihandle Laravel.
// ----------------------------------------------------------------------------
const HELP_TEXT = `🤖 Bot dsBilling (lokal fallback):
Perintah tersedia:
• tagihan  → Daftar tagihan aktif
• status   → Status koneksi & paket
• bayar    → Link pembayaran cepat
• gangguan → Buat tiket laporan
• bantuan  → Menu ini`;

function isLikelyCommand(text) {
  const t = text.toLowerCase().trim();
  return ['tagihan', 'bill', 'invoice', 'list', 'status', 'cekinet', 'ping', 'bayar', 'pay', 'payment', 'gangguan', 'tiket', 'trouble', 'lapor', 'bantuan', 'help', 'menu', 'halo', 'hallo', 'hi', 'test', 'p'].includes(t);
}

// ----------------------------------------------------------------------------
// HTTP API (dipakai oleh BaileysRestWaDriver) — tanpa express, router manual
// ----------------------------------------------------------------------------
function sendJson(res, code, obj) {
  const bodyStr = JSON.stringify(obj);
  res.writeHead(code, { 'Content-Type': 'application/json' });
  res.end(bodyStr);
}

/** validasi header Bearer terhadap API_TOKEN (aktif hanya bila API_TOKEN di-set) */
function isAuthorized(req) {
  if (!API_TOKEN) return true;
  const auth = String(req.headers['authorization'] || '');
  const token = auth.startsWith('Bearer ') ? auth.slice(7) : '';
  return token === API_TOKEN;
}

function targetJid(to) {
  const raw = String(to || '').trim();
  if (!raw) return '';
  if (raw.includes('@')) return raw;          // sudah JID (mis. grup / s.whatsapp.net)
  const p = normalizePhone(raw);
  return p ? `${p}@s.whatsapp.net` : '';
}

/**
 * Tunggu hingga websocket benar-benar terbuka sebelum mengirim.
 * Mencegah error "Connection Closed" (statusCode 428) saat pesan dikirim
 * tepat setelah connect / re-handshake (ws.isConnecting=true, ws.isOpen=false).
 * Bila properti internal `ws` tidak tersedia, jangan blokir pengiriman.
 */
async function waitSockReady(sock, timeoutMs = 8000) {
  if (!sock || !sock.ws || typeof sock.ws !== 'object') return true;
  const deadline = Date.now() + timeoutMs;
  do {
    if (sock.ws.isOpen) return true;
    await delay(200);
  } while (Date.now() < deadline);
  return !!sock.ws.isOpen;
}

async function handleOutgoing(sock, session, req, res) {
  if (session !== SESSION_NAME) return sendJson(res, 404, { ok: false, error: 'session_not_found' });

  // Auth Bearer (opsional: hanya bila API_TOKEN di-set)
  if (!isAuthorized(req)) return sendJson(res, 401, { ok: false, error: 'unauthorized' });

  if (!isConnected || !sock) return sendJson(res, 503, { ok: false, error: 'not_connected' });

  // Pastikan socket siap; bila belum, tunggu singkat lalu balas 503 (bukan 502)
  // agar Laravel menganggapnya "coba lagi", bukan kegagalan permanen.
  if (!(await waitSockReady(sock))) return sendJson(res, 503, { ok: false, error: 'socket_not_ready' });

  const route = req.url.replace(/^\/client\/[^/]+/, '');
  let body = '';
  await new Promise((resolve) => { req.on('data', (c) => { body += c; }); req.on('end', resolve); });
  let payload = {};
  if (body) { try { payload = JSON.parse(body); } catch (_) { return sendJson(res, 400, { ok: false, error: 'bad_json' }); } }

  const jid = targetJid(payload.to);
  if (!jid) return sendJson(res, 422, { ok: false, error: 'invalid_to' });

  const phone = normalizePhone(decodeJid(jid)) || decodeJid(jid);

  try {
    let content = null;
    if (route.startsWith('/send-text')) {
      const text = String(payload.text || '');
      if (!text) return sendJson(res, 422, { ok: false, error: 'invalid_text' });
      content = { text };
    } else if (route.startsWith('/send-image')) {
      const imageUrl = String(payload.imageUrl || '');
      if (!imageUrl) return sendJson(res, 422, { ok: false, error: 'invalid_imageUrl' });
      content = { image: { url: imageUrl }, caption: payload.caption || undefined };
    } else if (route.startsWith('/send-document')) {
      const documentUrl = String(payload.documentUrl || '');
      if (!documentUrl) return sendJson(res, 422, { ok: false, error: 'invalid_documentUrl' });
      content = {
        document: { url: documentUrl },
        fileName: String(payload.fileName || 'dokumen.pdf'),
        mimetype: 'application/octet-stream',
        caption: payload.caption || undefined,
      };
    } else {
      return sendJson(res, 404, { ok: false, error: 'unknown_endpoint' });
    }

    const check = canSendTo(phone, false);
    if (!check.ok) return sendJson(res, 429, { ok: false, error: check.reason, next_ready_in_ms: SAME_NUMBER_COOLDOWN_S * 1000 });

    await delay(BROADCAST_DELAY_MS);
    const result = await sock.sendMessage(jid, content);
    markSent(phone);
    logger.info({ jid, route }, '[OUT] terkirim');
    return sendJson(res, 200, { ok: true, messageID: result?.key?.id || '' });
  } catch (e) {
    logger.warn({ err: String(e.message || e), jid, route }, '[OUT] gagal');
    return sendJson(res, 502, { ok: false, error: String(e.message || e) });
  }
}

function startHttpServer(getSock) {
  const server = http.createServer(async (req, res) => {
    try {
      if (req.method === 'GET' && req.url === '/health') {
        return sendJson(res, 200, { ok: true, service: 'dsbilling-baileys-bot', session: SESSION_NAME, connected: isConnected });
      }
      const statusMatch = req.url.match(/^\/client\/([^/]+)\/status$/);
      if (req.method === 'GET' && statusMatch) {
        if (statusMatch[1] !== SESSION_NAME) return sendJson(res, 404, { ok: false, error: 'session_not_found' });
        return sendJson(res, 200, {
          status: isConnected ? 'connected' : 'disconnected',
          session: SESSION_NAME,
          user: meInfo ? { id: meInfo.id, name: meInfo.name } : null,
        });
      }
      // QR pairing untuk ditampilkan di UI dsBilling (dikunci Bearer API_TOKEN)
      const qrMatch = req.url.match(/^\/client\/([^/]+)\/qr$/);
      if (req.method === 'GET' && qrMatch) {
        if (qrMatch[1] !== SESSION_NAME) return sendJson(res, 404, { ok: false, error: 'session_not_found' });
        if (!isAuthorized(req)) return sendJson(res, 401, { ok: false, error: 'unauthorized' });
        if (isConnected) return sendJson(res, 200, { status: 'connected', session: SESSION_NAME });
        if (!currentQr) return sendJson(res, 200, { status: 'waiting', session: SESSION_NAME });
        let dataUrl = '';
        try { dataUrl = await QRCode.toDataURL(currentQr, { width: 320, margin: 1 }); } catch (_) { dataUrl = ''; }
        return sendJson(res, 200, { status: 'disconnected', session: SESSION_NAME, qr_image: dataUrl });
      }
      const outMatch = req.url.match(/^\/client\/([^/]+)\/(send-text|send-image|send-document)/);
      if (req.method === 'POST' && outMatch) {
        return await handleOutgoing(getSock(), outMatch[1], req, res);
      }
      return sendJson(res, 404, { ok: false, error: 'not_found' });
    } catch (e) {
      logger.warn({ err: String(e.message || e) }, '[HTTP] handler error');
      if (!res.headersSent) sendJson(res, 500, { ok: false, error: 'internal_error' });
    }
  });
  server.listen(HTTP_PORT, HTTP_HOST, () => logger.info(`[HTTP] listen http://${HTTP_HOST}:${HTTP_PORT} (session=${SESSION_NAME})`));
  return server;
}

// ----------------------------------------------------------------------------
// START Baileys Socket
// ----------------------------------------------------------------------------
async function start() {
  const { state, saveCreds } = await useMultiFileAuthState(path.join(SESSION_FOLDER, `baileys-session-${SESSION_NAME}`));
  const { version, isLatest } = await fetchLatestBaileysVersion().catch(() => ({ version: [2, 3000, 1015901439], isLatest: false }));
  logger.info({ version, isLatest }, `[WA] starting session=${SESSION_NAME}`);

  const sock = makeWASocket({
    version,
    auth: { creds: state.creds, keys: makeCacheableSignalKeyStore(state.keys, logger) },
    logger,
    generateHighQualityLinkPreview: false,
    syncFullHistory: false,
    patchMessageBeforeSending: (msg) => msg,
    shouldSyncHistoryMessage: () => false,
  });

  // PENTING: setiap kali socket dibuat (termasuk saat auto-reconnect), daftarkan
  // sebagai socket aktif. Tanpa ini, setelah reconnect HTTP handler masih memakai
  // socket lama yang sudah tertutup -> sendMessage gagal "Connection Closed".
  activeSock = sock;

  sock.ev.on('creds.update', saveCreds);

  // ---------------- CONNECTION MANAGER ----------------
  sock.ev.on('connection.update', (update) => {
    const { connection, lastDisconnect, qr } = update || {};
    if (qr) {
      currentQr = qr;
      console.log('\n┌─────────────────────────────────────────────────────┐');
      console.log('│      SCAN QR INI DENGAN HP WHATSAPP UTAMA ANDA       │');
      console.log('│  Setting → Perangkat Tertaut → Tautkan Perangkat     │');
      console.log('└─────────────────────────────────────────────────────┘');
      qrcode.generate(qr, { small: true });
      logger.info('[WA] QR baru dibuat — scan sebelum kedaluwarsa (~60 detik). Ketik Ctrl+C lalu `npm start` lagi untuk QR baru.');
    }
    if (connection === 'close') {
      isConnected = false;
      const statusCode = lastDisconnect?.error?.output?.statusCode;
      const shouldReconnect = statusCode !== DisconnectReason.loggedOut;
      logger.warn({ statusCode, reason: lastDisconnect?.error?.message }, '[WA] disconnected');
      if (shouldReconnect) {
        logger.info('[WA] auto reconnect in 5s...');
        setTimeout(start, 5000);
      } else {
        logger.error('[WA] LOGGED OUT. Hapus folder auth_sessions & scan ulang.');
        process.exit(0);
      }
    } else if (connection === 'open') {
      isConnected = true;
      currentQr = null;
      meInfo = sock.user ? { id: sock.user.id, name: sock.user.name } : null;
      logger.info(`[WA] TERHUBUNG session=${SESSION_NAME}`);
      logger.info(`[WA] endpoint webhook: ${DSBILLING_BASE_URL}/api/whatsapp/webhook/baileys/${'*'.repeat(8)}${DSBILLING_WEBHOOK_SIGTOKEN.slice(-4)}`);
    }
  });

  // ---------------- INCOMING MESSAGES ----------------
  sock.ev.on('messages.upsert', async (m) => {
    if (m.type !== 'notify') return;
    for (const msg of m.messages) {
      try {
        if (msg.key?.fromMe) continue; // abaikan pesan dari akun bot sendiri
        const jid = msg.key?.remoteJid;
        if (!jid || String(jid).endsWith('@g.us')) continue; // fokus private 1:1 (grup diabaikan)
        const type = getContentType(msg.message);
        if (type !== 'conversation' && type !== 'extendedTextMessage') continue;
        const text = type === 'conversation'
          ? String(msg.message?.conversation || '')
          : String(msg.message?.extendedTextMessage?.text || '');
        if (!text.trim()) continue;

        const pushName = String(msg.pushName || '');
        logger.info({ jid, preview: text.slice(0, 80), pushName }, '[IN]');

        // Presence "sedang mengetik" agar tampak natural seperti CS
        try { await sock.sendPresenceUpdate('composing', jid); } catch (_) {}
        await delay(300);

        // 1) Forward ke dsBilling Laravel (SSOT pemrosesan perintah)
        forwardToBackend(jid, text, pushName, msg.key?.id).catch(() => {});

        // 2) Fallback lokal: bila command + backend unreachable, balas bantuan minimal
        if (isLikelyCommand(text)) {
          try {
            await axios.get(`${DSBILLING_BASE_URL}/up`, { timeout: 3000 });
          } catch (_backendOffline) {
            const reply = /bantuan|help|menu|\?$/i.test(text) ? HELP_TEXT : 'ℹ️ Permintaan diterima. Sistem billing sedang maintenance, mohon coba beberapa saat lagi atau hubungi CS.';
            try {
              const p = normalizePhone(decodeJid(jid));
              const r = canSendTo(p, true);
              if (r.ok) {
                await sock.sendMessage(jid, { text: reply });
                markSent(p);
              }
            } catch (e) { logger.warn({ err: String(e.message || e) }, '[LOCAL-FALLBACK] reply fail'); }
          }
        }
        try { await sock.sendPresenceUpdate('paused', jid); } catch (_) {}
      } catch (err) {
        logger.warn({ err: String(err.message || err) }, '[IN] process error');
      }
    }
  });

  return sock;
}

// ----------------------------------------------------------------------------
// BOOTSTRAP
// ----------------------------------------------------------------------------
let activeSock = null;
loadRateState();
setInterval(saveRateState, 15000);
startHttpServer(() => activeSock);

// activeSock didaftarkan di dalam start() agar ikut ter-update saat auto-reconnect.
start().catch((err) => {
  console.error('[FATAL] start() gagal:', err);
  process.exit(1);
});

['SIGTERM', 'SIGINT'].forEach(sig => process.on(sig, () => {
  logger.info({ sig }, '[SHUTDOWN] bye');
  saveRateState();
  process.exit(0);
}));
