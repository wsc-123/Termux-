# Remi Home Server

这是一个基于 Redmi Note 7 和 Termux 搭建的个人家庭服务器项目。

项目把一台闲置 Android 手机改造成轻量服务器，用来运行个人网站、留言板、MQTT 设备控制、STM32 桥接服务，以及微信和 OpenClaw 助手。

## 项目简介

Remi Home Server 不是单一应用，而是一套个人服务器环境。

它包含 Web 页面、PHP 接口、SQLite 数据、Mosquitto 配置、Python 桥接脚本、Node.js 微信桥接脚本，以及一组 Termux 运维脚本。

主要目标是让低成本设备长期运行一些个人服务，并通过公网、内网和硬件设备进行交互。

## 主要功能

- 个人网站首页和访问统计
- 留言板，支持后台管理和图片上传
- PHP + SQLite 后端接口
- nginx + php-cgi Web 服务栈
- Mosquitto MQTT 服务
- STM32 和 ESP-01S 设备控制
- LED 和 8x8 点阵控制页面
- Python TCP-MQTT 桥接
- 企业微信回调接入
- OpenClaw 微信助手桥接
- Termux 开机自启、备份、日志清理和日常运维脚本

## 项目目录

`www`  
网站根目录，包含首页、留言板、后台、API 和微信回调。

`www/api`  
留言板接口、消息接口和 MQTT 配置接口。

`www/wechat`  
企业微信回调、worker 和自检脚本。

`stm32-bridge`  
STM32 和 ESP-01S 到 MQTT 的 Python 桥接脚本，以及 STM32 固件参考头文件 `esp8266.h`。

`mosquitto`  
MQTT broker 配置文件和访问控制文件。

`data`  
运行数据和示例配置目录。真实密钥文件不要提交到公开仓库。

`DEPLOYMENT.md`  
**从头部署的完整指南**（推荐从这里开始）。

`WECHAT_SETUP.md`  
微信和企业微信接入说明。

## 运行环境

推荐环境：

- Android 手机
- Termux
- Termux:Boot
- nginx
- PHP
- SQLite
- Mosquitto
- Python 3
- Node.js
- cloudflared
- OpenClaw

常用依赖：

```sh
pkg update
pkg install nginx php sqlite mosquitto python nodejs git openssh
pip install paho-mqtt
```

## 基本部署

> **详细部署指南见 [DEPLOYMENT.md](DEPLOYMENT.md)**，包含每一步的具体命令、Cloudflare Tunnel 配置、MQTT 用户创建、STM32 硬件烧录指引和常见问题排查。

1. 把项目文件同步到 Termux 用户目录。

```sh
cp -r www data mosquitto stm32-bridge ~/
cp nginx.termux.conf ~/
```

2. 准备运行目录。

```sh
mkdir -p ~/data ~/.nginx/run ~/.nginx/logs
```

3. 准备私有配置。

```sh
cp ~/data/wecom_config.example.php ~/data/wecom_config.php
chmod 600 ~/data/wecom_config.php
```

4. 按自己的环境修改配置。

需要检查 MQTT 账号、域名、Cloudflare tunnel、企业微信配置、AI 模型 API Key、STM32 bridge 地址和端口。

5. 启动 Web 服务。

```sh
sh start-web-stack.termux.sh
```

6. 启动设备桥接。

```sh
python ~/stm32-bridge/bridge_matrix.py
python ~/stm32-bridge/bridge_led.py
```

## 常用页面

`/index.html`  
网站首页。

`/guestbook.php`  
留言板。

`/admin.php`  
后台管理入口。

`/mqtt_led.html`  
LED 控制页面。

`/mqtt_matrix.html`  
8x8 点阵控制页面。

`/health.php`  
健康检查。

`/wechat/callback.php`  
企业微信回调接口。

## 运维命令

启动 Web 栈：

```sh
sh start-web-stack.termux.sh
```

查看 Web 日志：

```sh
tail -f ~/.nginx/logs/error.log
tail -f ~/php-cgi.log
```

查看 MQTT 日志：

```sh
tail -f ~/mosquitto/mosquitto.log
```

查看 bridge 日志：

```sh
tail -f ~/stm32-bridge/bridge.log
```

备份留言板：

```sh
sh guestbook-backup.termux.sh
```

## 安全提醒

公开到 GitHub 前，请先清理敏感信息。

不要提交真实密码、API Key、Token、企业微信 Secret、MQTT 密码、Cloudflare 凭据、数据库文件、日志文件和上传文件。

如果这些信息已经出现在仓库历史里，建议先轮换密钥，再重新整理仓库历史。

公开仓库前，更推荐先创建 private 仓库，确认没有敏感信息后再改成 public。

## 项目状态

这是个人自用项目，很多配置和脚本都和具体设备、域名、网络环境、路由器配置、STM32 固件有关。

如果要在其他环境复用，需要按自己的设备和网络重新调整。

## License

暂未指定开源许可证。
