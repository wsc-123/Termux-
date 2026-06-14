# 企业微信和 OpenClaw 接入说明

这个项目支持两类微信相关能力：

- 企业微信自建应用回调
- OpenClaw 普通微信 bridge

所有真实密钥都应放在服务器本地配置中，不要提交到 GitHub。

## 企业微信自建应用

目标是把企业微信消息转发到 Termux 服务器，再由服务器返回状态信息或调用 AI 模型生成回复。

已实现能力：

- 企业微信 URL 验证
- 加密消息解密
- 文本消息被动回复
- 后台 worker 异步处理
- 状态查询命令
- AI 问答命令

支持的常用命令：

```text
/help
/status
/mem
/disk
/health
/model
/ask 你的问题
```

## 企业微信后台配置

1. 登录企业微信管理后台。
2. 进入“我的企业”，复制企业 ID。
3. 进入“应用管理”，创建自建应用。
4. 在应用详情页复制 AgentId 和 Secret。
5. 打开“接收消息”或“API 接收消息”。
6. URL 填写自己的回调地址，例如 `https://your-domain.example/wechat/callback.php`。
7. Token 自己生成一串随机字符串。
8. EncodingAESKey 使用后台随机生成的 43 位字符串。

示例：

```text
URL: https://your-domain.example/wechat/callback.php
Token: YOUR_CALLBACK_TOKEN
EncodingAESKey: YOUR_43_CHARS_ENCODING_AES_KEY
CorpID: wwxxxxxxxxxxxxxxxx
AgentID: 1000002
```

## 服务器配置

在 Termux 服务器上复制配置模板：

```sh
cp ~/data/wecom_config.example.php ~/data/wecom_config.php
chmod 600 ~/data/wecom_config.php
nano ~/data/wecom_config.php
```

需要填写：

```php
'corp_id' => 'ww...',
'agent_id' => 1000002,
'secret' => '...',
'token' => '...',
'encoding_aes_key' => '...',
'deepseek_api_key' => '...',
```

保存后回到企业微信后台点击保存或验证 URL。成功后，服务器日志应出现 `verify ok`。

## 白名单

第一次可以先保持：

```php
'allowed_users' => [],
```

发送 `/help` 后查看日志：

```sh
tail -50 ~/data/wecom.log
```

日志里会出现发送人的 UserID。确认后可以把它加入白名单：

```php
'allowed_users' => ['YOUR_USER_ID'],
```

## OpenClaw 普通微信 Bridge

普通微信 bridge 通过 OpenClaw 和微信插件收发消息，再调用 OpenClaw agent 或 AI 模型生成回复。

常用脚本：

```text
wechat-openclaw-bridge.mjs
wechat-openclaw-bridge-timer.mjs
wechat-capture-once.mjs
start-wechat-openclaw-bridge.termux.sh
```

常用环境变量：

```text
OPENCLAW_STATE_DIR
WECHAT_BRIDGE_ACCOUNT_ID
WECHAT_BRIDGE_AGENT
WECHAT_BRIDGE_MODEL
WECHAT_BRIDGE_FAST_MODEL
WECHAT_BRIDGE_DEEP_MODEL
WECHAT_BRIDGE_AGENT_TIMEOUT
WECHAT_BRIDGE_MESSAGE_PREFIX
```

常用命令：

```text
/ping
/status
/help
/model
/new
/timers
/cancel
/fast 问题
/deep 问题
```

## 日志

企业微信日志：

```sh
tail -f ~/data/wecom.log
```

OpenClaw bridge 日志：

```sh
tail -f ~/.openclaw/logs/wechat-openclaw-bridge.log
tail -f ~/.openclaw/logs/gateway.log
```

## 安全注意

- 不要提交 `~/data/wecom_config.php`。
- 不要把 DeepSeek、OpenAI 或其他模型 API Key 写入前端页面。
- 不要提交 OpenClaw 账号数据、会话记录、微信 token 或插件状态目录。
- 公开仓库前先搜索 `secret`、`token`、`password`、`api_key` 等关键词。
