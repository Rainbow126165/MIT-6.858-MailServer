# MIT 6.858 邮件系统部署

原课程网址：`http://css.csail.mit.edu/6.858/2014/labs/sendmail.php`   
本项目部署网址：`http://<SERVER_IP>/6.858/2014/labs/sendmail.php`   

## 软件配置与邮件规则

- Debian 13.8；Nginx 1.26.3；PHP 8.4 FPM + `php8.4-sqlite3`；Postfix 3.10.13。
- Postfix 仅监听回环地址，`smtp` 客户端关闭 chroot，不开放公网中继。
- 上游 SMTP：`smtp.***.com:465`，SMTPS，TLS 1.2+，SMTP AUTH（LOGIN/PLAIN）。
- 收件人仅限 `***.***.cn` 及其子域；每封邮件另向 `FROM_ADDR` 发送一份隐藏备份副本。
- Nginx 每 IP 限流 30 次/分钟，突发 10 次。

## 文件布局

```text
/mailserver/                    源码、config/、scripts/、README、smtp-secret.env
/var/www/mailserver/            实际网页（sendmail.php、语言文件、CSS）
/var/lib/mailserver/            db/codes.sqlite、logs/send.log、archive/
/etc/nginx/sites-{available,enabled}/mailserver
/etc/nginx/conf.d/mailserver-ratelimit.conf
/etc/logrotate.d/mailserver
/usr/local/bin/mailserver-issue-code
/etc/postfix/{main.cf,master.cf,sasl_passwd,sasl_passwd.db}
/etc/postfix/{main.cf,master.cf}.mailserver.bak
/etc/mailserver/config.json      运行配置
/etc/aliases                     包含 noreply: root
/var/log/nginx/mailserver.{access,error}.log
/var/log/journal/                journald 历史日志
```

## 邮箱配置

创建 `/mailserver/smtp-secret.env`（权限 600，被 `.gitignore` 忽略）：

```sh
umask 077
cat > /mailserver/smtp-secret.env <<'EOF'
PUBLIC_HOST=服务器地址
SMTP_HOST=smtp.***.com
SMTP_PORT=465
SMTP_USER=发件方邮箱
SMTP_PASS=发件方邮箱SMTP授权码
FROM_ADDR=发件方邮箱
ALLOWED_DOMAINS=允许的收件域名
FROM_NAME=发件人显示名称
MAIL_SUBJECT=邮件主题
EOF
```

```sh
bash /mailserver/scripts/configure-smtp-auth.sh
```

该脚本生成 `/etc/postfix/sasl_passwd` 和 `.db`，配置 Postfix `relayhost`、SASL 认证，并根据 `smtp-secret.env` 生成 `/etc/mailserver/config.json` 供网页和 PHP 使用。`smtp-secret.env` 不进入 Git，项目源码中只保留占位符。

## 首次部署

仓库内容位于 `/mailserver/`，填写上述邮箱配置后：

```sh
export DEBIAN_FRONTEND=noninteractive
echo "postfix postfix/main_mailer_type select Internet Site" | debconf-set-selections
echo "postfix postfix/mailname string mailserver.local" | debconf-set-selections
apt-get update
apt-get install -y nginx php-fpm php-cli php8.4-sqlite3 postfix acl ca-certificates
bash /mailserver/scripts/install-web.sh
bash /mailserver/scripts/configure-postfix.sh
```

`install-web.sh` 部署网页、Nginx/logrotate 配置、数据目录和 CLI；`configure-postfix.sh` 设置 Postfix 并调用 SMTP 认证脚本。

## 服务管理

```sh
systemctl status nginx php8.4-fpm postfix --no-pager
systemctl start nginx php8.4-fpm postfix
systemctl stop nginx php8.4-fpm postfix
systemctl restart nginx php8.4-fpm postfix
nginx -t && systemctl reload nginx
systemctl reload php8.4-fpm
postfix check && systemctl reload postfix
```

修改监听端口、Postfix `master.cf`/`inet_interfaces` 等启动配置时使用 `restart`。三个服务已设置开机自启动。

## 测试与日志

```sh
tail -f /var/lib/mailserver/logs/send.log
journalctl -u postfix --since '10 minutes ago' --no-pager
tail -n 50 /var/log/nginx/mailserver.access.log
tail -n 50 /var/log/nginx/mailserver.error.log
ls -lt /var/lib/mailserver/archive/YYYY/MM/DD/

# 查看待寄邮件队列
mailq
# 清空待寄邮件队列（需谨慎）
postsuper -d ALL
# 邮件过多阻塞时，关闭提交权限
postconf -e 'authorized_submit_users = root'
systemctl reload postfix
# 恢复提交权限
postconf -e 'authorized_submit_users = static:anyone'
systemctl reload postfix
```

成功时返回 `Sent!`；非白名单域名返回 403；无效或已使用验证码返回 400。`send.log` 为 JSON Lines；实际 SMTP 投递状态看 Postfix 日志中的 `status=sent`。

## 清理实验环境

```sh
systemctl stop nginx php8.4-fpm postfix
for f in main master; do
    if [ -f "/etc/postfix/$f.cf.mailserver.bak" ]; then
        cp -a "/etc/postfix/$f.cf.mailserver.bak" "/etc/postfix/$f.cf"
        rm -f "/etc/postfix/$f.cf.mailserver.bak"
    fi
done
rm -f /etc/postfix/sasl_passwd /etc/postfix/sasl_passwd.db
rm -f /etc/nginx/sites-enabled/mailserver /etc/nginx/sites-available/mailserver \
      /etc/nginx/conf.d/mailserver-ratelimit.conf /etc/logrotate.d/mailserver \
      /usr/local/bin/mailserver-issue-code
rm -f /var/log/nginx/mailserver.access.log* /var/log/nginx/mailserver.error.log*
rm -rf /var/www/mailserver /var/lib/mailserver /mailserver
sed -i '/^noreply:[[:space:]]*root$/d' /etc/aliases
newaliases
```

`install-web.sh` 会移除 `/etc/nginx/sites-enabled/default`；如需恢复：`ln -sfn /etc/nginx/sites-available/default /etc/nginx/sites-enabled/default && nginx -t`。

journald 历史日志位于 `/var/log/journal/`，可用 `journalctl --vacuum-time=7d` 或 `journalctl --vacuum-size=50M` 清理。仅在服务器专用于本实验时卸载软件：`apt-get purge -y nginx php-fpm php-cli php8.4-sqlite3 postfix && apt-get autoremove -y`。
