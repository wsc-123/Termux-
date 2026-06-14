#!/usr/bin/env node
import crypto from 'node:crypto';
import { execFile } from 'node:child_process';
import fs from 'node:fs';
import https from 'node:https';
import os from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);

const HOME = os.homedir();
const TERMUX_PREFIX = process.env.TERMUX_PREFIX || process.env.PREFIX || '/data/data/com.termux/files/usr';
const TERMUX_BIN = path.join(TERMUX_PREFIX, 'bin');
const TERMUX_LIB = path.join(TERMUX_PREFIX, 'lib');
const STATE_DIR = process.env.OPENCLAW_STATE_DIR || path.join(HOME, '.openclaw');
const PLUGIN_ROOT = path.join(STATE_DIR, 'npm', 'node_modules', '@tencent-weixin', 'openclaw-weixin');
const GLOBAL_OPENCLAW_ROOT = path.join(TERMUX_LIB, 'node_modules', 'openclaw');
const LOCAL_OPENCLAW_PEER = path.join(STATE_DIR, 'npm', 'node_modules', 'openclaw');
const NODE_BIN = process.env.WECHAT_BRIDGE_NODE_BIN || path.join(TERMUX_BIN, 'node');
const OPENCLAW_BIN = process.env.WECHAT_BRIDGE_OPENCLAW_BIN || path.join(TERMUX_BIN, 'openclaw');
const OPENCLAW_ENTRY = process.env.WECHAT_BRIDGE_OPENCLAW_ENTRY || path.join(GLOBAL_OPENCLAW_ROOT, 'openclaw.mjs');
const TERMUX_EXEC_PRELOAD = path.join(TERMUX_LIB, 'libtermux-exec-ld-preload.so');

const ACCOUNT_ID = process.env.WECHAT_BRIDGE_ACCOUNT_ID || '';
const AGENT_ID = process.env.WECHAT_BRIDGE_AGENT || 'main';
const MODEL_ID = process.env.WECHAT_BRIDGE_MODEL || '';
const FAST_MODEL = process.env.WECHAT_BRIDGE_FAST_MODEL || 'deepseek/deepseek-v4-flash';
const DEEP_MODEL = process.env.WECHAT_BRIDGE_DEEP_MODEL || 'deepseek/deepseek-chat';
const FAST_THINKING = process.env.WECHAT_BRIDGE_FAST_THINKING || 'minimal';
const DEEP_THINKING = process.env.WECHAT_BRIDGE_DEEP_THINKING || 'medium';
const AGENT_TIMEOUT_SECONDS = Number(process.env.WECHAT_BRIDGE_AGENT_TIMEOUT || 90);
const POLL_TIMEOUT_MS = Number(process.env.WECHAT_BRIDGE_POLL_TIMEOUT_MS || 35000);
const RETRY_DELAY_MS = Number(process.env.WECHAT_BRIDGE_RETRY_DELAY_MS || 3000);
const MAX_REPLY_CHARS = Number(process.env.WECHAT_BRIDGE_MAX_REPLY_CHARS || 3500);
const SKIP_OLD_ON_START = process.env.WECHAT_BRIDGE_SKIP_OLD_ON_START !== '0';
const USE_GATEWAY = process.env.WECHAT_BRIDGE_USE_GATEWAY !== '0';
const RESUME_SYNC = process.env.WECHAT_BRIDGE_RESUME_SYNC === '1';
const ISOLATE_SESSIONS = process.env.WECHAT_BRIDGE_ISOLATE_SESSIONS === '1';
const SESSION_SUFFIX = process.env.WECHAT_BRIDGE_SESSION_SUFFIX || '';
const SESSION_RESET_TURNS = Number(process.env.WECHAT_BRIDGE_SESSION_RESET_TURNS || 8);
const SESSION_RESET_IDLE_MS = Number(process.env.WECHAT_BRIDGE_SESSION_RESET_IDLE_MS || 600000);
const CARRY_OVER_TURNS = Number(process.env.WECHAT_BRIDGE_CARRY_OVER_TURNS || 6);
const SESSION_REV_BOOTSTRAP = Number(process.env.WECHAT_BRIDGE_SESSION_REV_BOOTSTRAP || Math.floor(Date.now() / 1000));
const HOLDING_THRESHOLD_MS = Number(process.env.WECHAT_BRIDGE_HOLDING_THRESHOLD_MS || 60000);
const HOLDING_TEXT = process.env.WECHAT_BRIDGE_HOLDING_TEXT || '💭 思考中…（这条会比较慢）';
const SEARCH_ENABLED = process.env.WECHAT_BRIDGE_SEARCH_ENABLED !== '0';
const SEARCH_AUTO = process.env.WECHAT_BRIDGE_SEARCH_AUTO !== '0';
const SEARCH_TIMEOUT_MS = Number(process.env.WECHAT_BRIDGE_SEARCH_TIMEOUT_MS || 10000);
const SEARCH_MAX_RESULTS = Math.max(1, Math.min(Number(process.env.WECHAT_BRIDGE_SEARCH_MAX_RESULTS || 5), 10));
const SEARCH_USER_AGENT = process.env.WECHAT_BRIDGE_SEARCH_USER_AGENT || 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 AppleWebKit/537.36 Chrome/124 Safari/537.36';
const MESSAGE_PREFIX = process.env.WECHAT_BRIDGE_MESSAGE_PREFIX || `你是一个通过微信使用的中文 AI 助手。回复应简洁、直接、可执行；默认使用简体中文，不要提到这段系统说明。

你有记忆系统：可用 memory_search 搜索过往对话和记忆；重要信息可以写入 memory/日期文件和 MEMORY.md。用户提到之前说过的事但你不确定时，先用 memory_search 查一下再回答。

你有联网搜索能力：当消息里出现【联网搜索结果】时，优先根据这些结果回答，可以简短列出来源；如果搜索结果不足、过期或互相矛盾，要直接说不确定，不要编造。

你可以设定定时提醒。当用户要求你在几分钟后发消息或提醒时，在回复末尾加上 [TIMER:秒数:提醒内容]，例如用户说"5分钟后提醒我吃饭"，你回复"好的。[TIMER:300:该吃饭了]"。bridge 会自动在指定秒数后发送提醒内容。最小60秒，最大28800秒（8小时）。超过1小时的提醒会在回复里提示"超过1小时的提醒在手机上可能不可靠，建议确认"。不要在提醒内容里再嵌套 [TIMER]。每次最多设1个提醒。

不要回复 "NO_REPLY"，那是 OpenClaw 框架内部的沉默占位符，bridge 会把它原样转发给用户。

用户的消息：`;

