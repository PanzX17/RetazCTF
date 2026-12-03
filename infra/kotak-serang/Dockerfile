# Kotak Serang: lightweight Kali desktop shown in the browser through noVNC (KEPUTUSAN butir 30).
# It holds no flag, no secret and no challenge code. It only reaches the student's own booth
# ("sasaran") on the per-booth internal network. Build: scripts/build-kotak-serang.sh
FROM kalilinux/kali-rolling@sha256:69a9a33d98a584a537bd0f7144d20c3b6d23f3bafa9ffcf0cadf4c5f186d02ff

ENV DEBIAN_FRONTEND=noninteractive LANG=C.UTF-8

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      xfce4-session xfwm4 xfce4-panel xfdesktop4 xfce4-settings xfce4-terminal thunar \
      dbus-x11 x11-xserver-utils xfonts-base fonts-dejavu-core \
      tigervnc-standalone-server tigervnc-tools novnc websockify \
      kali-themes kali-defaults-desktop \
      firefox-esr burpsuite \
      curl wget ca-certificates nmap sqlmap ffuf gobuster john wordlists \
      mousepad less nano procps iputils-ping netcat-openbsd dnsutils python3 \
 && (gzip -dc /usr/share/wordlists/rockyou.txt.gz > /usr/share/wordlists/rockyou.txt 2>/dev/null || true) \
 && rm -f /usr/share/wordlists/rockyou.txt.gz \
 && apt-get clean && rm -rf /var/lib/apt/lists/* /usr/share/doc/* /usr/share/man/*

# Panel plugins and wallpaper the Kali XFCE defaults expect, so the desktop looks like Kali.
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      xfce4-whiskermenu-plugin xfce4-cpugraph-plugin xfce4-genmon-plugin xfce4-notifyd \
      xfce4-power-manager-plugins xfce4-pulseaudio-plugin kali-menu kali-wallpapers-2026 \
 && apt-get clean && rm -rf /var/lib/apt/lists/* /usr/share/doc/* /usr/share/man/*

# Unprivileged desktop user, no sudo.
RUN useradd -m -u 1000 -s /bin/bash kali && rm -rf /home/kali/*

COPY rootfs/ /
RUN chmod 0755 /opt/kotak/start.sh && chmod -R a+rX /opt/kotak

USER kali
WORKDIR /home/kali
EXPOSE 6080
ENTRYPOINT ["/opt/kotak/start.sh"]
