<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">

    <title>@yield('title', 'Dashboard HSE') - Dashboard HSE</title>

    <script>
        (function() {
            try {
                if (localStorage.getItem('hse_theme') === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}?v={{ filemtime(public_path('css/dashboard.css')) }}">
    <style>
        #nav-progress-bar {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            width: 0%;
            background: linear-gradient(90deg, #10b981, #06b6d4, #0088ff);
            z-index: 9999;
            opacity: 0;
            pointer-events: none;
            transition: width 0.35s ease, opacity 0.2s ease;
        }
        #nav-progress-bar.is-loading {
            opacity: 1;
            width: 78%;
        }
        .site-header {
            position: sticky;
            border-bottom: none;
        }
        .site-header::after {
            content: "";
            display: block;
            height: 2px;
            width: 100%;
            background: linear-gradient(90deg, rgba(16, 185, 129, 0.55), rgba(6, 182, 212, 0.55) 50%, rgba(0, 136, 255, 0.6));
        }
        .desktop-nav a.is-active {
            color: #ffffff;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.18), rgba(6, 182, 212, 0.2) 50%, rgba(0, 136, 255, 0.24));
            box-shadow: inset 0 0 0 1px rgba(56, 189, 248, 0.28);
        }
        .header-actions {
            margin-left: auto;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }
        .btn-theme-header {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 32px;
            padding: 0 10px;
            border-radius: 99px;
            border: 1px solid rgba(148, 163, 184, 0.35);
            background: rgba(255, 255, 255, 0.08);
            color: #e6f2ff;
            font-size: 12.5px;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease, transform 0.15s ease;
            flex-shrink: 0;
        }
        .btn-theme-header:hover {
            background: rgba(255, 255, 255, 0.18);
            color: #ffffff;
            border-color: rgba(148, 163, 184, 0.65);
        }
        .btn-theme-header .icon-sun { display: none; }
        .btn-theme-header .icon-moon { display: block; }
        html.dark .btn-theme-header .icon-sun { display: block; color: #fbbf24; }
        html.dark .btn-theme-header .icon-moon { display: none; }
        .btn-sync-header {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 13px;
            border-radius: 99px;
            border: 1px solid rgba(56, 189, 248, 0.34);
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.14), rgba(6, 182, 212, 0.16) 50%, rgba(0, 136, 255, 0.2));
            color: #e6f2ff;
            font-size: 12.5px;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
            flex-shrink: 0;
        }
        .btn-sync-header:hover {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.26), rgba(6, 182, 212, 0.28) 50%, rgba(0, 136, 255, 0.32));
            color: #ffffff;
            border-color: rgba(56, 189, 248, 0.65);
            box-shadow: 0 2px 10px rgba(6, 182, 212, 0.18);
        }
        .btn-sync-header.is-syncing svg {
            animation: hse-spin 0.9s linear infinite;
        }
        .btn-sync-label,
        .btn-theme-label {
            display: none;
        }
        @media (min-width: 860px) {
            .header-actions {
                margin-left: 8px;
            }
            .btn-sync-label {
                display: inline;
            }
        }
        @keyframes hse-spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        @media print {
            #nav-progress-bar, .header-actions, .btn-sync-header, .btn-theme-header, .site-header::after { display: none !important; }
        }
    </style>
