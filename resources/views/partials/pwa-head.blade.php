{{-- PWA: install as app, offline support. Included in <head> of every public layout. --}}
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="जिनधर्म">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<style>
  .jd-install{position:fixed;left:12px;right:12px;bottom:12px;z-index:1080;display:none;align-items:center;gap:12px;max-width:520px;margin:0 auto;padding:12px 14px;background:#fff;border:1px solid #F3D9C4;border-radius:16px;box-shadow:0 10px 30px rgba(60,30,10,.18);font-family:inherit}
  .jd-install.show{display:flex}
  .jd-install img{width:44px;height:44px;border-radius:10px;flex:none;background:#FFF7ED}
  .jd-install .t{flex:1;line-height:1.35;font-size:.95rem;color:#3b2414}
  .jd-install .t small{display:block;color:#7c6655;font-size:.8rem}
  .jd-install .go{background:#C2410C;color:#fff;border:0;border-radius:999px;padding:8px 16px;font-weight:600;font-family:inherit;cursor:pointer}
  .jd-install .x{background:none;border:0;font-size:1.3rem;line-height:1;color:#8a7360;cursor:pointer;padding:4px}
  @media (display-mode: standalone){.jd-install{display:none!important}}
</style>
<script>
  (function () {
    if (!('serviceWorker' in navigator)) return;
    // Only at the site root (not under a sub-folder like localhost/jindharm/public): the worker's scope must be "/".
    if ({{ json_encode(rtrim(parse_url(url('/'), PHP_URL_PATH) ?? '', '/') === '') }}) {
      window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
    }
    var deferred = null, KEY = 'jd-install-dismissed';
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault(); deferred = e;
      try { if (localStorage.getItem(KEY) && Date.now() - +localStorage.getItem(KEY) < 7 * 864e5) return; } catch (_) {}
      var bar = document.getElementById('jd-install'); if (bar) bar.classList.add('show');
    });
    document.addEventListener('click', function (e) {
      var bar = document.getElementById('jd-install'); if (!bar) return;
      if (e.target.closest('#jd-install .go') && deferred) {
        deferred.prompt(); deferred.userChoice.finally(function () { deferred = null; bar.classList.remove('show'); });
      } else if (e.target.closest('#jd-install .x')) {
        bar.classList.remove('show'); try { localStorage.setItem(KEY, String(Date.now())); } catch (_) {}
      }
    });
    window.addEventListener('appinstalled', function () { var bar = document.getElementById('jd-install'); if (bar) bar.classList.remove('show'); });
  })();
</script>
