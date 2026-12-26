<?php
if (!defined('APP')) { http_response_code(403); exit; }
$base = base_url();
$host = preg_replace('/:\d+$/', '', request_host());
?>
<section class="docs-hero">
  <div>
    <h2>REST API v1</h2>
    <p>通过简单的 HTTP 接口，在脚本、应用或自动化流程中创建、查询、修改和删除短链，并生成二维码图片。除二维码接口直接返回图片外，其余接口均返回 JSON。</p>
  </div>
  <div class="docs-hero-tags">
    <span class="chip"><?= svg_icon('link', 14) ?><?= e($base) ?>/api/v1</span>
    <span class="chip">Bearer Token</span>
    <span class="chip"><?= (int)API_RATE_LIMIT ?> 次 / 分钟</span>
    <span class="chip"><?= svg_icon('qrcode', 14) ?>二维码 PNG / SVG</span>
  </div>
</section>

<section class="card docs-card">
  <h3>快速开始</h3>
  <ol class="steps">
    <li><?php if (!empty($isPublic)): ?>登录后台后前往「API 令牌」页面创建一个令牌<?php else: ?>前往 <a href="./?tab=tokens">API 令牌</a> 页面创建一个令牌<?php endif; ?>（形如 <code>su_xxxxxxxx…</code>，创建后可在后台「API 令牌」页面随时查看与复制）。</li>
    <li>在请求头中携带令牌调用任意接口，例如创建一条短链：</li>
  </ol>

  <div class="code-block">
    <div class="code-head"><span>curl</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>curl -X POST '<?= e($base) ?>/api/v1/links' \
  -H 'Authorization: Bearer su_xxxxxxxxxxxxxxxxxxxxxxxx' \
  -H 'Content-Type: application/json' \
  -d '{"url":"https://example.com/hello","code":"hello","note":"示例短链"}'</code></pre>
  </div>

  <p class="docs-p">返回 <code>201 Created</code>：</p>

  <div class="code-block">
    <div class="code-head"><span>json</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>{
  "code": "hello",
  "short_url": "<?= e($base) ?>/hello",
  "qr_png": "<?= e($base) ?>/qr/hello.png",
  "qr_svg": "<?= e($base) ?>/qr/hello.svg",
  "url": "https://example.com/hello",
  "note": "示例短链",
  "clicks": 0,
  "created_at": "2026-12-19T20:45:00+08:00",
  "updated_at": "2026-12-19T20:45:00+08:00",
  "last_clicked_at": null,
  "expires_at": null,
  "expired": false
}</code></pre>
  </div>

  <div class="callout">
    <?= svg_icon('alert', 16) ?>
    <div>短链生成后，访问 <code><?= e($base) ?>/hello</code> 会以 <strong>302</strong> 跳转到目标网址，并自动累计访问次数。</div>
  </div>
</section>

<section class="card docs-card">
  <h3>鉴权与通用约定</h3>
  <ul class="docs-list">
    <li><strong>请求地址：</strong><code><?= e($base) ?>/api/v1</code>（使用当前访问域名；如部署了多个域名，可任选其一）。</li>
    <li><strong>鉴权方式：</strong>推荐 <code>Authorization: Bearer &lt;token&gt;</code>，也支持 <code>X-API-Key: &lt;token&gt;</code>。缺失或无效返回 <code>401</code>。</li>
    <li><strong>请求格式：</strong>请求体使用 <code>application/json</code>（<code>POST</code> 也兼容表单）；响应统一为 <code>application/json; charset=utf-8</code>。</li>
    <li><strong>时间格式：</strong>所有时间均为 ISO 8601（东八区），例如 <code>2026-12-31T23:59:00+08:00</code>；传入 <code>expires_at</code> 时也支持 Unix 时间戳。</li>
    <li><strong>限流：</strong>每个令牌每分钟最多 <strong><?= (int)API_RATE_LIMIT ?> 次</strong>请求，响应头包含 <code>X-RateLimit-Limit</code> 与 <code>X-RateLimit-Remaining</code>；超限返回 <code>429</code> 与 <code>Retry-After</code>。</li>
    <li><strong>跨域：</strong>API 已开启 CORS（<code>Access-Control-Allow-Origin: *</code>），支持浏览器端直接调用，已处理 <code>OPTIONS</code> 预检。请勿在前端代码中暴露令牌。</li>
  </ul>
