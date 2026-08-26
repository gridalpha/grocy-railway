FROM ghcr.io/linuxserver/grocy:latest
USER root
COPY railway.json /tmp/railway.json
EXPOSE 80
VOLUME /config
