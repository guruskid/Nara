{{-- Branded loading screen. Inline so it paints before the bundled stylesheet arrives. --}}
<style>
    #nara-preloader{position:fixed;inset:0;z-index:9999;display:flex;flex-direction:column;align-items:center;justify-content:center;overflow:hidden;background:#0a211c;color:#fff;transition:opacity .45s cubic-bezier(.4,0,.2,1),visibility .45s}
    #nara-preloader.is-hidden{opacity:0;visibility:hidden;pointer-events:none}
    #nara-preloader::before{content:"";position:absolute;width:34rem;height:34rem;border-radius:50%;background:radial-gradient(circle,rgba(184,230,107,.2),rgba(184,230,107,0) 62%);animation:naraPreloaderGlow 3.2s ease-in-out infinite}
    #nara-preloader::after{content:"";position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,.035) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.035) 1px,transparent 1px);background-size:44px 44px;mask-image:radial-gradient(circle at center,#000 0%,transparent 72%);-webkit-mask-image:radial-gradient(circle at center,#000 0%,transparent 72%)}
    .nara-preloader-mark{position:relative;display:flex;align-items:center;justify-content:center;width:4.25rem;height:4.25rem;border-radius:1.35rem;background:#b8e66b;color:#0a211c;font-size:2.15rem;font-weight:800;line-height:1;letter-spacing:-.04em;box-shadow:0 0 0 1px rgba(184,230,107,.5),0 0 0 14px rgba(184,230,107,.08),0 22px 50px rgba(0,0,0,.35);animation:naraPreloaderMark 1.8s ease-in-out infinite}
    .nara-preloader-word{position:relative;margin-top:1.15rem;font-size:.78rem;font-weight:800;letter-spacing:.42em;text-indent:.42em;color:#fff;text-transform:uppercase}
    .nara-preloader-track{position:relative;width:8.5rem;height:3px;margin-top:1.4rem;border-radius:999px;background:rgba(255,255,255,.12);overflow:hidden}
    .nara-preloader-track span{position:absolute;top:0;bottom:0;left:0;width:45%;border-radius:inherit;background:linear-gradient(90deg,rgba(184,230,107,0),#b8e66b);animation:naraPreloaderBar 1.5s cubic-bezier(.65,0,.35,1) infinite}
    .nara-preloader-tagline{position:relative;margin-top:1rem;font-size:.7rem;letter-spacing:.16em;color:rgba(255,255,255,.42)}
    @keyframes naraPreloaderMark{0%,100%{transform:translateY(0) scale(1);box-shadow:0 0 0 1px rgba(184,230,107,.5),0 0 0 14px rgba(184,230,107,.08),0 22px 50px rgba(0,0,0,.35)}50%{transform:translateY(-4px) scale(1.02);box-shadow:0 0 0 1px rgba(184,230,107,.7),0 0 0 20px rgba(184,230,107,.05),0 26px 60px rgba(0,0,0,.4)}}
    @keyframes naraPreloaderBar{0%{transform:translateX(-120%)}100%{transform:translateX(270%)}}
    @keyframes naraPreloaderGlow{0%,100%{opacity:.65;transform:scale(.94)}50%{opacity:1;transform:scale(1.04)}}
    @media (prefers-reduced-motion: reduce){#nara-preloader::before,.nara-preloader-mark,.nara-preloader-track span{animation:none}}
</style>

<div id="nara-preloader" role="status" aria-live="polite" aria-label="Loading NARA">
    <div class="nara-preloader-mark" aria-hidden="true">N</div>
    <p class="nara-preloader-word">NARA</p>
    <div class="nara-preloader-track" aria-hidden="true"><span></span></div>
    <p class="nara-preloader-tagline">Request. Receive. Done.</p>
</div>
<script>
    (function () {
        var preloader = document.getElementById('nara-preloader');
        if (!preloader) { return; }
        var shownAt = Date.now();
        var minimum = 900;
        try {
            if (window.sessionStorage.getItem('nara_preloader_seen') === '1') { minimum = 350; }
            window.sessionStorage.setItem('nara_preloader_seen', '1');
        } catch (error) {}
        var finished = false;
        function hide() {
            if (finished) { return; }
            finished = true;
            var remaining = Math.max(0, minimum - (Date.now() - shownAt));
            window.setTimeout(function () {
                preloader.classList.add('is-hidden');
                window.setTimeout(function () { preloader.remove(); }, 500);
            }, remaining);
        }
        if (document.readyState === 'complete') { hide(); }
        else { window.addEventListener('load', hide, { once: true }); }
        window.setTimeout(hide, 3000);
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) { preloader.remove(); }
        });
    })();
</script>