</section>

<section class="card docs-card">
  <h3>接口一览</h3>
  <div class="table-wrap">
    <table class="data-table docs-table">
      <thead><tr><th>方法</th><th>路径</th><th>说明</th></tr></thead>
      <tbody>
        <tr><td><span class="method get">GET</span></td><td><code>/api/v1/health</code></td><td>健康检查（无需鉴权）</td></tr>
        <tr><td><span class="method get">GET</span></td><td><code>/api/v1/me</code></td><td>获取当前令牌信息与限流余量</td></tr>
        <tr><td><span class="method get">GET</span></td><td><code>/api/v1/links</code></td><td>分页查询短链列表，支持搜索与排序</td></tr>
        <tr><td><span class="method post">POST</span></td><td><code>/api/v1/links</code></td><td>创建短链（别名：<code>POST /api/v1/shorten</code>）</td></tr>
        <tr><td><span class="method get">GET</span></td><td><code>/api/v1/links/{code}</code></td><td>获取单条短链详情</td></tr>
        <tr><td><span class="method patch">PATCH</span></td><td><code>/api/v1/links/{code}</code></td><td>修改目标网址、短链字符、过期时间或备注（<code>PUT</code> 同效）</td></tr>
        <tr><td><span class="method delete">DELETE</span></td><td><code>/api/v1/links/{code}</code></td><td>删除短链及其统计数据</td></tr>
        <tr><td><span class="method get">GET</span></td><td><code>/api/v1/links/{code}/stats</code></td><td>获取短链访问统计（含按天明细）</td></tr>
        <tr><td><span class="method get">GET</span></td><td><code>/api/v1/links/{code}/qr</code></td><td>生成短链二维码（PNG / SVG）</td></tr>
      </tbody>
    </table>
  </div>
</section>

<section class="card docs-card">
  <h3>创建短链 <span class="endpoint"><span class="method post">POST</span><code>/api/v1/links</code></span></h3>
  <table class="param-table">
    <thead><tr><th>字段</th><th>类型</th><th>必填</th><th>说明</th></tr></thead>
    <tbody>
      <tr><td><code>url</code></td><td>string</td><td>是</td><td>目标网址，仅支持 http/https，最长 2048 字符，不能指向短网址自身</td></tr>
      <tr><td><code>code</code></td><td>string</td><td>否</td><td>自定义短链字符，<?= code_min_length() ?>–<?= CODE_MAX_LENGTH ?> 位字母、数字、<code>_</code>、<code>-</code>（最短长度与随机长度由管理员在后台配置）；留空自动生成 <?= code_gen_length() ?> 位随机字符</td></tr>
      <tr><td><code>expires_at</code></td><td>string / int</td><td>否</td><td>过期时间（ISO 8601 或 Unix 时间戳），过期后访问返回 410；不传或 <code>null</code> 表示永久有效</td></tr>
      <tr><td><code>note</code></td><td>string</td><td>否</td><td>备注，最长 200 字符，仅后台与 API 可见</td></tr>
    </tbody>
  </table>
  <div class="code-block">
    <div class="code-head"><span>创建 · 自动生成字符</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>curl -X POST '<?= e($base) ?>/api/v1/links' \
  -H 'Authorization: Bearer su_xxxxxxxxxxxxxxxxxxxxxxxx' \
  -H 'Content-Type: application/json' \
  -d '{"url":"https://example.com/a/very/long/path?with=query"}'</code></pre>
  </div>
  <div class="code-block">
    <div class="code-head"><span>创建 · 自定义字符与有效期</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>curl -X POST '<?= e($base) ?>/api/v1/links' \
  -H 'X-API-Key: su_xxxxxxxxxxxxxxxxxxxxxxxx' \
  -H 'Content-Type: application/json' \
  -d '{"url":"https://example.com/promo","code":"promo2026","expires_at":"2027-01-01T00:00:00+08:00","note":"元旦活动"}'</code></pre>
  </div>
  <p class="docs-p">状态码：<code>201</code> 创建成功；<code>409 code_exists</code> 自定义字符已被占用；<code>422</code> 参数校验失败。</p>
