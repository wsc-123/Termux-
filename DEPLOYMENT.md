# Redmi Note 7 + Termux 家庭服务器部署指南

本文档帮助你从零开始在 Android 手机（Termux）上复现这个项目。

## 硬件要求

- 一台闲置 Android 手机（本文以 Redmi Note 7 为例，其他机型同理）
- 建议系统 Android 7.0+，已解锁后台运行限制
- （可选）STM32 + ESP-01S 硬件用于 IoT 设备控制

## 第一步：安装 Termux 和基础环境

1. 从 F-Droid 安装 Termux 和 Termux:Boot（不要用 Google Play 版，版本过旧）
2. 打开 Termux，换国内镜像（可选）：

```sh
termux-change-repo
```

3. 更新包管理器：

```sh
pkg update && pkg upgrade
```

4. 安装核心依赖：

```sh
pkg install nginx php sqlite mosquitto python nodejs git openssh cronie
pip install paho-mqtt
```

5. 授权存储（如需访问手机文件）：

```sh
termux-setup-storage
```

## 第二步：部署项目文件

1. 克隆仓库到 Termux 用户目录：

```sh
cd ~
git clone https://github.com/wsc-123/Termux-.git remi-temp
```

2. 复制文件到对应位置：

```sh
cp -r ~/remi-temp/www ~/
cp -r ~/remi-temp/data ~/
cp -r ~/remi-temp/mosquitto ~/
cp -r ~/remi-temp/stm32-bridge ~/
cp ~/remi-temp/nginx.termux.conf ~/
cp ~/remi-temp/termux-resolv.conf ~/
```

3. 创建运行所需目录：

```sh
mkdir -p ~/data ~/.nginx/run ~/.nginx/logs ~/.nginx/client_temp ~/.nginx/fastcgi_temp
```

4. 准备私有配置（**重要**）：

```sh
cp ~/data/wecom_config.example.php ~/data/wecom_config.php
chmod 600 ~/data/wecom_config.php
```

按自己环境编辑 `~/data/wecom_config.php`，填入真实的企业微信密钥和 DeepSeek API Key。不填也可以，Web 和留言板功能不依赖微信。

## 第三步：创建 MQTT 用户密码

```sh
# 安装 mosquitto 工具
pkg install mosquitto

# 创建密码文件
touch ~/mosquitto/passwd
mosquitto_passwd ~/mosquitto/passwd iot      # 硬件 bridge 用户（全权限）
mosquitto_passwd ~/mosquitto/passwd web      # 网页前端用户（受限权限）

# 设置权限
chmod 600 ~/mosquitto/passwd
```

## 第四步：启动服务

```sh
sh ~/remi-temp/start-web-stack.termux.sh
```

启动后验证：

```sh
# 本地测试
curl -I http://127.0.0.1:8080/

# 查看进程
pgrep -af 'nginx|php-cgi'
```

## 第五步：（可选）公网暴露

使用 Cloudflare Tunnel 实现公网访问（无需公网 IP）：

1. 注册 Cloudflare 账号，将域名 NS 切到 Cloudflare
2. 安装 cloudflared：

```sh
pkg install cloudflared
```

3. 登录并创建隧道：

```sh
cloudflared tunnel login
cloudflared tunnel create <隧道名>
```

4. 配置 `~/.cloudflared/config.yml`：

```yaml
tunnel: <tunnel-uuid>
credentials-file: ~/.cloudflared/<tunnel-uuid>.json
protocol: http2

ingress:
  - hostname: <你的域名>
    service: http://localhost:8080
  - hostname: mqtt.<你的域名>
    service: http://localhost:9001
  - service: http_status:404
```

5. 添加 DNS 记录：

```sh
cloudflared tunnel route dns <隧道名> <你的域名>
cloudflared tunnel route dns <隧道名> mqtt.<你的域名>
```

6. 启动 tunnel：

```sh
nohup cloudflared tunnel run <隧道名> > ~/.cloudflared/tunnel.log 2>&1 &
```

## 第六步：（可选）STM32 硬件桥接

