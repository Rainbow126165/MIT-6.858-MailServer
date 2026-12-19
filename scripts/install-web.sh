#!/bin/bash
set -euo pipefail

SRC="$(cd "$(dirname "$0")/../config/web" && pwd)"
WEBROOT=/var/www/mailserver
LABS="$WEBROOT/6.858/2014/labs"

install -d -o root -g root -m 755 "$WEBROOT" "$WEBROOT/6.858" "$WEBROOT/6.858/2014"
install -d -o root -g root -m 755 "$LABS" "$WEBROOT/bin"
install -d -o root -g root -m 755 "$LABS/lang"
install -o root -g root -m 644 "$SRC/sendmail.php" "$LABS/sendmail.php"
install -o root -g root -m 644 "$SRC/sendmail-page.html" "$LABS/sendmail-page.html"
install -o root -g root -m 644 "$SRC/labs.css" "$LABS/labs.css"
install -o root -g root -m 644 "$SRC/lang/zh.php" "$LABS/lang/zh.php"
install -o root -g root -m 644 "$SRC/lang/en.php" "$LABS/lang/en.php"
install -o root -g root -m 644 "$SRC/issue-code.php" "$WEBROOT/bin/issue-code.php"

install -d -o root -g www-data -m 750 /var/lib/mailserver
install -d -o www-data -g www-data -m 750 \
    /var/lib/mailserver/archive \
    /var/lib/mailserver/logs \
    /var/lib/mailserver/db

cat > /usr/local/bin/mailserver-issue-code <<'WRAPPER'
#!/bin/sh
set -eu
umask 027
exec /usr/sbin/runuser -u www-data -- /usr/bin/php /var/www/mailserver/bin/issue-code.php "$@"
WRAPPER
chmod 755 /usr/local/bin/mailserver-issue-code

install -o root -g root -m 644 /root/work/config/nginx/mailserver.conf \
    /etc/nginx/sites-available/mailserver
install -o root -g root -m 644 /root/work/config/nginx/mailserver-ratelimit.conf \
    /etc/nginx/conf.d/mailserver-ratelimit.conf
install -o root -g root -m 644 /root/work/config/logrotate/mailserver \
    /etc/logrotate.d/mailserver

ln -sfn /etc/nginx/sites-available/mailserver /etc/nginx/sites-enabled/mailserver
rm -f /etc/nginx/sites-enabled/default
nginx -t
if systemctl is-active --quiet nginx; then
    systemctl reload nginx
else
    systemctl start nginx
fi
if systemctl is-active --quiet php8.4-fpm; then
    systemctl reload php8.4-fpm
else
    systemctl start php8.4-fpm
fi

chmod 640 /var/lib/mailserver/db/codes.sqlite 2>/dev/null || true
chmod 640 /var/lib/mailserver/logs/send.log 2>/dev/null || true