</head>
<body>
    <div id="nav-progress-bar" aria-hidden="true"></div>

        <header class="site-header">
        <div class="site-header-inner">
            <button id="menu-toggle" class="menu-toggle" aria-label="Toggle Menu" title="Menu">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
            </button>

            <a href="{{ route('beranda') }}" class="brand" aria-label="Dashboard HSE">
                <!-- Brand HSE Typography -->
                <div class="brand-hse">
                    <div class="brand-hse-text">
                        <span class="brand-hse-title">HSE</span>
                        <span class="brand-hse-desc">Health, Safety &amp; Environment</span>
                    </div>
                </div>
            </a>

            <nav class="desktop-nav" aria-label="Menu utama">
                <a href="{{ route('beranda') }}" class="{{ request()->routeIs('beranda') ? 'is-active' : '' }}">Beranda</a>
                <a href="{{ route('konsumsi-listrik') }}" class="{{ request()->routeIs('konsumsi-listrik') ? 'is-active' : '' }}">Konsumsi kWh</a>
                <a href="{{ route('checklist-forklift') }}" class="{{ request()->routeIs('checklist-forklift') ? 'is-active' : '' }}">Checklist Forklift</a>
                <a href="{{ route('registrasi-kendaraan') }}" class="{{ request()->routeIs('registrasi-kendaraan') ? 'is-active' : '' }}">Data Kendaraan</a>
                <a href="{{ route('permit-entry') }}" class="{{ request()->routeIs('permit-entry') ? 'is-active' : '' }}">Permit to Entry</a>
                <a href="{{ route('permit-work') }}" class="{{ request()->routeIs('permit-work') ? 'is-active' : '' }}">Permit to Work</a>
            </nav>

            <div class="header-actions">
                <button type="button" id="btn-theme-toggle" class="btn-theme-header" title="Aktifkan Mode Gelap" aria-label="Ganti Mode Gelap / Terang">
                    <svg class="icon-moon" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>
                    </svg>
                    <svg class="icon-sun" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="4"/>
                        <path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>
                    </svg>
                </button>
                @if(isset($syncScope))
                <button type="button" id="btn-sync-now" class="btn-sync-header" title="Sinkronkan data terbaru dari Google Spreadsheet">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="url(#prysmianSyncGrad)" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <defs>
                            <linearGradient id="prysmianSyncGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#34d399"/>
                                <stop offset="50%" stop-color="#22d3ee"/>
                                <stop offset="100%" stop-color="#38bdf8"/>
                            </linearGradient>
                        </defs>
                        <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/>
                    </svg>
                    <span class="btn-sync-label">Sync</span>
                </button>
                @endif
            </div>
        </div>
    </header>

    <div class="sidebar-drawer" id="sidebar-drawer">
        <div class="sidebar-header">
            <span class="sidebar-title">Menu Utama</span>
            <button id="menu-close" class="menu-close" aria-label="Tutup Menu">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <nav class="nav" aria-label="Menu utama">
            <a href="{{ route('beranda') }}" class="{{ request()->routeIs('beranda') ? 'is-active' : '' }}">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                Beranda
            </a>
            <a href="{{ route('konsumsi-listrik') }}" class="{{ request()->routeIs('konsumsi-listrik') ? 'is-active' : '' }}">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                Konsumsi kWh
            </a>
            <a href="{{ route('checklist-forklift') }}" class="{{ request()->routeIs('checklist-forklift') ? 'is-active' : '' }}">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/></svg>
                Checklist Forklift
            </a>
            <a href="{{ route('registrasi-kendaraan') }}" class="{{ request()->routeIs('registrasi-kendaraan') ? 'is-active' : '' }}">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                Data Kendaraan
            </a>
            <a href="{{ route('permit-entry') }}" class="{{ request()->routeIs('permit-entry') ? 'is-active' : '' }}">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>
                Permit to Entry
            </a>
            <a href="{{ route('permit-work') }}" class="{{ request()->routeIs('permit-work') ? 'is-active' : '' }}">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                Permit to Work
            </a>
        </nav>
    </div>
    <div class="sidebar-overlay" id="sidebar-overlay"></div>

    <main class="page @yield('page-class')">
        @yield('content')
    </main>

    <footer class="hse-site-footer">
        <div class="hse-site-footer-left">
            <span class="hse-live-pill"><span class="hse-live-dot"></span> Live</span>
            <span><strong>HSE Monitoring System</strong> &bull; Health, Safety &amp; Environment</span>
        </div>
        <div>
            Sinkron terakhir: <strong id="footer-sync-time">{{ now()->timezone('Asia/Jakarta')->format('d/m/Y, H:i') }} WIB</strong>
        </div>
    </footer>

    <div class="hse-lightbox" id="hse-lightbox" role="dialog" aria-modal="true" aria-labelledby="hse-lightbox-title">
        <div class="hse-lightbox-card">
            <div class="hse-lightbox-head">
                <span class="hse-lightbox-title" id="hse-lightbox-title">Preview Foto</span>
                <div class="hse-lightbox-actions">
                    <a href="#" id="hse-lightbox-ext" class="hse-lightbox-ext" target="_blank" rel="noopener noreferrer">Buka Asli &#8599;</a>
                    <button type="button" id="hse-lightbox-close" class="hse-lightbox-close" aria-label="Tutup preview">&times;</button>
                </div>
            </div>
            <div class="hse-lightbox-body">
                <img src="" alt="Preview Foto" id="hse-lightbox-img" class="hse-lightbox-img">
                <span id="hse-lightbox-loading" class="hse-lightbox-loading" hidden>Memuat HD...</span>
            </div>
        </div>
    </div>

    <div class="toast" id="toast" role="status" aria-live="polite"></div>

    @yield('scripts')
    <script src="{{ asset('js/dashboard.js') }}?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const animateValue = (obj, duration) => {
            const rawHtml = obj.innerHTML.trim();
            // Match numbers formatted with dots, optionally followed by other HTML/text
            const match = rawHtml.match(/^([0-9.]+)([\s\S]*)$/);
            if (!match) return;
            
            const rawNum = match[1].replace(/\./g, '');
            const finalVal = parseInt(rawNum, 10);
            if (isNaN(finalVal)) return;
            
            const suffix = match[2] || '';
            
            let startTimestamp = null;
            const step = (timestamp) => {
                if (!startTimestamp) startTimestamp = timestamp;
                const progress = Math.min((timestamp - startTimestamp) / duration, 1);
                const easeProgress = 1 - Math.pow(1 - progress, 4);
                let currentVal = Math.floor(easeProgress * finalVal);
                
                obj.innerHTML = currentVal.toLocaleString('id-ID') + suffix;
                
                if (progress < 1) {
                    window.requestAnimationFrame(step);
                } else {
                    obj.innerHTML = finalVal.toLocaleString('id-ID') + suffix;
                }
            };
            window.requestAnimationFrame(step);
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    let el = entry.target;
                    if (!el.hasAttribute('data-animated')) {
                        el.setAttribute('data-animated', 'true');
                        animateValue(el, 1200);
                    }
                }
            });
        }, { threshold: 0.1 });
        
        // Wait a small delay so elements have time to render before animation starts
        setTimeout(() => {
            document.querySelectorAll('.stat-value').forEach(el => observer.observe(el));
        }, 100);
    });
    </script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const toggleBtn = document.getElementById('menu-toggle');
        const closeBtn = document.getElementById('menu-close');
        const drawer = document.getElementById('sidebar-drawer');
        const overlay = document.getElementById('sidebar-overlay');
        
        function openMenu() {
            drawer.classList.add('is-open');
            overlay.classList.add('is-open');
            document.body.style.overflow = 'hidden';
        }
        function closeMenu() {
            drawer.classList.remove('is-open');
            overlay.classList.remove('is-open');
            document.body.style.overflow = '';
        }
        
        if(toggleBtn) toggleBtn.addEventListener('click', openMenu);
        if(closeBtn) closeMenuBtn = closeBtn.addEventListener('click', closeMenu);
        if(overlay) overlay.addEventListener('click', closeMenu);

        // Top progress bar on page navigation
        const progressBar = document.getElementById('nav-progress-bar');
        document.querySelectorAll('a[href]').forEach(function(link) {
            link.addEventListener('click', function(e) {
                if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
                const href = link.getAttribute('href') || '';
                if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.target === '_blank' || link.hasAttribute('download')) return;
                if (progressBar) {
                    progressBar.classList.add('is-loading');
                }
            });
        });
        window.addEventListener('pageshow', function() {
            if (progressBar) {
                progressBar.classList.remove('is-loading');
            }
        });

        // Stale-While-Revalidate background sync + manual sync button
        const syncScope = @json($syncScope ?? null);
        const isSyncStale = @json($isSyncStale ?? false);
        const syncUrl = @json(route('api.sync'));
        const syncBtn = document.getElementById('btn-sync-now');
        const toastEl = document.getElementById('toast');

        function showSyncToast(htmlText, tone, clickableReload) {
            if (!toastEl) return;
            toastEl.innerHTML = htmlText;
            toastEl.dataset.tone = tone || 'info';
            toastEl.style.cursor = clickableReload ? 'pointer' : '';
            toastEl.onclick = clickableReload ? function() { window.location.reload(); } : null;
            toastEl.classList.add('is-visible');
            setTimeout(function() {
                toastEl.classList.remove('is-visible');
                toastEl.onclick = null;
                toastEl.style.cursor = '';
            }, clickableReload ? 7000 : 3500);
        }

        function runSpreadsheetSync(force) {
            if (!syncScope) return;
            if (syncBtn) {
                syncBtn.classList.add('is-syncing');
                syncBtn.disabled = true;
            }
            const url = syncUrl + '?scope=' + encodeURIComponent(syncScope) + (force ? '&force=1' : '');
            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(function(res) { return res.ok ? res.json() : null; })
                .then(function(data) {
                    if (!data) return;
                    const footerSync = document.getElementById('footer-sync-time');
                    if (footerSync && data.synced_at) {
                        footerSync.textContent = data.synced_at;
                    }
                    if (force) {
                        if (data.changed) {
                            showSyncToast('Data diperbarui dari Spreadsheet, memuat ulang...', 'success', false);
                            setTimeout(function() { window.location.reload(); }, 600);
                        } else {
                            showSyncToast('Data sudah paling baru (' + (data.synced_at || '') + ')', 'success', false);
                        }
                    } else if (data.changed) {
                        showSyncToast('Data baru dari Spreadsheet tersedia &bull; <u>Klik untuk muat ulang</u>', 'success', true);
                    }
                })
                .catch(function() {
                    if (force) {
                        showSyncToast('Gagal menyinkronkan dengan Google Spreadsheet.', 'error', false);
                    }
                })
                .finally(function() {
                    if (syncBtn) {
                        syncBtn.classList.remove('is-syncing');
                        syncBtn.disabled = false;
                    }
                });
        }

        if (syncBtn) {
            syncBtn.addEventListener('click', function() {
                runSpreadsheetSync(true);
            });
        }

        if (syncScope && isSyncStale) {
            setTimeout(function() {
                runSpreadsheetSync(false);
            }, 150);
        }

        const flashSuccess = @json(session('success'));
        if (flashSuccess) {
            showSyncToast(flashSuccess, 'success', false);
        }

        // Theme (Dark / Light Mode) toggle
        const themeBtn = document.getElementById('btn-theme-toggle');
        const themeMeta = document.querySelector('meta[name="theme-color"]');

        function syncThemeUi() {
            const isDark = document.documentElement.classList.contains('dark');
            if (themeBtn) {
                themeBtn.title = isDark ? 'Aktifkan Mode Terang' : 'Aktifkan Mode Gelap';
                themeBtn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            }
            if (themeMeta) {
                themeMeta.setAttribute('content', isDark ? '#08111e' : '#ffffff');
            }
            if (window.Chart) {
                window.Chart.defaults.color = isDark ? '#b8c7dc' : '#44566F';
                window.Chart.defaults.borderColor = isDark ? 'rgba(148, 163, 184, 0.14)' : '#f1f5f9';
                if (window.Chart.instances) {
                    Object.values(window.Chart.instances).forEach(function(chart) {
                        try {
                            if (chart.options && chart.options.scales) {
                                Object.values(chart.options.scales).forEach(function(sc) {
                                    if (sc.ticks) sc.ticks.color = isDark ? '#b8c7dc' : '#44566F';
                                    if (sc.grid) sc.grid.color = isDark ? 'rgba(148, 163, 184, 0.14)' : '#f1f5f9';
                                });
                            }
                            chart.update('none');
                        } catch (e) {}
                    });
                }
            }
        }

        syncThemeUi();

        if (themeBtn) {
            themeBtn.addEventListener('click', function() {
                const isDark = document.documentElement.classList.toggle('dark');
                try {
                    localStorage.setItem('hse_theme', isDark ? 'dark' : 'light');
                } catch (e) {}
                syncThemeUi();
            });
        }

        // Global photo lightbox for all .img-thumbnail links
        const lb = document.getElementById('hse-lightbox');
        const lbImg = document.getElementById('hse-lightbox-img');
        const lbTitle = document.getElementById('hse-lightbox-title');
        const lbExt = document.getElementById('hse-lightbox-ext');
        const lbClose = document.getElementById('hse-lightbox-close');
        const lbLoading = document.getElementById('hse-lightbox-loading');
        let lbToken = 0;

        function resolveLightboxUrl(href, thumbSrc) {
            if (href) {
                const m1 = href.match(/id=([^&]+)/);
                if (m1) return 'https://lh3.googleusercontent.com/d/' + m1[1] + '=w1600';
                const m2 = href.match(/file\/d\/([^\/]+)/);
                if (m2) return 'https://lh3.googleusercontent.com/d/' + m2[1] + '=w1600';
            }
            return thumbSrc || href || '';
        }

        function closeLightbox() {
            if (!lb) return;
            lbToken++;
            lb.classList.remove('is-open');
            document.body.style.overflow = '';
            if (lbLoading) lbLoading.hidden = true;
            if (lbImg) {
                lbImg.onload = null;
                lbImg.onerror = null;
                lbImg.removeAttribute('src');
            }
        }

        document.addEventListener('click', function(e) {
            const thumb = e.target.closest ? e.target.closest('.img-thumbnail') : null;
            if (!thumb || !lb || !lbImg) return;
            const anchor = thumb.closest('a[href]');
            const origHref = anchor ? anchor.getAttribute('href') : thumb.getAttribute('src');
            if (!origHref) return;

            e.preventDefault();
            const currentToken = ++lbToken;
            const titleText = (anchor && anchor.getAttribute('title')) || thumb.getAttribute('alt') || 'Preview Foto';
            if (lbTitle) lbTitle.textContent = titleText;
            if (lbExt) lbExt.setAttribute('href', origHref);

            const thumbSrc = thumb.getAttribute('src') || '';
            const hdUrl = resolveLightboxUrl(origHref, thumbSrc);

            // Tampilkan thumbnail yang sudah ter-cache secara instan (0 ms delay)
            lbImg.src = thumbSrc || hdUrl;
            lb.classList.add('is-open');
            document.body.style.overflow = 'hidden';

            if (hdUrl && hdUrl !== thumbSrc) {
                if (lbLoading) lbLoading.hidden = false;
                const preloader = new Image();
                preloader.onload = function() {
                    if (currentToken !== lbToken) return;
                    lbImg.src = hdUrl;
                    if (lbLoading) lbLoading.hidden = true;
                };
                preloader.onerror = function() {
                    if (currentToken !== lbToken) return;
                    if (lbLoading) lbLoading.hidden = true;
                };
                preloader.src = hdUrl;
            } else if (lbLoading) {
                lbLoading.hidden = true;
            }
        });

        if (lbClose) lbClose.addEventListener('click', closeLightbox);
        if (lb) {
            lb.addEventListener('click', function(e) {
                if (e.target === lb) closeLightbox();
            });
        }
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && lb && lb.classList.contains('is-open')) {
                closeLightbox();
            }
        });
    });
    </script>
</body>
</html>