</section>

<section class="card docs-card">
  <h3>查询短链列表 <span class="endpoint"><span class="method get">GET</span><code>/api/v1/links</code></span></h3>
  <table class="param-table">
    <thead><tr><th>参数</th><th>类型</th><th>默认值</th><th>说明</th></tr></thead>
    <tbody>
      <tr><td><code>page</code></td><td>int</td><td>1</td><td>页码</td></tr>
      <tr><td><code>per_page</code></td><td>int</td><td>20</td><td>每页条数，1–100</td></tr>
      <tr><td><code>q</code></td><td>string</td><td>—</td><td>按短链字符、目标网址或备注模糊搜索</td></tr>
      <tr><td><code>sort</code></td><td>string</td><td>created_at</td><td>排序字段：<code>created_at</code>、<code>updated_at</code>、<code>clicks</code>、<code>code</code></td></tr>
      <tr><td><code>order</code></td><td>string</td><td>desc</td><td><code>desc</code> 或 <code>asc</code></td></tr>
    </tbody>
  </table>
  <div class="code-block">
    <div class="code-head"><span>bash</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>curl '<?= e($base) ?>/api/v1/links?page=1&per_page=20&sort=clicks&order=desc&q=example' \
  -H 'Authorization: Bearer su_xxxxxxxxxxxxxxxxxxxxxxxx'</code></pre>
  </div>
  <div class="code-block">
    <div class="code-head"><span>响应</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>{
  "data": [
    { "code": "hello", "short_url": "<?= e($base) ?>/hello", "clicks": 12, "...": "..." }
  ],
  "pagination": { "page": 1, "per_page": 20, "total": 1, "total_pages": 1 }
}</code></pre>
  </div>
</section>

<section class="card docs-card">
  <h3>查询 / 修改 / 删除单条短链</h3>
  <div class="endpoint-line"><span class="method get">GET</span><code>/api/v1/links/{code}</code><span class="endpoint-desc">获取详情，返回完整短链对象</span></div>
  <div class="endpoint-line"><span class="method patch">PATCH</span><code>/api/v1/links/{code}</code><span class="endpoint-desc">局部更新，仅传需要修改的字段</span></div>
  <div class="endpoint-line"><span class="method delete">DELETE</span><code>/api/v1/links/{code}</code><span class="endpoint-desc">删除短链，返回 <code>{"deleted": true, "code": "..."}</code></span></div>

  <p class="docs-p"><code>PATCH</code> 可修改字段：<code>url</code>（目标网址）、<code>code</code>（新的短链字符，原字符立即失效）、<code>expires_at</code>（传 <code>null</code> 或空字符串清除过期时间）、<code>note</code>（备注）。</p>

  <div class="code-block">
    <div class="code-head"><span>修改短链</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>curl -X PATCH '<?= e($base) ?>/api/v1/links/hello' \
  -H 'Authorization: Bearer su_xxxxxxxxxxxxxxxxxxxxxxxx' \
  -H 'Content-Type: application/json' \
  -d '{"url":"https://example.com/updated","code":"hello2","note":"已更新"}'

