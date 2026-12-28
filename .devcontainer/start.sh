#!/usr/bin/env bash
# Runs each time somebody opens the codespace: database, web server, background worker and timer.
set -euo pipefail
cd "$(dirname "$0")/.."

# GitHub shows port 8000 at a private https address and passes every visit on, so its word about the address counts.
if [[ "${CODESPACES:-}" == true ]]; then
    address="https://$CODESPACE_NAME-8000.$GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN"
    sed -i "s|^APP_URL=.*|APP_URL=$address|; s|^TRUSTED_PROXIES=.*|TRUSTED_PROXIES=*|" .env
fi

sudo service mysql start
until sudo mysqladmin ping --silent; do sleep 1; done
php artisan migrate --force

# Keeps a program running, also after it stopped. What already runs is left alone.
keep() {
    setsid nohup flock --nonblock "/tmp/travelsetu-$1.lock" bash -c "while true; do $2; sleep 1; done" \
        >> "storage/logs/$1.log" 2>&1 < /dev/null &
}
keep web 'PHP_CLI_SERVER_WORKERS=4 php artisan serve --port=8000 --no-reload'
keep worker 'php artisan queue:work --queue=messages,schedule,default --sleep=1 --tries=3 --max-time=300'
keep timer 'php artisan schedule:work'

curl --silent --fail --output /dev/null --retry 30 --retry-delay 1 --retry-connrefused http://localhost:8000/up

cat <<TEXT

  TravelSetu is running: $(sed -n 's/^APP_URL=//p' .env)

  Sign in as     maya@dasuholidays.example      (the owner of a sample agency)
  or as          admin@travelsetu.example       (the platform admin)
  Password       password

  No new tab? Open "Ports" at the bottom and click the globe next to TravelSetu.

TEXT
