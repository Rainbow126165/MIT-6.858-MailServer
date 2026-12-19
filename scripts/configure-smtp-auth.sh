#!/bin/bash
set -euo pipefail

SECRET=/root/work/smtp-secret.env
if [ ! -r "$SECRET" ]; then
    echo "Missing $SECRET" >&2
    exit 1
fi

# Read smtp-secret.env, write the Postfix SASL map, and generate the
# non-secret runtime configuration for the PHP page. The password is never
# printed and never stored in the runtime JSON file.
eval "$(python3 - "$SECRET" <<'PY'
import grp
import json
import os
import shlex
import sys
from pathlib import Path

vals = {}
for raw in Path(sys.argv[1]).read_text().splitlines():
    line = raw.rstrip("\n")
    if not line or line.lstrip().startswith("#") or "=" not in line:
        continue
    key, value = line.split("=", 1)
    vals[key.strip()] = value

required = [
    "SMTP_HOST", "SMTP_PORT", "SMTP_USER", "SMTP_PASS",
    "FROM_ADDR", "FROM_NAME", "ALLOWED_DOMAINS",
    "PUBLIC_HOST", "MAIL_SUBJECT",
]
for key in required:
    if not vals.get(key):
        raise SystemExit("Missing " + key + " in " + sys.argv[1])

host = vals["SMTP_HOST"]
port = vals["SMTP_PORT"]
user = vals["SMTP_USER"]
password = vals["SMTP_PASS"]

sasl_path = Path("/etc/postfix/sasl_passwd")
sasl_path.write_text(f"[{host}]:{port} {user}:{password}\n")
os.chmod(sasl_path, 0o600)

allowed_domains = []
for domain in vals["ALLOWED_DOMAINS"].split(","):
    domain = domain.strip().lower()
    if domain and domain not in allowed_domains:
        allowed_domains.append(domain)
if not allowed_domains:
    raise SystemExit("ALLOWED_DOMAINS is empty")

config_dir = Path("/etc/mailserver")
config_dir.mkdir(mode=0o750, parents=True, exist_ok=True)
www_gid = grp.getgrnam("www-data").gr_gid
os.chmod(config_dir, 0o750)
os.chown(config_dir, 0, www_gid)
config_data = {
    "from_addr": vals["FROM_ADDR"],
    "from_name": vals["FROM_NAME"],
    "allowed_domains": allowed_domains,
    "public_host": vals["PUBLIC_HOST"],
    "mail_subject": vals["MAIL_SUBJECT"],
}
config_path = config_dir / "config.json"
config_path.write_text(
    json.dumps(config_data, ensure_ascii=False, indent=2) + "\n",
    encoding="utf-8",
)
os.chmod(config_path, 0o640)
os.chown(config_path, 0, www_gid)

print("RELAY_HOST=" + shlex.quote(host))
print("RELAY_PORT=" + shlex.quote(port))
PY
)"

postmap /etc/postfix/sasl_passwd
chown root:postfix /etc/postfix/sasl_passwd /etc/postfix/sasl_passwd.db
chmod 640 /etc/postfix/sasl_passwd /etc/postfix/sasl_passwd.db

postconf -e \
    "relayhost = [${RELAY_HOST}]:${RELAY_PORT}" \
    'smtp_tls_wrappermode = yes' \
    'smtp_tls_security_level = encrypt' \
    'smtp_tls_CAfile = /etc/ssl/certs/ca-certificates.crt' \
    'smtp_tls_mandatory_protocols = >=TLSv1.2' \
    'smtp_sasl_auth_enable = yes' \
    'smtp_sasl_password_maps = hash:/etc/postfix/sasl_passwd' \
    'smtp_sasl_security_options = noanonymous' \
    'smtp_sasl_tls_security_options = noanonymous' \
    'smtp_sasl_mechanism_filter = login, plain'

postfix check
systemctl restart postfix
echo "SMTP relay configured for [${RELAY_HOST}]:${RELAY_PORT}"
