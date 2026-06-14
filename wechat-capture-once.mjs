#!/usr/bin/env node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const HOME = os.homedir();
const STATE_DIR = process.env.OPENCLAW_STATE_DIR || path.join(HOME, '.openclaw');
const PLUGIN_ROOT = path.join(STATE_DIR, 'npm', 'node_modules', '@tencent-weixin', 'openclaw-weixin');
const WAIT_MS = Number(process.env.WECHAT_CAPTURE_WAIT_MS || 65000);

async function importPluginModule(relativePath) {
  return import(pathToFileURL(path.join(PLUGIN_ROOT, relativePath)).href);
}

function summarizeMessage(message) {
  return {
    from: message.from_user_id,
    message_type: message.message_type,
    create_time_ms: message.create_time_ms,
    has_context_token: Boolean(message.context_token),
    items: (message.item_list || []).map((item) => ({
      type: item?.type,
      text: item?.text_item?.text || item?.voice_item?.text || '',
      has_ref: Boolean(item?.ref_msg),
    })),
  };
}

async function main() {
  const { getUpdates } = await importPluginModule('dist/src/api/api.js');
  const { listIndexedWeixinAccountIds, loadWeixinAccount } = await importPluginModule('dist/src/auth/accounts.js');
  const { getSyncBufFilePath, loadGetUpdatesBuf, saveGetUpdatesBuf } = await importPluginModule('dist/src/storage/sync-buf.js');

  const accountId = process.env.WECHAT_BRIDGE_ACCOUNT_ID || listIndexedWeixinAccountIds()[0];
  if (!accountId) throw new Error('No WeChat account found.');
  const account = loadWeixinAccount(accountId);
  if (!account?.token) throw new Error(`WeChat account ${accountId} missing token.`);

  const syncPath = getSyncBufFilePath(accountId);
  const syncBuf = process.env.WECHAT_CAPTURE_EMPTY_BUF === '1'
    ? ''
    : loadGetUpdatesBuf(syncPath) || '';

  console.log(JSON.stringify({
    capture: 'start',
    accountId,
    waitMs: WAIT_MS,
    syncBufLen: syncBuf.length,
    syncPath,
    syncFileExists: fs.existsSync(syncPath),
  }, null, 2));

  const resp = await getUpdates({
    baseUrl: account.baseUrl || 'https://ilinkai.weixin.qq.com',
    token: account.token,
    get_updates_buf: syncBuf,
    timeoutMs: WAIT_MS,
  });

  console.log(JSON.stringify({
    capture: 'result',
    ret: resp.ret,
    errcode: resp.errcode,
    errmsg: resp.errmsg,
    longpolling_timeout_ms: resp.longpolling_timeout_ms,
    newSyncBufLen: (resp.get_updates_buf || '').length,
    messageCount: (resp.msgs || []).length,
    messages: (resp.msgs || []).map(summarizeMessage),
  }, null, 2));

  if (resp.get_updates_buf) {
    saveGetUpdatesBuf(syncPath, resp.get_updates_buf);
  }
}

main().catch((err) => {
  console.error(err?.stack || String(err));
  process.exit(1);
});
