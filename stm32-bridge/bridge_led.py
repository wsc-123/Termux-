#!/usr/bin/env python3
"""
STM32 LED TCP-MQTT bridge.

TCP clients use a simple line protocol. MQTT web clients publish commands to
stm32/led/cmd; device responses are forwarded to stm32/led/status.
"""

import logging
import os
import socket
import threading
import time

import paho.mqtt.client as mqtt


TCP_HOST = os.getenv('BRIDGE_TCP_HOST', '0.0.0.0')
TCP_PORT = int(os.getenv('LED_TCP_PORT', '8102'))
MQTT_HOST = os.getenv('MQTT_HOST', '127.0.0.1')
MQTT_PORT = int(os.getenv('MQTT_PORT', '1883'))
MQTT_USER = os.getenv('MQTT_USER', 'iot')
MQTT_PASS = os.getenv('MQTT_PASS', 'CHANGE_ME')
MQTT_TOPIC_CMD = 'stm32/led/cmd'
MQTT_TOPIC_STATUS = 'stm32/led/status'
MQTT_TOPIC_DEVICE = 'stm32/device/status'
PING_INTERVAL = 15


logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s [%(levelname)s] %(message)s'
)
log = logging.getLogger('led_bridge')


class LedBridge:
    def __init__(self):
        self.device_conn = None
        self.device_lock = threading.Lock()
        self.mqtt_client = None
        self.running = True

    def start(self):
        self.mqtt_client = mqtt.Client(
            callback_api_version=mqtt.CallbackAPIVersion.VERSION1,
            client_id='led_bridge'
        )
        self.mqtt_client.username_pw_set(MQTT_USER, MQTT_PASS)
        self.mqtt_client.on_connect = self._on_mqtt_connect
        self.mqtt_client.on_message = self._on_mqtt_message
        self.mqtt_client.will_set(MQTT_TOPIC_DEVICE, 'OFFLINE', retain=True)
        self.mqtt_client.connect(MQTT_HOST, MQTT_PORT, keepalive=60)
        self.mqtt_client.loop_start()

        tcp_thread = threading.Thread(target=self._tcp_server, daemon=True)
        tcp_thread.start()

        hb_thread = threading.Thread(target=self._heartbeat_loop, daemon=True)
        hb_thread.start()

        log.info('LED Bridge started - TCP:%d, MQTT:%s:%d', TCP_PORT, MQTT_HOST, MQTT_PORT)

        try:
            while self.running:
                time.sleep(1)
        except KeyboardInterrupt:
            log.info('Shutting down...')
            self.running = False
            self.mqtt_client.publish(MQTT_TOPIC_DEVICE, 'OFFLINE', retain=True)
            self.mqtt_client.disconnect()

    def _on_mqtt_connect(self, client, userdata, flags, rc):
        log.info('MQTT connected (rc=%d)', rc)
        client.subscribe(MQTT_TOPIC_CMD)
        status = 'ONLINE' if self.device_conn else 'OFFLINE'
        client.publish(MQTT_TOPIC_DEVICE, status, retain=True)

    def _on_mqtt_message(self, client, userdata, msg):
        cmd = msg.payload.decode('utf-8', errors='ignore').strip()
        if not cmd:
            return

        log.info('MQTT -> Device: %s', cmd)
        self._send_to_device(cmd + '\n')

    def _tcp_server(self):
        srv = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        srv.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        srv.bind((TCP_HOST, TCP_PORT))
        srv.listen(1)
        log.info('TCP listening on %s:%d', TCP_HOST, TCP_PORT)

        while self.running:
            try:
                conn, addr = srv.accept()
                log.info('Device connected: %s:%d', addr[0], addr[1])

                with self.device_lock:
                    if self.device_conn:
                        try:
                            self.device_conn.close()
                        except Exception:
                            pass
                    self.device_conn = conn

                self.mqtt_client.publish(MQTT_TOPIC_DEVICE, 'ONLINE', retain=True)

                t = threading.Thread(
                    target=self._handle_device, args=(conn, addr), daemon=True
                )
                t.start()
            except Exception as e:
                if self.running:
                    log.error('TCP accept error: %s', e)
                    time.sleep(1)

    def _handle_device(self, conn, addr):
        buf = ''
        conn.settimeout(30)

        try:
            conn.sendall(b'STATUS\n')
        except Exception:
            pass

        while self.running:
            try:
                data = conn.recv(1024)
                if not data:
                    break

                buf += data.decode('utf-8', errors='ignore')

                while '\n' in buf:
                    line, buf = buf.split('\n', 1)
                    line = line.strip()
                    if not line:
                        continue

                    log.info('Device -> MQTT: %s', line)

                    if line == 'PONG':
                        continue

                    self.mqtt_client.publish(MQTT_TOPIC_STATUS, line, retain=False)
            except socket.timeout:
                continue
            except Exception as e:
                log.error('Device read error: %s', e)
                break

        log.info('Device handler exiting: %s:%d', addr[0], addr[1])
        with self.device_lock:
            if self.device_conn is conn:
                self.device_conn = None
                self.mqtt_client.publish(MQTT_TOPIC_DEVICE, 'OFFLINE', retain=True)
        try:
            conn.close()
        except Exception:
            pass

    def _send_to_device(self, data):
        with self.device_lock:
            if not self.device_conn:
                log.warning('No device connected, command dropped')
                return False

            try:
                self.device_conn.sendall(data.encode('utf-8'))
                return True
            except Exception as e:
                log.error('Send to device failed: %s', e)
                return False

    def _heartbeat_loop(self):
        while self.running:
            time.sleep(PING_INTERVAL)
            with self.device_lock:
                if self.device_conn:
                    try:
                        self.device_conn.sendall(b'PING\n')
                    except Exception:
                        log.warning('Heartbeat send failed')


if __name__ == '__main__':
    bridge = LedBridge()
    bridge.start()
