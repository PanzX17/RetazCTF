# Dockerfile Tantangan 1: Berkas Cadangan Konfigurasi yang Terlupa
FROM php:8.2-alpine

# Jalankan sebagai non-root user untuk isolasi keamanan
RUN addgroup -g 1001 kancil && \
    adduser -D -u 1001 -G kancil kancil && \
    mkdir -p /var/www/html/public && \
    chown -R kancil:kancil /var/www/html

WORKDIR /var/www/html

COPY --chown=kancil:kancil src/ /var/www/html/

USER kancil

EXPOSE 8080

CMD ["php", "-S", "0.0.0.0:8080", "-t", "/var/www/html/public", "/var/www/html/router.php"]

