#!/bin/bash
# Starts the desktop inside a read-only container. /home/kali and /tmp are tmpfs, so the
# skeleton (panel, Firefox profile, Burp temp dir) is copied in on every start.
set -euo pipefail

export HOME=/home/kali USER=kali DISPLAY=:1
cp -a /opt/kotak/skel/. "$HOME"/ 2>/dev/null || true
mkdir -p "$HOME/.cache/tmp" "$HOME/Desktop"
export TMPDIR="$HOME/.cache/tmp"
# Burp (Java) unpacks native libraries; keep them on the home tmpfs, not on noexec /tmp.
export _JAVA_OPTIONS="-Djava.io.tmpdir=$TMPDIR -Xmx512m"

# Xvnc listens on loopback only. Authentication is done by the orchestrator proxy, and only
# websockify on :6080 is reachable from the booth network.
Xvnc :1 -geometry "${KOTAK_GEOMETRY:-1366x768}" -depth 24 -localhost yes -rfbport 5901 \
  -SecurityTypes None -AlwaysShared -AcceptSetDesktopSize=1 -nolisten tcp >"$TMPDIR/xvnc.log" 2>&1 &

for _ in $(seq 1 50); do
  [ -S /tmp/.X11-unix/X1 ] && break
  sleep 0.1
done

dbus-launch --exit-with-session startxfce4 >"$TMPDIR/xfce.log" 2>&1 &

# Serve the noVNC page and bridge WebSocket to the VNC port.
exec websockify --web /usr/share/novnc 0.0.0.0:6080 127.0.0.1:5901
