(function () {
  'use strict';

  function showToast(msg, type) {
    var wrap = document.getElementById('toasts');
    if (!wrap) return;
    var t = document.createElement('div');
    t.className = 'toast' + (type === 'ok' ? ' ok' : '');
    t.textContent = msg;
    wrap.appendChild(t);
    requestAnimationFrame(function () { t.classList.add('show'); });
    setTimeout(function () {
      t.classList.remove('show');
      setTimeout(function () { t.remove(); }, 220);
    }, 2000);
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.top = '-9999px';
      document.body.appendChild(ta);
      ta.select();
      try {
        if (document.execCommand('copy')) { resolve(); } else { reject(new Error('copy failed')); }
      } catch (e) {
        reject(e);
      } finally {
        document.body.removeChild(ta);
      }
    });
  }

  document.addEventListener('click', function (ev) {
    var target = ev.target;
    if (!target || !target.closest) return;

    var btn = target.closest('[data-copy]');
    if (btn) {
      var text = btn.getAttribute('data-copy') || '';
      copyText(text).then(function () {
        showToast('已复制到剪贴板', 'ok');
        btn.classList.add('copied');
        setTimeout(function () { btn.classList.remove('copied'); }, 1400);
      }).catch(function () {
        showToast('复制失败，请手动复制');
      });
      return;
    }

    var tokenToggle = target.closest('.js-token-toggle');
    if (tokenToggle) {
      var cell = tokenToggle.closest('.token-cell');
      var codeEl = cell ? cell.querySelector('.token-value') : null;
      if (codeEl) {
        var revealed = codeEl.classList.toggle('is-revealed');
        codeEl.textContent = revealed ? (codeEl.getAttribute('data-token') || '') : (codeEl.getAttribute('data-mask') || '');
        tokenToggle.textContent = revealed ? '隐藏' : '查看';
      }
      return;
    }

    var codeBtn = target.closest('.copy-code-btn');
    if (codeBtn) {
      var block = codeBtn.closest('.code-block');
      var code = block ? block.querySelector('pre code') || block.querySelector('pre') : null;
      var text2 = code ? code.innerText : '';
      copyText(text2).then(function () {
        showToast('代码已复制', 'ok');
        var old = codeBtn.textContent;
        codeBtn.textContent = '已复制';
        codeBtn.classList.add('copied');
        setTimeout(function () {
          codeBtn.textContent = old;
          codeBtn.classList.remove('copied');
        }, 1400);
      }).catch(function () {
        showToast('复制失败，请手动选择代码');
      });
    }
  });

  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (form && form.matches && form.matches('form[data-confirm]')) {
      var msg = form.getAttribute('data-confirm') || '确定执行此操作吗？';
      if (!window.confirm(msg)) {
        ev.preventDefault();
      }
    }
  });

  var dialog = document.getElementById('editDialog');
  if (dialog) {
    document.addEventListener('click', function (ev) {
      var target = ev.target;
      if (!target || !target.closest) return;

      var editBtn = target.closest('.js-edit');
      if (editBtn) {
        dialog.querySelector('#edit-old-code').value = editBtn.getAttribute('data-code') || '';
        dialog.querySelector('#edit-code').value = editBtn.getAttribute('data-code') || '';
        dialog.querySelector('#edit-url').value = editBtn.getAttribute('data-url') || '';
        dialog.querySelector('#edit-expires').value = editBtn.getAttribute('data-expires') || '';
        dialog.querySelector('#edit-note').value = editBtn.getAttribute('data-note') || '';
        if (typeof dialog.showModal === 'function') {
          dialog.showModal();
        } else {
          dialog.setAttribute('open', '');
        }
        var urlInput = dialog.querySelector('#edit-url');
        if (urlInput) {
          setTimeout(function () { urlInput.focus(); }, 30);
        }
        return;
      }

      if (target.closest('.js-dialog-close')) {
        if (typeof dialog.close === 'function') { dialog.close(); } else { dialog.removeAttribute('open'); }
      }
    });

    dialog.addEventListener('click', function (ev) {
      if (ev.target !== dialog) return;
      var rect = dialog.getBoundingClientRect();
      var inside = ev.clientX >= rect.left && ev.clientX <= rect.right && ev.clientY >= rect.top && ev.clientY <= rect.bottom;
      if (!inside && typeof dialog.close === 'function') {
        dialog.close();
      }
    });
  }

  /* ---------- 短链二维码弹窗 ---------- */
  var qrDialog = document.getElementById('qrDialog');
  if (qrDialog) {
    var qrImage = qrDialog.querySelector('#qr-image');
    var qrShort = qrDialog.querySelector('#qr-short-url');
    var qrTarget = qrDialog.querySelector('#qr-target');
    var qrCopy = qrDialog.querySelector('.js-qr-copy');
    var qrPng = qrDialog.querySelector('#qr-download-png');
    var qrSvg = qrDialog.querySelector('#qr-download-svg');

    var openQr = function (code, shortUrl, target, note) {
      if (!code) return;
      var enc = encodeURIComponent(code);
      var link = shortUrl || ('/' + code);
      qrImage.src = '/qr/' + enc + '.svg?size=480';
      qrImage.alt = '短链 /' + code + ' 的二维码';
      qrShort.textContent = link;
      qrShort.href = link;
      qrCopy.setAttribute('data-copy', link);
      var desc = target ? '目标：' + target : '';
      if (note) { desc += (desc ? ' · ' : '') + '备注：' + note; }
      qrTarget.textContent = desc;
      qrTarget.style.display = desc ? '' : 'none';
      qrPng.href = '/qr/' + enc + '.png?size=1024&download=1';
      qrSvg.href = '/qr/' + enc + '.svg?size=1024&download=1';
      if (typeof qrDialog.showModal === 'function') {
        if (!qrDialog.open) qrDialog.showModal();
      } else {
        qrDialog.setAttribute('open', '');
      }
    };

    var stripQrParam = function () {
      if (!window.history || typeof history.replaceState !== 'function') return;
      try {
        var url = new URL(window.location.href);
        if (!url.searchParams.has('qr')) return;
        url.searchParams.delete('qr');
        history.replaceState(null, '', url.pathname + (url.search || '') + url.hash);
      } catch (e) { /* ignore */ }
    };

    var closeQr = function () {
      if (typeof qrDialog.close === 'function') { qrDialog.close(); } else { qrDialog.removeAttribute('open'); }
      stripQrParam();
    };

    document.addEventListener('click', function (ev) {
      var target = ev.target;
      if (!target || !target.closest) return;
      var btn = target.closest('.js-qr');
      if (btn) {
        openQr(
          btn.getAttribute('data-code') || '',
          btn.getAttribute('data-short-url') || '',
          btn.getAttribute('data-target') || '',
          btn.getAttribute('data-note') || ''
        );
        return;
      }
      if (target.closest('.js-qr-close')) closeQr();
    });

    qrDialog.addEventListener('click', function (ev) {
      if (ev.target === qrDialog) closeQr();
    });
    qrDialog.addEventListener('close', stripQrParam);

    /* 创建短链后带 ?qr=code 进入页面时，自动弹出二维码方便保存 */
    var autoCode = qrDialog.getAttribute('data-auto-code') || '';
    if (autoCode) {
      openQr(
        autoCode,
        qrDialog.getAttribute('data-auto-short-url') || '',
        qrDialog.getAttribute('data-auto-target') || '',
        qrDialog.getAttribute('data-auto-note') || ''
      );
    }
  }
})();
