<?php
return [
    'lang_label' => 'Language:',
    'page_title' => 'Lab 4 Email Script',
    'page_h1' => 'Lab 4 Email Script',
    'intro' => 'You can use this server side script to send automated course notification emails from client-side JavaScript. For example, clicking this client-side hyperlink will cause an email to be sent by our web server ({{PUBLIC_HOST}}). This service only accepts recipients at {{ALLOWED_DOMAINS}} and its subdomains, and it stores a local copy and a log entry for each sent message. Another copy of the email always goes to {{FROM_ADDR}}, so that we can monitor abuse and you can receive credit for your work.',
    'random' => 'The random argument is ignored, but ensures that the browser bypasses its cache when downloading the image. We suggest that you use the random argument in your scripts as well. Newlines are not allowed in javascript: links; if this bothers you, try <a href="https://meyerweb.com/eric/tools/dencoder/">URL encoding</a>.',
    'payload' => 'The payload value must be a one-time verification code issued by the course administrator (for example, using the mailserver-issue-code command over SSH). The code is included in the email body. This service does not accept passwords, cookies, tokens, or arbitrary message content.',
    'test_heading' => 'Test form',
    'test_intro' => "If you just want to try out the script, you can use this form. (For your actual attacks in lab 4, you'll probably want to use the JavaScript image technique shown above.)",
    'form_to' => 'To:',
    'form_to_hint' => '(@{{ALLOWED_DOMAINS}} e-mail address)',
    'form_payload' => 'Payload:',
    'form_submit' => 'Send Email',
    'form_submit_hint' => '(the information you stole)',
];
