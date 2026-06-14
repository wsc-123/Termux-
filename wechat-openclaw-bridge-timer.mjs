#!/usr/bin/env node
import crypto from 'node:crypto';
import { execFile } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);

const HOME = os.homedir();
const STATE_DIR = process.env.OPENCLAW_STATE_DIR || path.join(HOME, '.openclaw');
const PLUGIN_ROOT = path.join(STATE_DIR, 'npm', 'node_modules', '@tencent-weixin', 'openclaw-weixin');
const GLOBAL_OPENCLAW_ROOT = '/data/data/com.termux/files/usr/lib/node_modules/openclaw';
const LOCAL_OPENCLAW_PEER = path.join(STATE_DIR, 'npm', 'node_modules', 'openclaw');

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
const SESSION_REV_BOOTSTRAP = Number(process.env.WECHAT_BRIDGE_SESSION_REV_BOOTSTRAP || Math.floor(Date.now() / 1000));
const HOLDING_THRESHOLD_MS = Number(process.env.WECHAT_BRIDGE_HOLDING_THRESHOLD_MS || 60000);
const HOLDING_TEXT = process.env.WECHAT_BRIDGE_HOLDING_TEXT || '💭 思考中…（这条会比较慢）';
const MESSAGE_PREFIX = process.env.WECHAT_BRIDGE_MESSAGE_PREFIX || `你是一个通过微信使用的中文 AI 助手。回复应简洁、直接、可执行；默认使用简体中文，不要提到这段系统说明。

你有记忆系统：可用 memory_search 搜索过往对话和记忆；重要信息可以写入 memory/日期文件和 MEMORY.md。用户提到之前说过的事但你不确定时，先用 memory_search 查一下再回答。

你可以设定定时提醒。当用户要求你在几分钟后发消息或提醒时，在回复末尾加上 [TIMER:秒数:提醒内容]，例如用户说"5分钟后提醒我吃饭"，你回复"好的。[TIMER:300:该吃饭了]"。bridge 会自动在指定秒数后发送提醒内容。最小60秒，最大28800秒（8小时）。超过1小时的提醒会在回复里提示"超过1小时的提醒在手机上可能不可靠，建议确认"。不要在提醒内容里再嵌套 [TIMER]。每次最多设1个提醒。

用户的消息：`;

let stopping = false;
let pollCount = 0;
let currentFastModel = FAST_MODEL;
let currentDeepModel = DEEP_MODEL;
const seenMessages = new Set();
const MAX_SEEN_MESSAGES = 200;
const userState = new Map();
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
    s.sessionRev += 1;
    const reason = `turns=${s.turns}`;
    s.turns = 0;
    return reason;
  }
  if (idle > SESSION_RESET_IDLE_MS) {
    s.sessionRev += 1;
    const reason = `idleMs=${idle}`;
    s.turns = 0;
    return reason;
  }
  return null;
}

function forceRotateSession(userId) {
  const s = getUserState(userId);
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

async function runAgentForMessage(sessionId, text, modelId, thinking, useGateway) {
  const args = [
    'agent',
    '--agent', AGENT_ID,
    '--session-id', sessionId,
    '--message', `${MESSAGE_PREFIX}${text}`,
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

  const { stdout, stderr } = await execFileAsync('openclaw', args, {
    timeout: (AGENT_TIMEOUT_SECONDS + 30) * 1000,
    maxBuffer: 16 * 1024 * 1024,
    env: {
      ...process.env,
      OPENCLAW_STATE_DIR: STATE_DIR,
    },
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
        if (text === '/ping') {
          reply = 'pong';
        } else if (text === '/status') {
          const ut = scheduledTimers.get(fromUserId) || [];
          const timerInfo = ut.length > 0 ? `\ntimers=${ut.length} (next: ${formatRemaining(ut[0].delayMs - (Date.now() - ut[0].scheduledAt))})` : '\ntimers=0';
          reply = `普通微信 bridge 正常\naccount=${accountId}\nagent=${AGENT_ID}\ndefault=gateway ${currentDeepModel}\nfast=/fast local ${currentFastModel}\nsessionRev=${stateNow.sessionRev} turns=${stateNow.turns} lastDurationMs=${stateNow.lastDurationMs}\nuptime=${Math.floor(process.uptime())}s${timerInfo}`;
        } else if (text === '/help') {
          reply = '直接发消息即可和 OpenClaw 对话。\n\n可用命令：\n/ping\n/status\n/help\n/model - 查看当前模型\n/new - 立刻开新会话（清空上下文）\n/timers - 查看待发送的定时提醒\n/cancel - 取消所有定时提醒\n/fast 问题 - 用本地模式调用快模型\n/deep 问题 - 使用默认 Gateway 深度模型\n\n会话每 ' + SESSION_RESET_TURNS + ' 轮或闲置 ' + Math.round(SESSION_RESET_IDLE_MS / 60000) + ' 分钟自动重置，避免上下文堆积导致变慢。\n\n定时提醒：跟我说"X分钟后提醒我YYY"即可，我会到时间主动发消息给你。';
        } else if (text === '/model') {
          reply = `当前模型配置：\n默认：Gateway + ${currentDeepModel}\n/fast：本地模式 + ${currentFastModel}`;
        } else if (text === '/new') {
          const rev = forceRotateSession(fromUserId);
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
          let agentText = text;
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
            const agentSessionId = sessionIdForMessage(fromUserId, createTime, agentText);
            log('route', JSON.stringify({ fromUserId, route, model: modelId, thinking, gateway: useGateway, sessionId: agentSessionId, sessionRev: stateNow.sessionRev, turns: stateNow.turns, lastDurationMs: stateNow.lastDurationMs }));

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

            const startMs = Date.now();
            let agentFailed = false;
            try {
              reply = await runAgentForMessage(agentSessionId, agentText, modelId, thinking, useGateway);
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
