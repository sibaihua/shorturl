# Should We · 短网址服务

一个轻量、自托管的短网址系统：原生 PHP + SQLite，无框架、无 Composer 依赖，自带管理后台、REST API 与二维码功能。

![短链管理后台](docs/screenshots/links.png)

| 二维码弹窗 | API 文档 | 登录页 |
| :---: | :---: | :---: |
| ![二维码弹窗](docs/screenshots/qr-dialog.png) | ![API 文档](docs/screenshots/docs.png) | ![登录页](docs/screenshots/login.png) |

| API 令牌 | 手机端 |
| :---: | :---: |
| ![API 令牌](docs/screenshots/tokens.png) | ![手机端短链管理](docs/screenshots/links-mobile.png) |

## 功能特性

- **短链管理**：创建、编辑、搜索、分页、删除、备注、有效期（过期返回 410）；自定义字符支持 1–64 位（后台可调），留空自动生成（默认 4 位，后台可调）
- **OAuth 2.0 单点登录**：后台仅允许 OAuth 授权码模式登录，首个登录账号自动绑定为管理员，之后其他账号拒绝；兼容 Cloudreve 等 OAuth 实现
- **REST API v1**：Bearer Token 或 `X-API-Key` 鉴权，令牌 sha256 哈希存储，按令牌 120 次/分钟限流，开启 CORS
- **公开 API 文档**：`/docs` 无需登录即可查看完整接口说明与示例
- **短链二维码**：公开路由 `/qr/{code}.png|.svg` 与 API 接口，支持尺寸、边距、下载、ETag/304；后台行内预览与下载
- **访问统计**：累计点击与每日点击统计
- **性能优化**：APCu 热点短链缓存、点击计数共享内存缓冲 + 定时批量落库、跳转响应后异步记账（`fastcgi_finish_request`）
- **安全**：PDO 预处理、CSRF 防护、会话加固、登录账号白名单、nginx 禁止访问内部目录
- **界面**：响应式后台、明暗主题、扁平浅色设计、无衬线字体

## 环境要求

- PHP **8.1+**（已在 PHP 8.4 测试）
- 扩展：`pdo_sqlite`、`curl`（OAuth 换取令牌）、`gd`（PNG 二维码；SVG 不需要）
- 可选：`apcu`（高并发缓存与点击缓冲，未安装时自动回退 SQLite 路径）
- Web 服务器：nginx / Apache 等均可，需将非静态请求交给 `index.php`

## 快速开始

```bash
git clone https://github.com/<your-name>/shorturl.git /var/www/shorturl
cd /var/www/shorturl
cp inc/config.example.php inc/config.local.php
# 编辑 inc/config.local.php，填写主域名、OAuth 客户端等
```

确保 Web 用户对 `storage/` 目录有写权限（数据库会在首次请求时自动创建）：

```bash
mkdir -p storage && chown -R www-data:www-data storage
```

### 配置

站点与 OAuth 配置来自三处，优先级从高到低：

1. `inc/config.local.php`（本地私有文件，已被 `.gitignore` 忽略）
2. 环境变量：`SHORTURL_SITE_NAME`、`SHORTURL_CANONICAL_HOST`、`SHORTURL_OAUTH_CLIENT_ID`、`SHORTURL_OAUTH_CLIENT_SECRET`、`SHORTURL_OAUTH_AUTHORIZE_ENDPOINT`、`SHORTURL_OAUTH_TOKEN_ENDPOINT`、`SHORTURL_OAUTH_USERINFO_ENDPOINT`、`SHORTURL_OAUTH_SCOPES`
3. 代码默认值（占位域名 `s.example.com` / `id.example.com`，未配置密钥时无法登录后台）

需要配置的 OAuth 参数示例：

```php
define('OAUTH_CANONICAL_HOST', 's.example.com');   // 后台固定访问的主域名
define('OAUTH_REDIRECT_URI', 'https://s.example.com'); // 回调落到 /?code=...&state=...
define('OAUTH_CLIENT_ID', 'your-client-id');
define('OAUTH_CLIENT_SECRET', 'your-client-secret');
define('OAUTH_AUTHORIZE_ENDPOINT', 'https://id.example.com/session/authorize');
define('OAUTH_TOKEN_ENDPOINT', 'https://id.example.com/api/v4/session/oauth/token');
define('OAUTH_USERINFO_ENDPOINT', 'https://id.example.com/api/v4/session/oauth/userinfo');
define('OAUTH_SCOPES', 'openid email profile');
```

