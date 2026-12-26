<?php
/**
 * 本地私有配置示例
 *
 * 复制本文件为同目录下的 config.local.php 并按实际环境填写；
 * config.local.php 已被 .gitignore 忽略，不会被提交到版本库。
 * 也可以通过同名环境变量提供（SHORTURL_*）。
 */
if (!defined('APP')) {
    http_response_code(403);
    exit;
}

/* 站点名称（默认 Should We） */
// define('SITE_NAME', 'Should We');

/* 后台访问与 OAuth 回调使用的唯一主域名（其余域名访问后台会 302 到该域名） */
define('OAUTH_CANONICAL_HOST', 's.example.com');

/* OAuth 应用配置（授权码模式，兼容 Cloudreve 等 OAuth 服务） */
define('OAUTH_REDIRECT_URI', 'https://s.example.com');
define('OAUTH_CLIENT_ID', 'your-client-id');
define('OAUTH_CLIENT_SECRET', 'your-client-secret');
define('OAUTH_AUTHORIZE_ENDPOINT', 'https://id.example.com/session/authorize');
define('OAUTH_TOKEN_ENDPOINT', 'https://id.example.com/api/v4/session/oauth/token');
define('OAUTH_USERINFO_ENDPOINT', 'https://id.example.com/api/v4/session/oauth/userinfo');
define('OAUTH_SCOPES', 'openid email profile');

/* 额外允许指向本站自身的域名别名（当前请求域名会自动加入，无需重复填写） */
define('SELF_HOSTS', []);