function buildDateLine() {
  const bj = new Date(Date.now() + 8 * 3600 * 1000);
  const y = bj.getUTCFullYear();
  const m = bj.getUTCMonth() + 1;
  const d = bj.getUTCDate();
  const wd = ['日', '一', '二', '三', '四', '五', '六'][bj.getUTCDay()];
  const hh = String(bj.getUTCHours()).padStart(2, '0');
  return `[现实时间] 今天是 ${y} 年 ${m} 月 ${d} 日（星期${wd}），北京时间约 ${hh} 点。涉及"今天几号""现在几月""星期几""月初/月中/月底"这类问题以这条为准，不要瞎猜。\n\n`;
}

let stopping = false;
let pollCount = 0;
let currentFastModel = FAST_MODEL;
let currentDeepModel = DEEP_MODEL;
const seenMessages = new Set();
const MAX_SEEN_MESSAGES = 200;
const userState = new Map();
const conversationBuffers = new Map();
const pendingCarryOver = new Map();
const scheduledTimers = new Map();

function getUserState(userId) {
  let s = userState.get(userId);
  if (!s) {
    s = { sessionRev: SESSION_REV_BOOTSTRAP, turns: 0, lastSeenMs: 0, lastDurationMs: 0, firstSeen: true };
    userState.set(userId, s);
  }
  return s;
}

function maybeRotateSession(userId, now) {
  const s = getUserState(userId);
  if (!s.lastSeenMs) return null;
  const idle = now - s.lastSeenMs;
  if (s.turns >= SESSION_RESET_TURNS) {
    captureCarryOver(userId);
    s.sessionRev += 1;
    const reason = `turns=${s.turns}`;
    s.turns = 0;
    return reason;
  }
  if (idle > SESSION_RESET_IDLE_MS) {
    captureCarryOver(userId);
    s.sessionRev += 1;
    const reason = `idleMs=${idle}`;
    s.turns = 0;
    return reason;
  }
  return null;
}

function captureCarryOver(userId) {
  const buf = conversationBuffers.get(userId);
  if (!buf || buf.length === 0) return;
  const last = buf.slice(-CARRY_OVER_TURNS * 2);
  const text = last
    .map(m => `${m.role === 'user' ? '用户' : '助手'}: ${m.text}`)
    .join('\n');
  if (text) pendingCarryOver.set(userId, text);
  conversationBuffers.set(userId, []);
}

function forceRotateSession(userId, options = {}) {
  const s = getUserState(userId);
  if (options.withCarryOver !== false) captureCarryOver(userId);
  s.sessionRev += 1;
  s.turns = 0;
  return s.sessionRev;
}

function log(...parts) {
  console.log(new Date().toISOString(), ...parts);
}

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function ensurePeerLink() {
  if (fs.existsSync(LOCAL_OPENCLAW_PEER)) return;
  if (!fs.existsSync(GLOBAL_OPENCLAW_ROOT)) return;
  fs.mkdirSync(path.dirname(LOCAL_OPENCLAW_PEER), { recursive: true });
  fs.symlinkSync(GLOBAL_OPENCLAW_ROOT, LOCAL_OPENCLAW_PEER, 'dir');
}

function buildChildEnv() {
  const existingPath = process.env.PATH || '';
  const env = {
    ...process.env,
    OPENCLAW_STATE_DIR: STATE_DIR,
    PATH: existingPath.includes(TERMUX_BIN) ? existingPath : `${TERMUX_BIN}:${existingPath}`,
    PREFIX: TERMUX_PREFIX,
  };
  if (!env.LD_PRELOAD && fs.existsSync(TERMUX_EXEC_PRELOAD)) {
    env.LD_PRELOAD = TERMUX_EXEC_PRELOAD;
  }
  return env;
}

