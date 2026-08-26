# Grocy on Railway.
#
# LinuxServer.io publishes the image Grocy's own README points at, and it is correct as
# far as it goes: nginx + php-fpm + Grocy on one volume. What it does not do is anything
# Railway-specific, and four of those gaps matter enough to need an image of their own:
#
#   * Grocy seeds the login admin/admin and expects a human to change it in the UI.
#   * nginx listens on a fixed port 80 and sizes its worker pool from the host's core
#     count, which on a Railway host is 48 against an 8-core quota.
#   * Every route worth health-checking is behind authentication.
#   * The session cookie ships with no HttpOnly, Secure or SameSite flag, in an app with
#     no CSRF tokens.
#
# Everything else - s6 supervision, the user mapping, the /config layout - is left to the
# base image, so `latest` keeps tracking upstream Grocy releases.
FROM ghcr.io/linuxserver/grocy:latest

# The base image ends as root already; restated because COPY and RUN inherit USER and a
# non-root inherit would fail these steps with a bare exit code.
USER root

COPY root/ /

RUN set -eux; \
    echo "**** harden the session cookie ****"; \
    php /app/railway/patches/harden-session-cookie.php; \
    echo "**** syntax-check everything this image adds or edits ****"; \
    php -l /app/railway/bootstrap.php; \
    php -l /app/railway/backup.php; \
    php -l /app/www/public/healthz.php; \
    find /app/www/middleware -name '*.php' -exec php -l {} \; >/dev/null; \
    bash -n /etc/s6-overlay/s6-rc.d/init-railway/run; \
    echo "**** permissions ****"; \
    chmod +x /etc/s6-overlay/s6-rc.d/init-railway/run; \
    chmod 0644 /etc/crontabs/abc

# No EXPOSE and no VOLUME here on purpose: a `VOLUME` instruction makes Railway's builder
# fail the BUILD_IMAGE step in under two seconds with an entirely empty build log. The
# base image declares both anyway, and Railway's own volume is what actually persists
# /config.
