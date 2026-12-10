/**
 * blog-counter / widget.js
 * ------------------------------------------------------------------
 * ابزارک کنتور وبلاگ — یک مربع کوچک که در گوشه صفحه نمایش داده می‌شود
 * و ۴ آمار را نشان می‌دهد:
 *   ۱) تعداد نمایش صفحه (کل)
 *   ۲) بازدیدکننده امروز
 *   ۳) بازدیدکننده دیروز
 *   ۴) بازدیدکننده هفته جاری
 *
 * یک لینک «آمار کامل» نیز به داشبورد مدیریت می‌رود.
 *
 * نحوه استفاده در وبلاگ (یک خط):
 *   <script src="https://YOUR-HOST/blog-counter/widget.js"
 *           data-api="https://YOUR-HOST/blog-counter/api.php"
 *           data-admin="https://YOUR-HOST/blog-counter/admin.html"
 *           defer></script>
 *
 * اگر data-api تنظیم نشود، از همان دامنه‌ای که فایل بارگذاری شده استفاده می‌کند.
 * ------------------------------------------------------------------
 */
(function () {
  'use strict';

  // --- خواندن تنظیمات از data-attribute ---
  var currentScript = document.currentScript || (function () {
    var s = document.getElementsByTagName('script');
    return s[s.length - 1];
  })();
  var apiBase   = currentScript.getAttribute('data-api')   || guessApiBase();
  var adminUrl  = currentScript.getAttribute('data-admin') || guessAdminUrl();
  var position  = currentScript.getAttribute('data-position') || 'bottom-left';
  var theme     = currentScript.getAttribute('data-theme')    || 'dark';

  // --- ساخت ظاهر ابزارک ---
  var widget = document.createElement('div');
  widget.id = 'blog-counter-widget';
  widget.setAttribute('dir', 'rtl');
  widget.className = 'bc-theme-' + theme + ' bc-pos-' + position;

  widget.innerHTML =
    '<div class="bc-head">آمار وبلاگ</div>' +
    '<div class="bc-grid">' +
      '<div class="bc-cell"><div class="bc-num" id="bc-pv">—</div><div class="bc-lbl">نمایش صفحه</div></div>' +
      '<div class="bc-cell"><div class="bc-num" id="bc-today">—</div><div class="bc-lbl">بازدید امروز</div></div>' +
      '<div class="bc-cell"><div class="bc-num" id="bc-yesterday">—</div><div class="bc-lbl">بازدید دیروز</div></div>' +
      '<div class="bc-cell"><div class="bc-num" id="bc-week">—</div><div class="bc-lbl">هفته جاری</div></div>' +
    '</div>' +
    '<a class="bc-link" href="' + adminUrl + '" target="_blank" rel="noopener">آمار کامل ←</a>';

  // استایل‌های درون‌خطی (بدون وابستگی به فایل خارجی)
  var style = document.createElement('style');
  style.textContent = [
    '#blog-counter-widget{',
      'position:fixed;z-index:99998;',
      'font-family:"Vazirmatn","Tahoma","Segoe UI",sans-serif;',
      'width:200px;border-radius:12px;padding:10px;',
      'box-shadow:0 4px 18px rgba(0,0,0,.22);',
      'transition:opacity .3s;',
    '}',
    '#blog-counter-widget.bc-pos-bottom-left{bottom:14px;left:14px;}',
    '#blog-counter-widget.bc-pos-bottom-right{bottom:14px;right:14px;}',
    '#blog-counter-widget.bc-pos-top-left{top:14px;left:14px;}',
    '#blog-counter-widget.bc-pos-top-right{top:14px;right:14px;}',
    '#blog-counter-widget.bc-theme-dark{background:linear-gradient(135deg,#1f2937,#111827);color:#f9fafb;border:1px solid #374151;}',
    '#blog-counter-widget.bc-theme-light{background:linear-gradient(135deg,#ffffff,#f3f4f6);color:#111827;border:1px solid #e5e7eb;}',
    '#blog-counter-widget.bc-theme-glass{background:rgba(20,20,30,.55);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);color:#fff;border:1px solid rgba(255,255,255,.18);}',

    '#blog-counter-widget .bc-head{',
      'font-size:12px;font-weight:700;text-align:center;',
      'padding-bottom:8px;margin-bottom:8px;',
      'border-bottom:1px dashed rgba(128,128,128,.35);',
      'letter-spacing:.5px;',
    '}',
    '#blog-counter-widget .bc-grid{display:grid;grid-template-columns:1fr 1fr;gap:6px;}',
    '#blog-counter-widget .bc-cell{',
      'text-align:center;padding:6px 2px;border-radius:8px;',
      'background:rgba(255,255,255,.06);',
    '}',
    '#blog-counter-widget.bc-theme-light .bc-cell{background:rgba(0,0,0,.04);}',
    '#blog-counter-widget .bc-num{font-size:18px;font-weight:800;line-height:1.2;}',
    '#blog-counter-widget .bc-lbl{font-size:10px;opacity:.7;margin-top:2px;}',

    '#blog-counter-widget .bc-link{',
      'display:block;text-align:center;margin-top:8px;',
      'font-size:11px;text-decoration:none;opacity:.85;',
    '}',
    '#blog-counter-widget.bc-theme-dark .bc-link,',
    '#blog-counter-widget.bc-theme-glass .bc-link{color:#93c5fd;}',
    '#blog-counter-widget.bc-theme-light .bc-link{color:#2563eb;}',
    '#blog-counter-widget .bc-link:hover{opacity:1;}',

    // واکنش‌گرا: روی صفحه‌های کوچک کمی کوچک‌تر
    '@media (max-width:480px){',
      '#blog-counter-widget{width:170px;padding:8px;}',
      '#blog-counter-widget .bc-num{font-size:15px;}',
    '}',
    '@media (max-width:360px){',
      '#blog-counter-widget{width:150px;}',
    '}'
  ].join('');

  // اضافه کردن به صفحه
  function inject() {
    document.head.appendChild(style);
    document.body.appendChild(widget);
  }
  if (document.body) inject();
  else document.addEventListener('DOMContentLoaded', inject);

  // --- تبدیل ارقام به فارسی ---
  function faDigits(n) {
    var en = ['0','1','2','3','4','5','6','7','8','9'];
    var fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    var s = String(n);
    for (var i = 0; i < 10; i++) s = s.split(en[i]).join(fa[i]);
    return s;
  }

  // --- پینگ به بک‌اند و گرفتن آمار ---
  function sendPing() {
    var url = apiBase + '?action=ping&url=' + encodeURIComponent(location.href.split('#')[0]);
    // استفاده از fetch با fallback به XHR
    var ok = function (json) {
      if (json && json.stats) {
        var s = json.stats;
        setText('bc-pv',         faDigits(s.page_views));
        setText('bc-today',      faDigits(s.today_visitors));
        setText('bc-yesterday',  faDigits(s.yesterday_visitors));
        setText('bc-week',       faDigits(s.week_visitors));
      }
    };
    var fail = function () {
      setText('bc-pv', '✕'); setText('bc-today', '✕');
      setText('bc-yesterday', '✕'); setText('bc-week', '✕');
    };
    try {
      if (window.fetch) {
        fetch(url, {method:'GET', mode:'cors', credentials:'omit'})
          .then(function(r){ return r.json(); })
          .then(ok).catch(fail);
      } else {
        var x = new XMLHttpRequest();
        x.open('GET', url, true);
        x.onreadystatechange = function(){
          if (x.readyState === 4) {
            if (x.status === 200) { try { ok(JSON.parse(x.responseText)); } catch(e){ fail(); } }
            else fail();
          }
        };
        x.send();
      }
    } catch (e) { fail(); }
  }

  function setText(id, txt) {
    var el = document.getElementById(id);
    if (el) el.textContent = txt;
  }

  // --- حدس آدرس API بر اساس محل بارگذاری اسکریپت ---
  function guessApiBase() {
    var src = currentScript.getAttribute('src') || '';
    if (src) {
      // widget.js → api.php در همان پوشه
      return src.replace(/\/widget\.js(\?.*)?$/, '/api.php');
    }
    return 'api.php';
  }
  function guessAdminUrl() {
    var src = currentScript.getAttribute('src') || '';
    if (src) {
      return src.replace(/\/widget\.js(\?.*)?$/, '/admin.html');
    }
    return 'admin.html';
  }

  // ارسال پینگ بلافاصله پس از تزریق
  setTimeout(sendPing, 50);
})();