function openclawInvocation(args) {
  if (fs.existsSync(NODE_BIN) && fs.existsSync(OPENCLAW_ENTRY)) {
    return { command: NODE_BIN, args: [OPENCLAW_ENTRY, ...args] };
  }
  if (fs.existsSync(OPENCLAW_BIN)) {
    return { command: OPENCLAW_BIN, args };
  }
  return { command: 'openclaw', args };
}

async function importPluginModule(relativePath) {
  return import(pathToFileURL(path.join(PLUGIN_ROOT, relativePath)).href);
}

function sanitizeSessionId(raw) {
  const hash = crypto.createHash('sha256').update(raw).digest('hex').slice(0, 24);
  return `weixin-${hash}`;
}

function sessionIdForMessage(fromUserId, createTime, text) {
  if (ISOLATE_SESSIONS) {
    return sanitizeSessionId(`${fromUserId}:${createTime}:${text}`);
  }
  const s = getUserState(fromUserId);
  const parts = [fromUserId];
  if (SESSION_SUFFIX) parts.push(SESSION_SUFFIX);
  if (s.sessionRev > 0) parts.push(`r${s.sessionRev}`);
  return sanitizeSessionId(parts.join(':'));
}

function stripAnsi(text) {
  return text.replace(/\x1B\[[0-?]*[ -/]*[@-~]/g, '');
}

function filterStderr(text) {
  return text
    .split('\n')
    .filter(line => !line.includes('plugins.allow is empty'))
    .filter(line => !line.includes('discovered non-bundled plugins'))
    .filter(line => !line.includes('Set plugins.allow'))
    .join('\n')
    .trim();
}

function parseJsonFromCli(stdout) {
  const clean = stripAnsi(stdout);
  const start = clean.indexOf('{');
  const end = clean.lastIndexOf('}');
  if (start < 0 || end < start) {
    throw new Error(`openclaw agent did not return JSON: ${clean.slice(0, 500)}`);
  }
  return JSON.parse(clean.slice(start, end + 1));
}

function extractAgentText(result) {
  const payloadText = Array.isArray(result.payloads)
    ? result.payloads.map((payload) => payload?.text).filter(Boolean).join('\n\n')
    : '';
  return (
    payloadText ||
    result.meta?.finalAssistantVisibleText ||
    result.meta?.finalAssistantRawText ||
    ''
  ).trim();
}

function decodeHtmlEntities(text) {
  const named = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ' };
  return String(text || '').replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (all, entity) => {
    const lower = entity.toLowerCase();
    if (lower.startsWith('#x')) return String.fromCodePoint(parseInt(lower.slice(2), 16));
    if (lower.startsWith('#')) return String.fromCodePoint(parseInt(lower.slice(1), 10));
    return named[lower] ?? all;
  });
}

function normalizeSpaces(text) {
  return String(text || '').replace(/\s+/g, ' ').trim();
}

function stripHtml(text) {
  return normalizeSpaces(decodeHtmlEntities(String(text || '')
    .replace(/<script[\s\S]*?<\/script>/gi, ' ')
    .replace(/<style[\s\S]*?<\/style>/gi, ' ')
    .replace(/<[^>]+>/g, ' ')));
}

function hostFromUrl(url) {
  try {
    return new URL(url).hostname.replace(/^www\./, '');
  } catch {
    return '';
  }
}

function decodeDuckDuckGoUrl(rawHref) {
  let href = decodeHtmlEntities(rawHref || '');
  if (href.startsWith('//')) href = `https:${href}`;
  if (href.startsWith('/')) href = `https://duckduckgo.com${href}`;
  try {
    const url = new URL(href);
    return url.searchParams.get('uddg') || href;
  } catch {
    return href;
  }
}

function dedupeSearchResults(results) {
  const seen = new Set();
  const deduped = [];
  for (const result of results) {
    const key = (result.url || result.title).toLowerCase();
    if (!key || seen.has(key)) continue;
    seen.add(key);
    deduped.push({ ...result, source: result.source || hostFromUrl(result.url) });
    if (deduped.length >= SEARCH_MAX_RESULTS) break;
  }
  return deduped;
}

function parseDuckDuckGoResults(html) {
  const results = [];
  const linkPattern = /<a[^>]+class="[^"]*result__a[^"]*"[^>]+href="([^"]+)"[^>]*>([\s\S]*?)<\/a>/gi;
  const matches = [...html.matchAll(linkPattern)];
  for (let i = 0; i < matches.length; i += 1) {
    const match = matches[i];
    const nextIndex = matches[i + 1]?.index ?? html.length;
    const fragment = html.slice(match.index, Math.min(nextIndex, match.index + 2500));
    const snippetMatch = fragment.match(/class="[^"]*result__snippet[^"]*"[^>]*>([\s\S]*?)<\//i);
    const url = decodeDuckDuckGoUrl(match[1]);
    const title = stripHtml(match[2]);
    const snippet = stripHtml(snippetMatch?.[1] || '');
    if (title && url && !url.includes('duckduckgo.com/y.js')) {
      results.push({ title, url, snippet });
    }
  }
  return dedupeSearchResults(results);
}