首次启动后，使用已授权的 OAuth 账号访问 `https://s.example.com/` 登录，该账号会被绑定为管理员；之后只有该账号可以进入后台。

管理员可在「系统设置」中调整：

- 随机生成字符长度（默认 4 位）
- 自定义字符最短长度（默认 1 位）

修改仅对之后新建或修改的短链生效。

### nginx 参考配置

```nginx
server {
    listen 80;
    listen 443 ssl http2;
    server_name s.example.com;
    root /var/www/shorturl;
    index index.php;

    # 静态资源直出
    location ^~ /assets/ {
        try_files $uri =404;
        expires 7d;
        add_header Cache-Control "public";
    }

    # 内部目录禁止访问
    location ^~ /inc/     { deny all; }
    location ^~ /storage/ { deny all; }
    location = /index.php { deny all; }

    # 二维码短链路由必须交给 PHP（默认静态图片正则可能拦截 .png）
    location ^~ /qr/ {
        try_files $uri /index.php?$query_string;
    }

    location / {
        try_files $uri /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        fastcgi_pass unix:/run/php/php-fpm.sock;
        fastcgi_index index.php;
        include fastcgi.conf;
        fastcgi_keep_conn on;
    }
}
```

注意：

- `location ^~ /qr/` 不能少，否则 `/qr/{code}.png` 可能被静态图片规则拦截返回 nginx 404。
- 不要在站点配置里用 `error_page 404 /404.html` 覆盖 PHP 的 404/410 响应；错误页由 PHP 输出。
- 建议开启 PHP OPcache；并发较高时安装 `php-apcu`，并在 nginx 中对 `/assets/` 设置长期缓存。

## 目录结构

```text
index.php                 前端控制器（路由 /api、/qr、/{code}、/docs、后台）
assets/
  admin.css / admin.js    后台样式与交互
  favicon.svg
inc/
  bootstrap.php           常量与配置加载、数据库、短链业务、APCu 缓存、点击缓冲
  redirect.php            跳转专用路径（只加载必要代码）
  api.php                 REST API v1
  admin.php               后台控制器
  oauth.php               OAuth 2.0 授权码登录
  qr.php                  二维码 PNG / SVG 输出
  qrlib/phpqrcode.php     PHP QR Code 编码库（LGPL-3.0）
  config.example.php      配置示例
  views/                  后台与文档视图
docs/screenshots/         README 界面预览图
storage/                  运行时生成：SQLite 数据库、WAL、标记文件（不提交）
```

## 接口速览

完整文档请访问部署后的 `/docs`（公开访问）。基础路径：`https://s.example.com/api/v1`

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| GET | `/health` | 健康检查（免鉴权） |
| GET | `/me` | 当前令牌信息与限流状态 |
| GET | `/links` | 分页查询短链，支持 `q` / `sort` / `order` / `page` / `per_page` |
| POST | `/links` | 创建短链（`url` 必填，`code`、`expires_at`、`note` 可选） |
| GET | `/links/{code}` | 查询单条短链 |
| PATCH/PUT | `/links/{code}` | 修改短链 |
| DELETE | `/links/{code}` | 删除短链 |
| GET | `/links/{code}/stats` | 点击统计 |
| GET | `/links/{code}/qr` | 生成二维码（`format=png\|svg`、`size`、`margin`、`download=1`） |

鉴权：`Authorization: Bearer su_xxx` 或 `X-API-Key: su_xxx`。令牌在后台「API 令牌」页面创建，可随时查看、复制、吊销或删除。

## 实现要点

- **跳转性能**：`/{code}` 只加载 `bootstrap.php` + `redirect.php`；短链读取走 APCu 热点缓存（创建/修改/删除即时失效，含负缓存）；点击在共享内存原子累加，约每秒由单个 worker 用 CAS 批量写入 SQLite；302 先通过 `fastcgi_finish_request()` 发给客户端再记账。
- **数据一致性**：后台与 API 查询统计前会强制刷新点击缓冲；APCu 不可用时自动回退同步写库。重启 PHP-FPM 会丢失最后 ≤1 秒尚未落库的点击。
- **二维码**：纯 PHP 生成 PNG（GD）/ SVG，无外部服务依赖；固定参数时 ETag 稳定，可返回 304。
- **安全**：`inc/` 与 `storage/` 需由 Web 服务器拒绝直连；OAuth 密钥保存在未提交的 `config.local.php`。

## 第三方组件

- [PHP QR Code](https://github.com/t0k4rt/phpqrcode)（LGPL-3.0，已内嵌并适配 PHP 8.4，版权归原作者所有）
