<?php
return [
    'lang_label' => '语言：',
    'page_title' => '实验 4 邮件脚本',
    'page_h1' => '实验 4 邮件脚本',
    'intro' => '你可以使用此服务器端脚本从客户端 JavaScript 发送自动化的课程通知邮件。例如，点击下面的客户端超链接会让我们的 Web 服务器（{{PUBLIC_HOST}}）发送一封邮件。本服务只接受发往 {{ALLOWED_DOMAINS}} 及其子域的收件人，并为每封发送的邮件保存本地副本和日志记录。另外，每封邮件的副本始终会发送至 {{FROM_ADDR}}，以便监视是否存在滥用，同时用来验收你的成果。',
    'random' => 'random 参数会被忽略，但它可以确保浏览器在下载图片时绕过缓存。我们建议你在脚本中同样使用 random 参数。javascript: 链接中不允许换行；如果这给你带来不便，可以尝试 <a href="https://meyerweb.com/eric/tools/dencoder/">URL 编码</a>。',
    'payload' => 'payload 的值必须是由课程管理员签发的一次性验证码（例如通过 SSH 运行 mailserver-issue-code 命令签发）。该验证码会包含在邮件正文中。本服务不接受密码、Cookie、令牌或任意消息内容。',
    'test_heading' => '测试表单',
    'test_intro' => '如果你只是想试用这个脚本，可以使用下面的表单。（对于实验 4 中的实际攻击，你大概会想使用上面展示的 JavaScript 图片技术。）',
    'form_to' => 'To:',
    'form_to_hint' => '(@{{ALLOWED_DOMAINS}} e-mail address)',
    'form_payload' => 'Payload:',
    'form_submit' => '发送邮件',
    'form_submit_hint' => '(the information you stole)',
];