如果你有 STM32 + ESP-01S 硬件，参考 `stm32-bridge/esp8266.h` 配置 WiFi 和目标服务器 IP，然后用 Keil 编译烧录。

数据流：

```
STM32+ESP01S --(TCP 行协议)--> bridge_matrix.py:8101 --(paho-mqtt)--> mosquitto:1883
                                                                              ↑↓
网页(mqtt_matrix.html) --(WSS)--> cloudflared --(WS)--> mosquitto:9001 --------┘
```

## 第七步：（可选）企业微信 / OpenClaw 微信助手

### 企业微信自建应用

1. 在 [企业微信管理后台](https://work.weixin.qq.com/) 创建自建应用
2. 编辑 `~/data/wecom_config.php`，填入：
   - `corp_id`：企业 ID
   - `agent_id` / `secret`：应用 AgentId 和 Secret
   - `token` / `encoding_aes_key`：回调配置的 Token 和 AES 密钥
3. 在后台配置回调 URL 为 `https://<你的域名>/wechat/callback.php`

### OpenClaw + 普通微信 Bridge

此功能依赖 OpenClaw（一个独立的 AI Agent 框架）和微信插件。因安装步骤较复杂且依赖外部服务，建议有需要时再看 `WECHAT_SETUP.md`。

## 第八步：开机自启

将 `start-sshd.termux.sh` 复制到 Termux:Boot 目录：

```sh
cp ~/remi-temp/start-sshd.termux.sh ~/.termux/boot/start-sshd
chmod +x ~/.termux/boot/start-sshd
```

手机重启后，Termux:Boot 会自动执行此脚本，启动 sshd、nginx、php-cgi、mosquitto、bridge 等所有服务。

## 常用运维命令

```sh
# 重启 Web 栈
sh ~/remi-temp/start-web-stack.termux.sh

# 查看 nginx 日志
tail -f ~/.nginx/logs/error.log

# 查看访问统计（需先登录后台）
# 浏览器打开 https://<你的域名>/admin.php

# 备份留言板数据库
sh ~/remi-temp/guestbook-backup.termux.sh

# 健康检查
curl https://<你的域名>/health.php
```

## 项目结构速览

```
~/
├── www/                     # 网站根目录
│   ├── index.html           # 首页（粒子动效）
│   ├── guestbook.php        # 留言板
│   ├── admin.php            # 后台登录
│   ├── admin_messages.php   # 留言管理
│   ├── health.php           # 健康检查端点
│   ├── log.php              # 访问记录
│   ├── config.txt           # 首页文案配置
│   ├── api/                 # API 接口
│   ├── wechat/              # 企业微信回调
│   └── uploads/guestbook/   # 留言配图
├── data/                    # 运行时数据（数据库、日志、配置）
├── mosquitto/               # MQTT broker 配置
├── stm32-bridge/            # STM32 TCP-MQTT 桥接
├── nginx.termux.conf        # nginx 配置
└── .termux/boot/start-sshd  # 开机自启脚本
```

## 常见问题

### Q: 为什么用 SQLite 而不是 MySQL？
A: 留言板写入量极低（人工级别），SQLite 零配置、零守护进程、备份就是 cp 一个文件，完美适合手机服务器。

### Q: 公网访问偶尔 530/1033 错误？
A: Cloudflare Tunnel 到边缘节点的 TCP 连接偶发超时，通常几十秒后自行恢复。不是代码问题。

### Q: 如何升级后续版本？
A: `git pull` 拉最新代码，对照 diff 把改动合并到手机对应文件。`PROJECT.md` 是完整运维笔记，建议从 GitHub Releases 或项目 wiki 获取。

## 注意事项

- `data/wecom_config.php` 含密钥，不要提交到 Git
- MQTT 密码文件 `mosquitto/passwd` 权限应为 600
- 手机 DHCP IP 变化会导致 STM32 硬件失联，建议路由器静态绑定手机 MAC
- Termux 的 `LD_PRELOAD` 坑：cron 环境下执行 `#!/usr/bin/env` shebang 的脚本如果报 not found，在脚本顶部加 re-exec 守卫（参考 `daily-weather.termux.sh`）
