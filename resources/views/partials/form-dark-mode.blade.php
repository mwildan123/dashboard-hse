<script>
    (function() {
        try {
            if (localStorage.getItem('hse_theme') === 'dark') {
                document.documentElement.classList.add('dark');
            }
        } catch (e) {}
    })();
</script>
<style>
    html.dark { color-scheme: dark; }
    html.dark body { background-color: #08111e !important; color: #e8effa !important; }
    html.dark .bg-white { background-color: #0f1c2e !important; color: #e8effa !important; }
    html.dark .bg-slate-50 { background-color: #15243b !important; color: #cbd5e1 !important; }
    html.dark .ring-slate-200 { --tw-ring-color: #1f3452 !important; }
    html.dark .border-slate-300, html.dark .border-slate-200 { border-color: #243b5c !important; }
    html.dark .text-slate-900 { color: #f1f5f9 !important; }
    html.dark .text-slate-800 { color: #e2e8f0 !important; }
    html.dark .text-slate-700 { color: #cbd5e1 !important; }
    html.dark .text-slate-600, html.dark .text-slate-500 { color: #94a3b8 !important; }
    html.dark input:not([type="file"]), html.dark select, html.dark textarea {
        background-color: #132238 !important;
        color: #e8effa !important;
        border-color: #243b5c !important;
    }
    html.dark input::placeholder, html.dark textarea::placeholder { color: #6f84a2 !important; }
    html.dark input[readonly] { background-color: #0b1626 !important; color: #94a3b8 !important; }
    html.dark input[type="file"] { background-color: #132238 !important; color: #cbd5e1 !important; }
    html.dark .bg-emerald-50 { background-color: rgba(16, 185, 129, 0.14) !important; border-color: rgba(16, 185, 129, 0.35) !important; color: #6ee7b7 !important; }
    html.dark .bg-rose-50 { background-color: rgba(244, 63, 94, 0.14) !important; border-color: rgba(244, 63, 94, 0.35) !important; color: #fda4af !important; }
    html.dark a.bg-slate-50:hover, html.dark button.bg-white:hover { background-color: #1e334f !important; }
</style>
