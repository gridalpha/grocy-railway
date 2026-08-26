FROM ghcr.io/linuxserver/grocy:latest
COPY railway.json /tmp/railway.json
VOLUME /config
