// ==UserScript==
// @name         Studia Online Helper 5.2.
// @namespace    http://tampermonkey.net/
// @version      5.2
// @description  Keeps lesson timer running + PDF downloads + auto-read simulation (all PDFs)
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
    marker.innerHTML = '<b>StudiaHelper v5.2</b> - skrypt dziala!';
    marker.style.cssText = 'position:fixed;top:0;left:0;right:0;background:#e74c3c;color:#fff;padding:10px 20px;font-size:16px;z-index:2147483647;text-align:center;font-family:Arial,sans-serif;';
    document.body.appendChild(marker);
    setTimeout(function () { marker.style.background = '#27ae60'; marker.innerHTML = '<b>StudiaHelper v5.2</b> - aktywny'; }, 1000);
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
        try {
            var _ac = new (window.AudioContext || window.webkitAudioContext)();
            var _g = _ac.createGain();
            _g.gain.value = 0.00001;
            _g.connect(_ac.destination);
            var _o = _ac.createOscillator();
            _o.frequency.value = 1;
            _o.connect(_g);
            _o.start();
            document.addEventListener('click', function () { if (_ac.state === 'suspended') _ac.resume(); }, true);
            document.addEventListener('keydown', function () { if (_ac.state === 'suspended') _ac.resume(); }, true);
        } catch (e) { }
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
    // Uses a Web Worker for timing so it runs
    // at full speed even when the tab is in background.
    // =============================================

    var worker = null;
    var workerUrl = null;
    var workerCallbacks = {};

    try {
        var workerBlob = new Blob([
            'var timers = {};',
            'var nextId = 1;',
            'onmessage = function(e) {',
            '  var d = e.data;',
            '  if (d.cmd === "setInterval") {',
            '    var id = nextId++;',
            '    timers[id] = setInterval(function(){ postMessage({id:id,type:"tick"}); }, d.ms);',
            '    postMessage({id:id, type:"created"});',
            '  } else if (d.cmd === "setTimeout") {',
            '    var id2 = nextId++;',
            '    timers[id2] = setTimeout(function(){ postMessage({id:id2,type:"tick"}); delete timers[id2]; }, d.ms);',
            '    postMessage({id:id2, type:"created"});',
            '  } else if (d.cmd === "clear") {',
            '    clearInterval(timers[d.id]); clearTimeout(timers[d.id]); delete timers[d.id];',
            '  } else if (d.cmd === "clearAll") {',
            '    for(var k in timers){ clearInterval(timers[k]); clearTimeout(timers[k]); }',
            '    timers = {};',
            '  }',
            '};'
        ].join('\n'), { type: 'application/javascript' });

        workerUrl = URL.createObjectURL(workerBlob);
        worker = new Worker(workerUrl);

        worker.onmessage = function (e) {
            var d = e.data;
            if (d.type === 'tick' && workerCallbacks[d.id]) {
                workerCallbacks[d.id]();
            }
        };
    } catch (e) {
        worker = null;
    }

    function wSetInterval(fn, ms) {
        if (!worker) {
            var idFallback = setInterval(fn, ms);
            return function cancel() { clearInterval(idFallback); };
        }

        var cbId = null;
        var handler = function (e) {
            if (e.data.type === 'created' && cbId === null) {
                cbId = e.data.id;
                workerCallbacks[cbId] = fn;
            }
        };
        worker.addEventListener('message', handler);
        worker.postMessage({ cmd: 'setInterval', ms: ms });
        setTimeout(function () { worker.removeEventListener('message', handler); }, 200);
        return function cancel() {
            if (cbId !== null) {
                worker.postMessage({ cmd: 'clear', id: cbId });
                delete workerCallbacks[cbId];
            }
        };
    }

    function wSetTimeout(fn, ms) {
        if (!worker) {
            setTimeout(fn, ms);
            return;
        }

        var cbId = null;
        var handler = function (e) {
            if (e.data.type === 'created' && cbId === null) {
                cbId = e.data.id;
                workerCallbacks[cbId] = function () {
                    delete workerCallbacks[cbId];
                    fn();
                };
            }
        };
        worker.addEventListener('message', handler);
        worker.postMessage({ cmd: 'setTimeout', ms: ms });
        setTimeout(function () { worker.removeEventListener('message', handler); }, 200);
    }

    // --- Auto-read state (tracks active container & buttons) ---
    var autoReadState = {
        running: false,
        stopRequested: false,
        cancelScroll: null,
        statusEl: null,
        activeContainer: null,
        activeReadBtn: null,
        activeStopBtn: null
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
        var scrollable = viewer;
        scrollable.scrollTop = 0;

        var scrollHeight = scrollable.scrollHeight - scrollable.clientHeight;
        if (scrollHeight <= 0) scrollHeight = 500;

        var scrolled = 0;
        var scrollStep = Math.max(1, Math.floor(scrollHeight / 80));
        var clickCounter = 0;
        var scrollMs = 150 + Math.floor(Math.random() * 100);

        var cancelFn = wSetInterval(function () {
            if (autoReadState.stopRequested) {
                cancelFn();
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
                cancelFn();

                wSetTimeout(function () {
                    simulatePageClick(viewer);
                    wSetTimeout(function () {
                        scrollable.scrollTop = 0;
                        onDone(false);
                    }, 500 + Math.floor(Math.random() * 500));
                }, 300 + Math.floor(Math.random() * 700));
            }
        }, scrollMs);

        autoReadState.cancelScroll = cancelFn;
    }

    function startAutoRead(container) {
        if (autoReadState.running) return;
        autoReadState.running = true;
        autoReadState.stopRequested = false;

        var viewer = container.querySelector('.pdf-viewer-wrapper') ||
                     container.querySelector('.pdf-main-content') ||
                     container;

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

                var pauseMs = 800 + Math.floor(Math.random() * 1500);
                wSetTimeout(function () {
                    if (autoReadState.stopRequested) {
                        finishAutoRead('Zatrzymano');
                        return;
                    }
                    clickNextPage(container);
                    wSetTimeout(readPage, 600 + Math.floor(Math.random() * 600));
                }, pauseMs);
            });
        }

        readPage();
    }

    function stopAutoRead() {
        autoReadState.stopRequested = true;
        if (autoReadState.cancelScroll) autoReadState.cancelScroll();
        if (worker) worker.postMessage({ cmd: 'clearAll' });
        workerCallbacks = {};
    }

    function finishAutoRead(msg) {
        autoReadState.running = false;
        autoReadState.stopRequested = false;
        if (worker) worker.postMessage({ cmd: 'clearAll' });
        workerCallbacks = {};
        updateStatus(msg);

        if (autoReadState.activeReadBtn) {
            autoReadState.activeReadBtn.innerHTML = '\uD83D\uDCD6 Czytaj';
            autoReadState.activeReadBtn.style.background = 'linear-gradient(135deg,#43e97b 0%,#38f9d7 100%)';
            autoReadState.activeReadBtn.style.color = '#1a1a2e';
            autoReadState.activeReadBtn.style.pointerEvents = '';
        }
        if (autoReadState.activeStopBtn) {
            autoReadState.activeStopBtn.style.display = 'none';
        }

        var statusRef = autoReadState.statusEl;
        autoReadState.activeContainer = null;
        autoReadState.activeReadBtn = null;
        autoReadState.activeStopBtn = null;

        wSetTimeout(function () {
            if (statusRef) statusRef.textContent = '';
        }, 5000);
    }

    // --- Inject read buttons into EVERY pdf-container toolbar ---
    function injectReadButtons() {
        var containers = document.querySelectorAll('div.pdf-container');
        for (var j = 0; j < containers.length; j++) {
            var c = containers[j];
            if (c.querySelector('.soh-read-tb-btn')) continue;

            var tb = c.querySelector('.pdf-toolbar');
            if (!tb) continue;

            var readBtn = document.createElement('button');
            readBtn.className = 'soh-read-tb-btn';
            readBtn.innerHTML = '\uD83D\uDCD6 Czytaj';
            readBtn.style.cssText = btnStyle() + 'padding:5px 12px;font-size:12px;margin-left:8px;border-radius:6px;background:linear-gradient(135deg,#43e97b 0%,#38f9d7 100%);color:#1a1a2e;';

            var stopBtn = document.createElement('button');
            stopBtn.className = 'soh-stop-tb-btn';
            stopBtn.innerHTML = '\u23F9 Stop';
            stopBtn.style.cssText = btnStyle() + 'padding:5px 12px;font-size:12px;margin-left:4px;border-radius:6px;background:linear-gradient(135deg,#eb3349 0%,#f45c43 100%);display:none;';

            var status = document.createElement('span');
            status.className = 'soh-read-tb-status';
            status.style.cssText = 'margin-left:8px;font-size:11px;font-weight:600;font-family:Arial,sans-serif;color:#667eea;white-space:nowrap;';

            (function (container, rBtn, sBtn, statusEl) {
                rBtn.onclick = function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (autoReadState.running) {
                        if (autoReadState.activeContainer === container) return;
                        alert('Inny PDF jest aktualnie czytany. Zatrzymaj go najpierw.');
                        return;
                    }

                    rBtn.innerHTML = '\uD83D\uDCD6 Czytanie...';
                    rBtn.style.pointerEvents = 'none';
                    sBtn.style.display = 'inline-flex';
                    autoReadState.statusEl = statusEl;
                    autoReadState.activeContainer = container;
                    autoReadState.activeReadBtn = rBtn;
                    autoReadState.activeStopBtn = sBtn;

                    startAutoRead(container);
                };

                sBtn.onclick = function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    stopAutoRead();
                };
            })(c, readBtn, stopBtn, status);

            tb.appendChild(readBtn);
            tb.appendChild(stopBtn);
            tb.appendChild(status);
        }
    }

    // =============================================
    // Init
    // =============================================

    inject();
    injectReadButtons();

    var retries = 0;
    var iv = setInterval(function () {
        retries++;
        inject();
        injectReadButtons();
        if (retries > 40) clearInterval(iv);
    }, 3000);

})();
