// ==UserScript==
// @name         Studia Online Helper
// @namespace    http://tampermonkey.net/
// @version      5.0
// @description  Keeps lesson timer running + PDF downloads + auto-read simulation
// @match        https://studia-online.pl/*
// @match        https://www.studia-online.pl/*
// @match        https://studia-online.pl/kurs/*
// @match        https://www.studia-online.pl/kurs/*
// @include      https://studia-online.pl/*
// @include      https://www.studia-online.pl/*
// @include      https://studia-online.pl/kurs/*
// @include      https://www.studia-online.pl/kurs/*
// @grant        GM_xmlhttpRequest
// @grant        GM_download
// @connect      studia-online.pl
// @connect      www.studia-online.pl
// @run-at       document-idle
// ==/UserScript==

(function () {
    'use strict';

    // =============================================
    // PART 0: Immediate visual confirmation
    // =============================================
    var marker = document.createElement('div');
    marker.id = 'soh-marker';
    marker.innerHTML = '<b>StudiaHelper v4</b> - skrypt dziala!';
    marker.style.cssText = 'position:fixed;top:0;left:0;right:0;background:#e74c3c;color:#fff;padding:10px 20px;font-size:16px;z-index:2147483647;text-align:center;font-family:Arial,sans-serif;';
    document.body.appendChild(marker);
    setTimeout(function () { marker.style.background = '#27ae60'; marker.innerHTML = '<b>StudiaHelper v4</b> - aktywny'; }, 1000);
    setTimeout(function () { marker.remove(); }, 8000);

    // =============================================
    // PART 1: Anti-detection (injected into page context)
    // =============================================
    var s = document.createElement('script');
    s.textContent = '(' + function () {
        try { Object.defineProperty(document, 'hidden', { get: function () { return false; }, configurable: true }); } catch (e) { }
        try { Object.defineProperty(document, 'visibilityState', { get: function () { return 'visible'; }, configurable: true }); } catch (e) { }
        try { Document.prototype.hasFocus = function () { return true; }; } catch (e) { }
        var orig = EventTarget.prototype.addEventListener;
        EventTarget.prototype.addEventListener = function (t, l, o) {
            if ((t === 'visibilitychange' || t === 'blur') && (this === document || this === window)) return;
            return orig.call(this, t, l, o);
        };
        try { Object.defineProperty(document, 'onvisibilitychange', { get: function () { return null; }, set: function () { }, configurable: true }); } catch (e) { }
        try { Object.defineProperty(window, 'onblur', { get: function () { return null; }, set: function () { }, configurable: true }); } catch (e) { }
        setInterval(function () {
            try {
                document.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, clientX: Math.random() * 800, clientY: Math.random() * 600 }));
                document.dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, key: 'Shift', code: 'ShiftLeft', keyCode: 16 }));
                window.dispatchEvent(new Event('focus'));
            } catch (e) { }
        }, 25000);
    } + ')();';
    (document.head || document.documentElement).appendChild(s);
    s.remove();

    // =============================================
    // PART 2: PDF download
    // =============================================

    function sanitize(name) {
        return (name || '')
            .replace(/[/\\:*?"<>|]/g, '-')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function buildFilename(baseTitle, index, total) {
        var base = sanitize(baseTitle) || 'material';
        if (total && total > 1) return base + ' - ' + String(index) + '.pdf';
        return base + '.pdf';
    }

    function doDownload(url, filename, btn, origText, callback) {
        if (btn) { btn.textContent = '\u23F3 Pobieranie...'; btn.style.pointerEvents = 'none'; }

        if (typeof GM_download === 'function') {
            try {
                GM_download({
                    url: url,
                    name: filename,
                    headers: { 'Referer': location.href },
                    onload: function () {
                        if (btn) {
                            btn.textContent = '\u2705 Pobrano!';
                            setTimeout(function () { btn.textContent = origText; btn.style.pointerEvents = ''; }, 2500);
                        }
                        if (callback) callback(null);
                    },
                    onerror: function (e) {
                        if (btn) { btn.textContent = origText; btn.style.pointerEvents = ''; }
                        if (callback) callback(e || new Error('GM_download error'));
                    }
                });
                return;
            } catch (e) {
                // fallback below
            }
        }

        GM_xmlhttpRequest({
            method: 'GET',
            url: url,
            responseType: 'blob',
            headers: { 'Referer': location.href },
            onload: function (r) {
                if (r.status < 200 || r.status >= 400) {
                    if (btn) { btn.textContent = origText; btn.style.pointerEvents = ''; }
                    if (callback) callback(new Error('HTTP ' + r.status));
                    return;
                }
                var blob = new Blob([r.response], { type: 'application/pdf' });
                var a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1500);

                if (btn) {
                    btn.textContent = '\u2705 Pobrano!';
                    setTimeout(function () { btn.textContent = origText; btn.style.pointerEvents = ''; }, 2500);
                }
                if (callback) callback(null);
            },
            onerror: function () {
                if (btn) { btn.textContent = origText; btn.style.pointerEvents = ''; }
                if (callback) callback(new Error('Download error'));
            }
        });
    }

    function findPdfs() {
        var results = [], seen = {};
        var els = document.querySelectorAll('[data-url]');
        for (var i = 0; i < els.length; i++) {
            var u = els[i].getAttribute('data-url');
            if (u && u.indexOf('.pdf') !== -1 && !seen[u]) {
                seen[u] = true;
                results.push({ url: u, el: els[i] });
            }
        }
        return results;
    }

    function findTitle() {
        var t1 = document.querySelector('#anchor-point + div p b, #anchor-point ~ div p b');
        if (t1 && t1.textContent && t1.textContent.trim().length > 2) return t1.textContent.trim();

        var el = document.querySelector('a.course-lesson__link.active, a.course-lesson__link.is-active');
        if (el && el.textContent.trim()) return el.textContent.trim();

        var links = document.querySelectorAll('a.course-lesson__link');
        for (var i = 0; i < links.length; i++) {
            var href = links[i].getAttribute('href') || '';
            if (href.indexOf(location.pathname) !== -1 || href.indexOf('#kursLekcje') !== -1) {
                var txt = (links[i].textContent || '').trim();
                if (txt) return txt;
            }
        }

        return document.title || 'material';
    }

    function btnStyle() {
        return 'background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);color:#fff;border:none;border-radius:8px;padding:10px 22px;cursor:pointer;font-size:14px;font-weight:700;font-family:Arial,sans-serif;box-shadow:0 3px 12px rgba(102,126,234,0.5);margin-left:12px;display:inline-flex;align-items:center;gap:6px;';
    }

    function downloadQueue(pdfs, baseTitle, onDone) {
        var i = 0;
        var total = pdfs.length;

        function next() {
            if (i >= total) { if (onDone) onDone(); return; }
            var filename = buildFilename(baseTitle, i + 1, total);
            doDownload(pdfs[i].url, filename, null, null, function () {
                i++;
                setTimeout(next, 400);
            });
        }
        next();
    }

    function inject() {
        var oldFloat = document.getElementById('soh-float');
        if (oldFloat) oldFloat.remove();

        var ap = document.getElementById('anchor-point');
        if (ap && !document.getElementById('soh-anchor-btn')) {
            var pdfs = findPdfs();
            var btn = document.createElement('button');
            btn.id = 'soh-anchor-btn';
            btn.innerHTML = '\uD83D\uDCE5 Pobierz PDF' + (pdfs.length > 1 ? ' (' + pdfs.length + ')' : '');
            btn.style.cssText = btnStyle() + 'flex-shrink:0;';

            btn.onclick = function (e) {
                e.preventDefault();
                e.stopPropagation();

                var fresh = findPdfs();
                if (fresh.length === 0) { alert('Nie znaleziono PDF na stronie.'); return; }

                var baseTitle = findTitle();

                var origLabel = btn.innerHTML;
                btn.innerHTML = '\u23F3 Pobieranie ' + fresh.length + '...';
                btn.style.pointerEvents = 'none';

                downloadQueue(fresh, baseTitle, function () {
                    btn.innerHTML = '\u2705 Pobrano!';
                    setTimeout(function () { btn.innerHTML = origLabel; btn.style.pointerEvents = ''; }, 3000);
                });
            };

            ap.appendChild(btn);
        }

        var containers = document.querySelectorAll('div.pdf-container[data-url]');
        for (var j = 0; j < containers.length; j++) {
            var c = containers[j];
            if (c.querySelector('.soh-tb-btn')) continue;

            var url = c.getAttribute('data-url');
            var tb = c.querySelector('.pdf-toolbar');
            if (tb && url) {
                var tbBtn = document.createElement('button');
                tbBtn.className = 'soh-tb-btn';
                tbBtn.innerHTML = '\uD83D\uDCE5 PDF';
                tbBtn.style.cssText = btnStyle() + 'padding:5px 12px;font-size:12px;margin-left:auto;border-radius:6px;';

                (function (pdfUrl, b) {
                    b.onclick = function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        var baseTitle = findTitle();
                        var filename = buildFilename(baseTitle, 1, 1);
                        doDownload(pdfUrl, filename, b, '\uD83D\uDCE5 PDF');
                    };
                })(url, tbBtn);

                tb.appendChild(tbBtn);
            }
        }
    }

    // =============================================
    // PART 3: Auto-read PDF simulation
    // =============================================

    var autoReadState = {
        running: false,
        stopRequested: false,
        scrollTimer: null,
        statusEl: null
    };

    function getPageInfo(container) {
        var countEl = container.querySelector('.page_count');
        var inputEl = container.querySelector('.page_num_input');
        var total = countEl ? parseInt(countEl.textContent, 10) : 0;
        var current = inputEl ? parseInt(inputEl.value, 10) : 0;
        return { current: current, total: total };
    }

    function clickNextPage(container) {
        var btn = container.querySelector('button.next');
        if (btn && !btn.disabled) {
            btn.click();
            return true;
        }
        return false;
    }

    function simulatePageClick(viewer) {
        var rect = viewer.getBoundingClientRect();
        var x = rect.left + Math.random() * rect.width * 0.8 + rect.width * 0.1;
        var y = rect.top + Math.random() * rect.height * 0.6 + rect.height * 0.2;
        viewer.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, clientX: x, clientY: y }));
        viewer.dispatchEvent(new MouseEvent('click', { bubbles: true, clientX: x, clientY: y }));
    }

    function updateStatus(text) {
        if (autoReadState.statusEl) {
            autoReadState.statusEl.textContent = text;
        }
    }

    function smoothScrollPage(viewer, onDone) {
        var scrollTarget = viewer.querySelector('.pdf-page') || viewer;
        var scrollable = viewer;

        scrollable.scrollTop = 0;

        var scrollHeight = scrollable.scrollHeight - scrollable.clientHeight;
        if (scrollHeight <= 0) scrollHeight = 500;

        var scrolled = 0;
        var scrollStep = Math.max(1, Math.floor(scrollHeight / 80));
        var scrollInterval = 150 + Math.floor(Math.random() * 100);
        var clickCounter = 0;

        autoReadState.scrollTimer = setInterval(function () {
            if (autoReadState.stopRequested) {
                clearInterval(autoReadState.scrollTimer);
                onDone(true);
                return;
            }

            scrolled += scrollStep + Math.floor(Math.random() * 3);
            scrollable.scrollTop = scrolled;
            clickCounter++;

            if (clickCounter % (8 + Math.floor(Math.random() * 5)) === 0) {
                simulatePageClick(viewer);
            }

            if (scrolled >= scrollHeight) {
                clearInterval(autoReadState.scrollTimer);

                setTimeout(function () {
                    simulatePageClick(viewer);
                    setTimeout(function () {
                        scrollable.scrollTop = 0;
                        onDone(false);
                    }, 500 + Math.random() * 500);
                }, 300 + Math.random() * 700);
            }
        }, scrollInterval);
    }

    function startAutoRead(container) {
        if (autoReadState.running) return;
        autoReadState.running = true;
        autoReadState.stopRequested = false;

        var viewer = container.querySelector('.pdf-viewer-wrapper') ||
                     container.querySelector('.pdf-main-content') ||
                     container;

        var info = getPageInfo(container);

        function readPage() {
            if (autoReadState.stopRequested) {
                finishAutoRead('Zatrzymano');
                return;
            }

            var pageInfo = getPageInfo(container);
            updateStatus('\uD83D\uDCD6 Czytam strone ' + pageInfo.current + ' / ' + pageInfo.total);

            smoothScrollPage(viewer, function (wasStopped) {
                if (wasStopped) {
                    finishAutoRead('Zatrzymano');
                    return;
                }

                var afterInfo = getPageInfo(container);
                if (afterInfo.current >= afterInfo.total) {
                    finishAutoRead('\u2705 Przeczytano ' + afterInfo.total + ' stron!');
                    return;
                }

                var pauseMs = 800 + Math.random() * 1500;
                setTimeout(function () {
                    if (autoReadState.stopRequested) {
                        finishAutoRead('Zatrzymano');
                        return;
                    }
                    clickNextPage(container);
                    setTimeout(readPage, 600 + Math.random() * 600);
                }, pauseMs);
            });
        }

        readPage();
    }

    function stopAutoRead() {
        autoReadState.stopRequested = true;
        if (autoReadState.scrollTimer) {
            clearInterval(autoReadState.scrollTimer);
        }
    }

    function finishAutoRead(msg) {
        autoReadState.running = false;
        autoReadState.stopRequested = false;
        updateStatus(msg);

        var readBtn = document.getElementById('soh-read-btn');
        if (readBtn) {
            readBtn.innerHTML = '\uD83D\uDCD6 Czytaj PDF';
            readBtn.style.background = 'linear-gradient(135deg,#43e97b 0%,#38f9d7 100%)';
            readBtn.style.color = '#1a1a2e';
            readBtn.style.pointerEvents = '';
        }
        var stopBtn = document.getElementById('soh-stop-btn');
        if (stopBtn) stopBtn.style.display = 'none';

        setTimeout(function () {
            if (autoReadState.statusEl) autoReadState.statusEl.textContent = '';
        }, 5000);
    }

    function injectReadButton() {
        var ap = document.getElementById('anchor-point');
        if (!ap || document.getElementById('soh-read-btn')) return;

        var container = document.querySelector('div.pdf-container');
        if (!container) return;

        // --- Read button ---
        var readBtn = document.createElement('button');
        readBtn.id = 'soh-read-btn';
        readBtn.innerHTML = '\uD83D\uDCD6 Czytaj PDF';
        readBtn.style.cssText = btnStyle() + 'flex-shrink:0;background:linear-gradient(135deg,#43e97b 0%,#38f9d7 100%);color:#1a1a2e;';
        readBtn.onclick = function (e) {
            e.preventDefault();
            e.stopPropagation();

            if (autoReadState.running) return;

            var freshContainer = document.querySelector('div.pdf-container');
            if (!freshContainer) { alert('Nie znaleziono PDF na stronie.'); return; }

            readBtn.innerHTML = '\uD83D\uDCD6 Czytanie...';
            readBtn.style.pointerEvents = 'none';
            stopBtn.style.display = 'inline-flex';

            startAutoRead(freshContainer);
        };
        ap.appendChild(readBtn);

        // --- Stop button ---
        var stopBtn = document.createElement('button');
        stopBtn.id = 'soh-stop-btn';
        stopBtn.innerHTML = '\u23F9 Stop';
        stopBtn.style.cssText = btnStyle() + 'flex-shrink:0;background:linear-gradient(135deg,#eb3349 0%,#f45c43 100%);display:none;';
        stopBtn.onclick = function (e) {
            e.preventDefault();
            e.stopPropagation();
            stopAutoRead();
        };
        ap.appendChild(stopBtn);

        // --- Status text ---
        var status = document.createElement('span');
        status.id = 'soh-read-status';
        status.style.cssText = 'margin-left:12px;font-size:13px;font-weight:600;font-family:Arial,sans-serif;color:#667eea;';
        autoReadState.statusEl = status;
        ap.appendChild(status);
    }

    // =============================================
    // Init
    // =============================================

    inject();
    injectReadButton();

    var retries = 0;
    var iv = setInterval(function () {
        retries++;
        inject();
        injectReadButton();
        if (retries > 40) clearInterval(iv);
    }, 3000);

})();
