# What TravelSetu runs on in a codespace: Ubuntu 24.04 with PHP 8.3, MySQL 8 and Node 22.
FROM mcr.microsoft.com/devcontainers/base:ubuntu-24.04

# The database is made during the installation and takes its language from here.
ENV LANG=C.UTF-8

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        composer php8.3-cli php8.3-curl php8.3-gd php8.3-intl php8.3-mbstring php8.3-mysql php8.3-xml php8.3-zip \
        mysql-server mysql-client unzip \
    && rm -rf /var/lib/apt/lists/*

# The same upload sizes as in the developer guide, "Going live".
RUN printf 'upload_max_filesize = 16M\npost_max_size = 160M\n' > /etc/php/8.3/cli/conf.d/90-travelsetu.ini

ARG NODE_VERSION=22.24.0
RUN curl -fsSL "https://nodejs.org/dist/v$NODE_VERSION/node-v$NODE_VERSION-linux-$(dpkg --print-architecture | sed s/amd64/x64/).tar.xz" \
    | tar -xJ -C /usr/local --strip-components=1 --no-same-owner
