FROM ghcr.io/linuxserver/grocy:latest
USER root
COPY root/ /
EXPOSE 80
VOLUME /config