function parseBingResults(html) {
  const blocks = html.match(/<li class="b_algo"[\s\S]*?<\/li>/gi) || [];
  const results = [];
  for (const block of blocks) {
    const linkMatch = block.match(/<h2[^>]*>[\s\S]*?<a[^>]+href="([^"]+)"[^>]*>([\s\S]*?)<\/a>[\s\S]*?<\/h2>/i);
    if (!linkMatch) continue;
    const snippetMatch = block.match(/<p[^>]*>([\s\S]*?)<\/p>/i);
    const url = decodeHtmlEntities(linkMatch[1]);
    const title = stripHtml(linkMatch[2]);
    const snippet = stripHtml(snippetMatch?.[1] || '');
    if (title && url) results.push({ title, url, snippet });
  }
  return dedupeSearchResults(results);
}

function httpsGet(url, redirects = 0) {
  return new Promise((resolve, reject) => {
    const target = new URL(url);
    const req = https.request(target, {
      method: 'GET',
      headers: {
        'User-Agent': SEARCH_USER_AGENT,
        'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,application/json;q=0.8,*/*;q=0.7',
        'Accept-Language': 'zh-CN,zh;q=0.9,en;q=0.6',
      },
    }, (res) => {
      if ([301, 302, 303, 307, 308].includes(res.statusCode) && res.headers.location && redirects < 3) {
        res.resume();
        resolve(httpsGet(new URL(res.headers.location, target).href, redirects + 1));
        return;
      }

      let body = '';
      res.setEncoding('utf8');
      res.on('data', (chunk) => {
        body += chunk;
        if (body.length > 2 * 1024 * 1024) req.destroy(new Error('search response too large'));
      });
      res.on('end', () => {
        if (res.statusCode < 200 || res.statusCode >= 300) {
          reject(new Error(`HTTP ${res.statusCode}`));
          return;
        }
        resolve(body);
      });
    });
    req.setTimeout(SEARCH_TIMEOUT_MS, () => req.destroy(new Error('search request timed out')));
    req.on('error', reject);
    req.end();
  });
}

async function searchDuckDuckGo(query) {
  const url = `https://html.duckduckgo.com/html/?q=${encodeURIComponent(query)}`;
  return parseDuckDuckGoResults(await httpsGet(url));
}

async function searchBing(query) {
  const url = `https://www.bing.com/search?q=${encodeURIComponent(query)}&setlang=zh-CN`;
  return parseBingResults(await httpsGet(url));
}

async function searchWeb(query) {
  const providers = [
    ['duckduckgo', searchDuckDuckGo],
    ['bing', searchBing],
  ];
  const errors = [];
  for (const [provider, fn] of providers) {
    try {
      const results = await fn(query);
      if (results.length > 0) return { provider, query, results };
      errors.push(`${provider}: no results`);
    } catch (err) {
      errors.push(`${provider}: ${String(err?.message || err)}`);
    }
  }
  throw new Error(errors.join('; '));
}

function cleanSearchQuery(query) {
  return normalizeSpaces(query)
    .replace(/^[，,。！？!?：:\s]+/, '')
    .replace(/^(一下|下|关于|帮我|给我|替我|麻烦你|看看)\s*/, '')
    .replace(/[。！？!?]+$/, '')
    .slice(0, 160)
    .trim();
}

function getSearchRequest(text) {
  const t = String(text || '').trim();
  const commandMatch = t.match(/^\/(?:search|搜|搜索)(?:\s+([\s\S]*))?$/i);
  if (commandMatch) return { forced: true, query: cleanSearchQuery(commandMatch[1] || '') };
  if (!SEARCH_AUTO || /^\/[a-z]/i.test(t)) return null;

  const explicit = t.match(/(?:帮我|给我|替我|麻烦你)?(?:上网|联网|网上|网络)?(?:搜(?:索|一下|下)?|查(?:一下|下)?|检索|百度一下)(?:一下|下)?(?:看看|看)?(?:[:：,，\s]+)?([\s\S]*)/);
  if (explicit) {
    const query = cleanSearchQuery(explicit[1] || t);
    if (query.length >= 2) return { forced: false, query };
  }

  if (/(?:上网|联网|网上|网络).{0,12}(?:看看|查|搜|找|了解)/.test(t)) {
    return { forced: false, query: cleanSearchQuery(t) };
  }
  if (/(?:最新|实时|新闻|今日|今天).{0,24}(?:消息|进展|价格|汇率|天气|版本|发布|排名|数据|政策|事件)/.test(t)) {
    return { forced: false, query: cleanSearchQuery(t) };
  }
  return null;
}

function formatSearchContext(search) {
  const bj = new Date(Date.now() + 8 * 3600 * 1000).toISOString().replace('T', ' ').slice(0, 16);
  const lines = [
    '【联网搜索结果】',
    `查询：${search.query}`,
    `搜索源：${search.provider}`,
    `北京时间：${bj}`,
  ];
  search.results.forEach((result, index) => {
    lines.push(`${index + 1}. ${result.title}`);
    if (result.snippet) lines.push(`摘要：${result.snippet}`);
    lines.push(`链接：${result.url}`);
  });
  return lines.join('\n');
}

