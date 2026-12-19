#!/bin/bash
set -euo pipefail

# Keep a one-time backup of the distribution configuration.
if [ ! -f /etc/postfix/main.cf.mailserver.bak ]; then
    cp -a /etc/postfix/main.cf /etc/postfix/main.cf.mailserver.bak
fi
if [ ! -f /etc/postfix/master.cf.mailserver.bak ]; then
    cp -a /etc/postfix/master.cf /etc/postfix/master.cf.mailserver.bak
fi

postconf -e \
    'myhostname = mailserver.local' \
    'myorigin = $myhostname' \
    'inet_interfaces = loopback-only' \
    'mydestination = $myhostname, localhost' \
    'mynetworks = 127.0.0.0/8 [::1]/128' \
    'smtp_tls_wrappermode = yes' \
    'smtp_tls_security_level = encrypt' \
    'smtp_tls_CAfile = /etc/ssl/certs/ca-certificates.crt' \
    'smtp_tls_mandatory_protocols = >=TLSv1.2' \
    'smtp_destination_recipient_limit = 1' \
    'smtpd_relay_restrictions = permit_mynetworks, defer_unauth_destination' \
    'disable_vrfy_command = yes' \
    'smtpd_banner = $myhostname ESMTP'

# Postfix runs the SMTP client chrooted on Debian by default. The system CA
# bundle is not inside that chroot, so disable chroot for the smtp agent.
python3 - <<'PY'
from pathlib import Path

path = Path('/etc/postfix/master.cf')
lines = path.read_text().splitlines()
for i, line in enumerate(lines):
    if line.startswith('smtp      unix'):
        parts = line.split()
        if len(parts) >= 8 and parts[4] != 'n':
            parts[4] = 'n'
            lines[i] = '  '.join(parts)
            path.write_text('\n'.join(lines) + '\n')
        break
PY

# Local bounces/reports for the no-reply sender go to root's mailbox.
if ! grep -q '^noreply:' /etc/aliases; then
    echo 'noreply: root' >> /etc/aliases
fi
newaliases

# Avoid a harmless "not owned by root" warning from the Postfix chroot
# maintenance scripts.
chown root:root /var/spool/postfix/etc/resolv.conf 2>/dev/null || true

postfix check
if [ -f /root/work/scripts/configure-smtp-auth.sh ] && [ -f /root/work/smtp-secret.env ]; then
    bash /root/work/scripts/configure-smtp-auth.sh
else
    systemctl restart postfix
fi
