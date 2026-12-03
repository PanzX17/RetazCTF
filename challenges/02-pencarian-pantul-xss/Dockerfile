# Booth image. Build with scripts/build-challenge-images.sh, which supplies the
# "booth-runtime" build context (infra/booth-runtime) and the tag from challenge.yaml.
FROM php:8.2-alpine

RUN addgroup -g 1001 kancil && adduser -D -u 1001 -G kancil kancil

WORKDIR /var/www/html
# Files stay owned by root: the application user can read them but not change them.
COPY src/ ./src/
COPY runtime/ ./
COPY --from=booth-runtime kancil.php ./kancil.php

USER kancil
EXPOSE 8080

CMD ["php", "-d", "display_errors=0", "-d", "log_errors=1", "-S", "0.0.0.0:8080", "-t", "/var/www/html", "/var/www/html/router.php"]