async function runAgentForMessage(sessionId, text, modelId, thinking, useGateway) {
  const args = [
    'agent',
    '--agent', AGENT_ID,
    '--session-id', sessionId,
    '--message', `${buildDateLine()}${MESSAGE_PREFIX}${text}`,
    '--timeout', String(AGENT_TIMEOUT_SECONDS),
    '--json',
  ];
  if (useGateway) {
    // Gateway mode: no model/thinking overrides allowed
  } else {
    args.splice(1, 0, '--local');
    if (modelId) args.push('--model', modelId);
    if (thinking) args.push('--thinking', thinking);
  }

  const invocation = openclawInvocation(args);
  const { stdout, stderr } = await execFileAsync(invocation.command, invocation.args, {
    timeout: (AGENT_TIMEOUT_SECONDS + 30) * 1000,
    maxBuffer: 16 * 1024 * 1024,
    env: buildChildEnv(),
  });

  if (stderr?.trim()) {
    const filtered = filterStderr(stripAnsi(stderr));
    if (filtered) log('openclaw agent stderr:', filtered.slice(0, 1000));
  }

  const parsed = parseJsonFromCli(stdout);
  const agentResult = parsed.result || parsed;
  if (parsed.status === 'timeout' || agentResult?.meta?.aborted) {
    return 'OpenClaw 调 DeepSeek 超时了，这轮模型没有返回内容。请稍后重发，或把问题拆短一点再试。';
  }
  return extractAgentText(agentResult) || '我暂时没有生成回复。';
}

function textFromItemList(itemList) {
  if (!Array.isArray(itemList)) return '';
  for (const item of itemList) {
    if (item?.type === 1 && item.text_item?.text != null) return String(item.text_item.text);
    if (item?.type === 3 && item.voice_item?.text) return String(item.voice_item.text);
  }
  return '';
}

function normalizeCreateTimeMs(value) {
  const numeric = Number(value || 0);
  if (!Number.isFinite(numeric) || numeric <= 0) return 0;
  return numeric < 1_000_000_000_000 ? numeric * 1000 : numeric;
}

function messageDedupKey(fromUserId, createTime, text) {
  return `${fromUserId}:${createTime}:${crypto.createHash('md5').update(text).digest('hex').slice(0, 12)}`;
}

function resolveAllowPredicate(accountData) {
  const raw = process.env.WECHAT_BRIDGE_ALLOW_FROM;
  if (raw === '*') return () => true;

  const ids = raw
    ? raw.split(',').map((id) => id.trim()).filter(Boolean)
    : [accountData.userId].filter(Boolean);

  if (ids.length === 0) {
    log('WARN no allowlist configured and account userId is empty; accepting all senders');
    return () => true;
  }

  const allowed = new Set(ids);
  log('allowlist enabled:', [...allowed].map((id) => id.replace(/^(.{6}).+(.{6})$/, '$1...$2')).join(','));
  return (fromUserId) => allowed.has(fromUserId);
}

function splitReply(text) {
  const normalized = String(text || '').trim();
  if (!normalized) return ['我暂时没有生成回复。'];
  const chunks = [];
  for (let i = 0; i < normalized.length; i += MAX_REPLY_CHARS) {
    chunks.push(normalized.slice(i, i + MAX_REPLY_CHARS));
  }
  return chunks;
}

function parseTimers(replyText) {
  const timerPattern = /\[TIMER:(\d+):([^\]]+)\]/g;
  const timers = [];
  let match;
  while ((match = timerPattern.exec(replyText)) !== null) {
    timers.push({ seconds: Math.min(Math.max(Number(match[1]), 60), 28800), message: match[2].trim() });
  }
  const cleanedReply = replyText.replace(timerPattern, '').trim();
  return { timers, cleanedReply };
}

function formatRemaining(ms) {
  const s = Math.max(0, Math.round(ms / 1000));
  if (s < 60) return `${s}秒`;
  const m = Math.floor(s / 60);
  const rs = s % 60;
  return rs > 0 ? `${m}分${rs}秒` : `${m}分钟`;
}

