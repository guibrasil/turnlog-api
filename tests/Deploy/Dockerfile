# A server like production: its version of MariaDB, PHP 8.3, Git and Composer. Used by bin/test-deploy.
FROM mariadb:12.3.4

RUN apt-get update \
 && apt-get install --yes --no-install-recommends \
      ca-certificates composer curl git unzip \
      php8.3-bcmath php8.3-cli php8.3-curl php8.3-gd php8.3-intl php8.3-mbstring php8.3-mysql php8.3-xml php8.3-zip \
 && rm -rf /var/lib/apt/lists/*