# 取消过期时间
curl -X PATCH '<?= e($base) ?>/api/v1/links/hello2' \
  -H 'Authorization: Bearer su_xxxxxxxxxxxxxxxxxxxxxxxx' \
  -H 'Content-Type: application/json' \
  -d '{"expires_at":null}'</code></pre>
  </div>
  <div class="code-block">
    <div class="code-head"><span>删除短链</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>curl -X DELETE '<?= e($base) ?>/api/v1/links/hello2' \
  -H 'Authorization: Bearer su_xxxxxxxxxxxxxxxxxxxxxxxx'</code></pre>
  </div>
</section>

<section class="card docs-card">
  <h3>访问统计 <span class="endpoint"><span class="method get">GET</span><code>/api/v1/links/{code}/stats</code></span></h3>
  <p class="docs-p">查询参数 <code>days</code> 可选 1–90，默认 14，返回最近 N 天的每日访问量（无访问的日期补 0）。</p>
  <div class="code-block">
    <div class="code-head"><span>bash</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>curl '<?= e($base) ?>/api/v1/links/hello/stats?days=7' \
  -H 'Authorization: Bearer su_xxxxxxxxxxxxxxxxxxxxxxxx'</code></pre>
  </div>
  <div class="code-block">
    <div class="code-head"><span>响应</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>{
  "code": "hello",
  "short_url": "<?= e($base) ?>/hello",
  "url": "https://example.com/hello",
  "clicks": 12,
  "today_clicks": 3,
  "last_clicked_at": "2026-12-19T20:50:12+08:00",
  "created_at": "2026-12-19T20:45:00+08:00",
  "expires_at": null,
  "expired": false,
  "daily": [
    { "date": "2026-12-13", "clicks": 0 },
    { "date": "2026-12-14", "clicks": 0 },
    { "date": "2026-12-19", "clicks": 3 }
  ]
}</code></pre>
  </div>
</section>

<section class="card docs-card" id="qr">
  <h3>短链二维码 <span class="endpoint"><span class="method get">GET</span><code>/api/v1/links/{code}/qr</code></span></h3>
  <p class="docs-p">为任意短链生成二维码。默认返回 PNG 图片二进制（<code>Content-Type: image/png</code>），传 <code>format=svg</code> 返回矢量 SVG；二维码内容即该短链的完整短网址。每个短链对象的 <code>qr_png</code>、<code>qr_svg</code> 字段也直接给出对应的公开地址。</p>
  <table class="param-table">
    <thead><tr><th>参数</th><th>类型</th><th>默认值</th><th>说明</th></tr></thead>
    <tbody>
      <tr><td><code>format</code></td><td>string</td><td>png</td><td>图片格式：<code>png</code> 或 <code>svg</code></td></tr>
      <tr><td><code>size</code></td><td>int</td><td>512</td><td>边长（像素），64–2048；SVG 为该尺寸的显示宽高，可无损缩放</td></tr>
      <tr><td><code>margin</code></td><td>int</td><td>4</td><td>四周静区宽度（模块数），0–10；建议保持默认 4 以保证识别率</td></tr>
      <tr><td><code>download</code></td><td>string</td><td>—</td><td>传 <code>1</code> 时以附件形式下载（<code>Content-Disposition: attachment</code>）</td></tr>
    </tbody>
  </table>
  <div class="code-block">
    <div class="code-head"><span>bash</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code># 下载 PNG（1024px）
curl '<?= e($base) ?>/api/v1/links/hello/qr?size=1024' \
  -H 'Authorization: Bearer su_xxxxxxxxxxxxxxxxxxxxxxxx' -o hello-qr.png

# 下载 SVG 矢量图
curl '<?= e($base) ?>/api/v1/links/hello/qr?format=svg&size=1024' \
  -H 'Authorization: Bearer su_xxxxxxxxxxxxxxxxxxxxxxxx' -o hello-qr.svg</code></pre>
  </div>
  <p class="docs-p">公开地址（无需令牌，适合直接嵌入网页、海报或文档）：</p>
  <div class="code-block">
    <div class="code-head"><span>html</span><button type="button" class="copy-code-btn">复制</button></div>
