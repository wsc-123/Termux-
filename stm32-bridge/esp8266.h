#ifndef __ESP8266_H
#define __ESP8266_H

#include "stm32f10x.h"
#include <string.h>
#include <stdio.h>

// WiFi配置 —— 按你家里的实际情况修改
#define ESP8266_WIFI_SSID     "YOUR_WIFI_SSID"
#define ESP8266_WIFI_PASSWORD "YOUR_WIFI_PASSWORD"

// 远程服务器配置
// bridge 跑在手机 Termux 上，这个 IP 填手机在路由器获取的内网地址
// 建议在路由器做静态 DHCP 绑定，否则 IP 漂了硬件就失联
#define BRIDGE_SERVER_IP      "192.168.1.100"
#define BRIDGE_SERVER_PORT    8101

// 连接状态枚举
typedef enum {
    CONN_STATE_WIFI_DISCONNECTED = 0,
    CONN_STATE_WIFI_CONNECTED,
    CONN_STATE_TCP_CONNECTING,
    CONN_STATE_TCP_CONNECTED,
    CONN_STATE_FAIL
} ConnectionState;

// 基础功能
void ESP8266_Init(void);
uint8_t ESP8266_SendCommand(char* cmd, char* reply, uint16_t timeout);
void ESP8266_SendString(char* str);
uint8_t ESP8266_ConnectWiFi(void);
uint8_t ESP8266_CheckWiFiConnection(void);

// TCP客户端功能
uint8_t ESP8266_ConnectTCP(void);
uint8_t ESP8266_TCPSend(char* data);
void ESP8266_ProcessTCPData(void);
void ESP8266_CheckAndReconnect(void);
ConnectionState ESP8266_GetConnectionState(void);

#endif /* __ESP8266_H */