async function main() {
  ensurePeerLink();

  const { getUpdates, notifyStart, notifyStop } = await importPluginModule('dist/src/api/api.js');
  const { sendMessageWeixin } = await importPluginModule('dist/src/messaging/send.js');
  const { listIndexedWeixinAccountIds, loadWeixinAccount } = await importPluginModule('dist/src/auth/accounts.js');
  const { getSyncBufFilePath, loadGetUpdatesBuf, saveGetUpdatesBuf } = await importPluginModule('dist/src/storage/sync-buf.js');

  const accountIds = listIndexedWeixinAccountIds();
  const accountId = ACCOUNT_ID || accountIds[0];
  if (!accountId) throw new Error('No WeChat account found. Run QR login first.');

  const accountData = loadWeixinAccount(accountId);
  if (!accountData?.token) throw new Error(`WeChat account ${accountId} is missing token.`);

  const baseUrl = accountData.baseUrl || 'https://ilinkai.weixin.qq.com';
  const token = accountData.token;
  const syncFilePath = getSyncBufFilePath(accountId);
  const existingSyncBuf = loadGetUpdatesBuf(syncFilePath);
  let getUpdatesBuf = RESUME_SYNC ? (existingSyncBuf || '') : '';
  let firstPoll = true;
  const startedAt = Date.now();
  const isAllowed = resolveAllowPredicate(accountData);

  log(`wechat bridge starting account=${accountId} agent=${AGENT_ID} baseUrl=${baseUrl}`);
  log(`model config: default=gateway ${DEEP_MODEL} (${DEEP_THINKING}); fast=/fast local ${FAST_MODEL} (${FAST_THINKING}); timeout=${AGENT_TIMEOUT_SECONDS}s isolatedSessions=${ISOLATE_SESSIONS} sessionSuffix=${SESSION_SUFFIX}`);
  log(`sync ${RESUME_SYNC && existingSyncBuf ? 'resuming' : 'starting fresh'} path=${syncFilePath} savedBuf=${existingSyncBuf ? existingSyncBuf.length : 0}`);

  function scheduleTimers(timers, fromUserId) {
    const userTimers = scheduledTimers.get(fromUserId) || [];

    for (const t of timers) {
      const id = Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
      const delayMs = t.seconds * 1000;
      const timerObj = setTimeout(async () => {
        try {
          await sendMessageWeixin({ to: fromUserId, text: t.message, opts: { baseUrl, token, timeoutMs: 15000 } });
          log('timer fired', JSON.stringify({ id, fromUserId, message: t.message.slice(0, 40) }));
        } catch (err) {
          log('timer send failed:', String(err?.message || err));
        }
        const ut = scheduledTimers.get(fromUserId);
        if (ut) scheduledTimers.set(fromUserId, ut.filter(x => x.id !== id));
      }, delayMs);
      userTimers.push({ id, timerObj, delayMs, message: t.message, scheduledAt: Date.now() });
      log('timer scheduled', JSON.stringify({ id, fromUserId, delayS: t.seconds, message: t.message.slice(0, 40) }));
    }
    scheduledTimers.set(fromUserId, userTimers);
  }

  process.on('SIGINT', () => { stopping = true; });
  process.on('SIGTERM', () => { stopping = true; });

  try {
    await notifyStart({ baseUrl, token });
  } catch (err) {
    log('WARN notifyStart failed:', String(err));
  }

  while (!stopping) {
    try {
      const response = await getUpdates({
        baseUrl,
        token,
        get_updates_buf: getUpdatesBuf,
        timeoutMs: POLL_TIMEOUT_MS,
      });

      if ((response.ret !== undefined && response.ret !== 0) || (response.errcode !== undefined && response.errcode !== 0)) {
        log('getUpdates API error:', JSON.stringify({ ret: response.ret, errcode: response.errcode, errmsg: response.errmsg }));
        await sleep(RETRY_DELAY_MS);
        continue;
      }

      if (response.get_updates_buf) {
        getUpdatesBuf = response.get_updates_buf;
        saveGetUpdatesBuf(syncFilePath, getUpdatesBuf);
      }

      const messages = Array.isArray(response.msgs) ? response.msgs : [];
      pollCount += 1;
      if (messages.length > 0) {
        log('getUpdates messages:', messages.length);
      } else if (pollCount % 20 === 0) {
        log('poll idle', JSON.stringify({ pollCount }));
      }

      for (const message of messages) {
        const fromUserId = message.from_user_id || '';
        const createTime = normalizeCreateTimeMs(message.create_time_ms);
        const text = textFromItemList(message.item_list).trim();

        if (SKIP_OLD_ON_START && !RESUME_SYNC && firstPoll && createTime && createTime < startedAt - 10000) {
          log('skip old message', JSON.stringify({ fromUserId, createTime }));
          continue;
        }

        if (!fromUserId || !text) {
          log('skip message without text', JSON.stringify({ fromUserId, itemTypes: (message.item_list || []).map((item) => item?.type) }));
          continue;
        }
        if (message.message_type && message.message_type !== 1) {
          log('skip non-user message', JSON.stringify({ fromUserId, messageType: message.message_type, preview: text.slice(0, 60) }));
          continue;
        }
        if (!isAllowed(fromUserId)) {
          log('drop unauthorized sender:', fromUserId);
          continue;
        }

        const dedupKey = messageDedupKey(fromUserId, createTime, text);
        if (seenMessages.has(dedupKey)) {
          log('skip duplicate message', JSON.stringify({ fromUserId, preview: text.slice(0, 40) }));
          continue;
        }
        if (seenMessages.size >= MAX_SEEN_MESSAGES) {
          const first = seenMessages.values().next().value;
          seenMessages.delete(first);
        }
        seenMessages.add(dedupKey);

        log('inbound', JSON.stringify({ fromUserId, textLen: text.length, preview: text.slice(0, 60) }));

        const now = Date.now();
        const rotateReason = maybeRotateSession(fromUserId, now);
        const stateNow = getUserState(fromUserId);
        if (rotateReason) {
          stateNow.lastDurationMs = 0;
          log('session rotated', JSON.stringify({ fromUserId, rev: stateNow.sessionRev, reason: rotateReason }));
        }

        let reply;
        let countAsTurn = false;
        let agentText = "";
        if (text === '/ping') {
          reply = 'pong';
        } else if (text === '/status') {
          const ut = scheduledTimers.get(fromUserId) || [];
          const timerInfo = ut.length > 0 ? `\ntimers=${ut.length} (next: ${formatRemaining(ut[0].delayMs - (Date.now() - ut[0].scheduledAt))})` : '\ntimers=0';
          reply = `普通微信 bridge 正常\naccount=${accountId}\nagent=${AGENT_ID}\ndefault=gateway ${currentDeepModel}\nfast=/fast local ${currentFastModel}\nsearch=${SEARCH_ENABLED ? 'on' : 'off'} auto=${SEARCH_AUTO ? 'on' : 'off'} maxResults=${SEARCH_MAX_RESULTS}\nsessionRev=${stateNow.sessionRev} turns=${stateNow.turns} lastDurationMs=${stateNow.lastDurationMs}\nbuffered=${(conversationBuffers.get(fromUserId) || []).length} pendingCarry=${pendingCarryOver.has(fromUserId) ? 'yes' : 'no'}\nuptime=${Math.floor(process.uptime())}s${timerInfo}`;
        } else if (text === '/help') {
          reply = '直接发消息即可和 OpenClaw 对话。\n\n可用命令：\n/ping\n/status\n/help\n/model - 查看当前模型\n/new - 立刻开新会话（清空上下文）\n/search 关键词 - 联网搜索后让助手总结\n/timers - 查看待发送的定时提醒\n/cancel - 取消所有定时提醒\n/fast 问题 - 用本地模式调用快模型\n/deep 问题 - 使用默认 Gateway 深度模型\n\n会话每 ' + SESSION_RESET_TURNS + ' 轮或闲置 ' + Math.round(SESSION_RESET_IDLE_MS / 60000) + ' 分钟自动重置，避免上下文堆积导致变慢。\n\n联网搜索：直接说"搜一下 XXX"、"查一下 XXX"也会自动搜索。\n\n定时提醒：跟我说"X分钟后提醒我YYY"即可，我会到时间主动发消息给你。';
        } else if (text === '/model') {
          reply = `当前模型配置：\n默认：Gateway + ${currentDeepModel}\n/fast：本地模式 + ${currentFastModel}`;
        } else if (text === '/new') {
          const rev = forceRotateSession(fromUserId, { withCarryOver: false });
          getUserState(fromUserId).lastDurationMs = 0;
          reply = `好嘞，开新会话啦（rev=${rev}）。之前的对话上下文已经清掉，可以重新开始聊。`;
        } else if (text === '/timers') {
          const ut = scheduledTimers.get(fromUserId) || [];
          if (ut.length === 0) {
            reply = '当前没有待发送的定时提醒。';
          } else {
            const now2 = Date.now();
            reply = ut.map((t, i) => `${i + 1}. ${formatRemaining(t.delayMs - (now2 - t.scheduledAt))} 后: ${t.message.slice(0, 30)}`).join('\n');
          }
        } else if (text === '/cancel') {
          const ut = scheduledTimers.get(fromUserId) || [];
          if (ut.length === 0) {
            reply = '没有待取消的提醒。';
          } else {
            const count = ut.length;
            ut.forEach(t => clearTimeout(t.timerObj));
            ut.length = 0;
            reply = `已取消 ${count} 个定时提醒。`;
          }
        } else {
          agentText = text;
          let modelId = MODEL_ID || currentDeepModel;
          let thinking = DEEP_THINKING;
          let route = 'gateway';
          let useGateway = USE_GATEWAY;

          const fastMatch = agentText.match(/^\/fast(?:\s+([\s\S]+))?$/);
          const deepMatch = agentText.match(/^\/deep(?:\s+([\s\S]+))?$/);
          if (fastMatch) {
            agentText = (fastMatch[1] || '').trim();
            modelId = currentFastModel;
            thinking = FAST_THINKING;
            route = 'fast';
            useGateway = false;
          } else if (deepMatch) {
            agentText = (deepMatch[1] || '').trim();
            modelId = currentDeepModel;
            thinking = DEEP_THINKING;
            route = 'deep';
            useGateway = true;
          }

          if (!agentText) {
            reply = route === 'fast'
              ? '请在 /fast 后面加上问题，例如：/fast 用一句话介绍这台服务器。'
              : '请在 /deep 后面加上问题，例如：/deep 分析这台服务器的当前方案。';
          } else {
            const searchRequest = SEARCH_ENABLED ? getSearchRequest(agentText) : null;
            const agentSessionId = sessionIdForMessage(fromUserId, createTime, agentText);
            log('route', JSON.stringify({ fromUserId, route, model: modelId, thinking, gateway: useGateway, search: searchRequest ? searchRequest.query : '', sessionId: agentSessionId, sessionRev: stateNow.sessionRev, turns: stateNow.turns, lastDurationMs: stateNow.lastDurationMs }));

            if (stateNow.firstSeen || stateNow.lastDurationMs > HOLDING_THRESHOLD_MS) {
              try {
                await sendMessageWeixin({
                  to: fromUserId,
                  text: HOLDING_TEXT,
                  opts: { baseUrl, token, contextToken: message.context_token, timeoutMs: 10000 },
                });
                log('holding sent', JSON.stringify({ fromUserId, firstSeen: stateNow.firstSeen, lastDurationMs: stateNow.lastDurationMs }));
              } catch (err) {
                log('holding send failed:', String(err?.message || err));
              }
              stateNow.firstSeen = false;
            }

            let messageBody = agentText;
            if (searchRequest) {
              if (!searchRequest.query) {
                reply = '要搜啥？用法：/search 关键词，比如 /search DeepSeek 最新模型。';
              } else {
                try {
                  const search = await searchWeb(searchRequest.query);
                  const context = formatSearchContext(search);
                  messageBody = `${context}\n\n请基于以上联网搜索结果回答用户的问题：${agentText}`;
                  log('search ok', JSON.stringify({ fromUserId, provider: search.provider, query: search.query, results: search.results.length }));
                } catch (err) {
                  log('search failed:', JSON.stringify({ fromUserId, query: searchRequest.query, error: String(err?.message || err) }));
                  reply = `联网搜索失败：${String(err?.message || err).slice(0, 120)}。请换个关键词或稍后再试。`;
                }
              }
            }
            const carry = pendingCarryOver.get(fromUserId);
            if (!reply && carry) {
              messageBody = `【上一段对话回顾，仅供参考，不要重复回应已答过的内容】\n${carry}\n\n${messageBody === agentText ? `用户的当前消息：${agentText}` : messageBody}`;
              pendingCarryOver.delete(fromUserId);
              log('carry-over injected', JSON.stringify({ fromUserId, carryLen: carry.length }));
            }

            const startMs = Date.now();
            let agentFailed = false;
            if (!reply) {
              try {
                reply = await runAgentForMessage(agentSessionId, messageBody, modelId, thinking, useGateway);
                if (typeof reply === 'string' && reply.includes('OpenClaw 调 DeepSeek 超时')) {
                  agentFailed = true;
                }
              } catch (err) {
                log('agent error:', err?.stack || String(err));
                const errMsg = String(err?.message || err);
                reply = err?.killed || err?.signal || errMsg.includes('timed out')
                  ? 'OpenClaw 调 DeepSeek 超时了，这轮没有拿到回复。请稍后重发，或把问题拆短一点再试。'
                  : '我这边调用 OpenClaw 失败了，请稍后再试。';
                agentFailed = true;
              }
            }
            stateNow.lastDurationMs = Date.now() - startMs;
            countAsTurn = true;
            if (agentFailed) {
              const newRev = forceRotateSession(fromUserId);
              log('auto rotate after agent failure', JSON.stringify({ fromUserId, newRev }));
            }
          }
        }

        // Parse [TIMER:seconds:message] from AI reply and schedule delayed sends
        const { timers: pendingTimers, cleanedReply } = parseTimers(reply);
        reply = cleanedReply;

        // Fallback: model may emit "NO_REPLY" per OpenClaw silent-reply convention.
        // We're not a built-in OpenClaw channel, so the literal string would reach the user.
        // Replace with a short reply so the conversation feels natural.
        if (/^\s*[`*"']?\s*NO_REPLY\s*[`*"']?\s*$/i.test(reply)) {
          const fallbacks = ['收到', '好的', '嗯', '明白', '可以', '已收到'];
          const original = reply.trim();
          reply = fallbacks[Math.floor(Math.random() * fallbacks.length)];
          log('silent reply fallback', JSON.stringify({ to: fromUserId, original, fallback: reply }));
        }

        if (countAsTurn) {
          const buf = conversationBuffers.get(fromUserId) || [];
          buf.push({ role: 'user', text: agentText });
          buf.push({ role: 'assistant', text: reply });
          const cap = CARRY_OVER_TURNS * 2 * 2;
          conversationBuffers.set(fromUserId, buf.length > cap ? buf.slice(-cap) : buf);
        }

        // Warn if timer exceeds 1 hour (unreliable on Android)
        for (const t of pendingTimers) {
          if (t.seconds > 3600) {
            reply += `\n⚠️ 这个提醒超过1小时，手机上可能不太靠谱，到时记得确认一下。`;
          }
        }

        stateNow.lastSeenMs = Date.now();
        if (countAsTurn) stateNow.turns += 1;

        for (const chunk of splitReply(reply)) {
          await sendMessageWeixin({
            to: fromUserId,
            text: chunk,
            opts: {
              baseUrl,
              token,
              contextToken: message.context_token,
              timeoutMs: 15000,
            },
          });
        }
        log('outbound', JSON.stringify({ to: fromUserId, replyLen: reply.length }));

        if (pendingTimers.length > 0) {
          scheduleTimers(pendingTimers, fromUserId);
        }
      }

      firstPoll = false;
    } catch (err) {
      if (stopping) break;
      log('loop error:', err?.stack || String(err));
      await sleep(RETRY_DELAY_MS);
    }
  }

  try {
    await notifyStop({ baseUrl, token });
  } catch (err) {
    log('WARN notifyStop failed:', String(err));
  }
  log('wechat bridge stopped');
}

main().catch((err) => {
  log('fatal:', err?.stack || String(err));
  process.exit(1);
});