<pre><code>&lt;img src="<?= e($base) ?>/qr/hello.png?size=512" alt="二维码"&gt;
&lt;img src="<?= e($base) ?>/qr/hello.svg?size=320" alt="二维码"&gt;</code></pre>
  </div>
  <div class="callout">
    <?= svg_icon('alert', 16) ?>
    <div>公开二维码地址 <code>/qr/{code}.png</code>、<code>/qr/{code}.svg</code> 仅对已存在的短链有效，短链被删除后返回 <code>404</code>；修改短链字符后旧二维码随之失效。图片为黑白高对比度硬边缘输出，可直接印刷。</div>
  </div>
</section>

<section class="card docs-card">
  <h3>短链对象字段</h3>
  <table class="param-table">
    <thead><tr><th>字段</th><th>类型</th><th>说明</th></tr></thead>
    <tbody>
      <tr><td><code>code</code></td><td>string</td><td>短链字符</td></tr>
      <tr><td><code>short_url</code></td><td>string</td><td>完整短网址</td></tr>
      <tr><td><code>qr_png</code> / <code>qr_svg</code></td><td>string</td><td>公开的二维码图片地址（PNG / SVG）</td></tr>
      <tr><td><code>url</code></td><td>string</td><td>目标网址</td></tr>
      <tr><td><code>note</code></td><td>string</td><td>备注</td></tr>
      <tr><td><code>clicks</code></td><td>int</td><td>累计访问次数</td></tr>
      <tr><td><code>created_at</code> / <code>updated_at</code></td><td>string</td><td>创建 / 更新时间（ISO 8601）</td></tr>
      <tr><td><code>last_clicked_at</code></td><td>string | null</td><td>最近一次访问时间</td></tr>
      <tr><td><code>expires_at</code></td><td>string | null</td><td>过期时间，<code>null</code> 表示永久有效</td></tr>
      <tr><td><code>expired</code></td><td>bool</td><td>是否已过期</td></tr>
    </tbody>
  </table>
</section>

<section class="card docs-card">
  <h3>错误响应</h3>
  <p class="docs-p">所有错误遵循统一格式：<code>{"error": {"code": "错误标识", "message": "错误说明"}}</code>。</p>
  <div class="table-wrap">
    <table class="data-table docs-table">
      <thead><tr><th>HTTP 状态码</th><th>error.code</th><th>说明</th></tr></thead>
      <tbody>
        <tr><td>400</td><td><code>invalid_json</code></td><td>请求体不是有效的 JSON 对象</td></tr>
        <tr><td>400</td><td><code>empty_body</code></td><td>PATCH 请求未包含任何可更新字段</td></tr>
        <tr><td>401</td><td><code>missing_token</code></td><td>未提供 API 令牌</td></tr>
        <tr><td>401</td><td><code>invalid_token</code></td><td>令牌无效或已被吊销</td></tr>
        <tr><td>404</td><td><code>not_found</code></td><td>短链或接口不存在</td></tr>
        <tr><td>405</td><td><code>method_not_allowed</code></td><td>请求方法不被该接口支持</td></tr>
        <tr><td>409</td><td><code>code_exists</code></td><td>自定义短链字符已被占用</td></tr>
        <tr><td>422</td><td><code>invalid_url</code> / <code>invalid_code</code> / <code>invalid_expires_at</code> / <code>invalid_note</code> / <code>invalid_format</code> / <code>invalid_size</code> / <code>invalid_margin</code></td><td>参数校验失败</td></tr>
        <tr><td>429</td><td><code>rate_limited</code></td><td>超过每分钟请求上限，请参考 <code>Retry-After</code> 响应头</td></tr>
        <tr><td>500</td><td><code>internal_error</code></td><td>服务器内部错误</td></tr>
      </tbody>
    </table>
  </div>
</section>
