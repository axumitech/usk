<link rel="manifest" href="/pwa/manifest.webmanifest">
<link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="USK">
<style>
    #usk-launch { position:fixed; inset:0; z-index:1000; display:grid; place-items:center; color:#073e32; background:#f1f7f4; text-align:center; font:1rem system-ui; padding:1rem; }
    html[data-usk-theme-loading] #usk-launch { background:#0d151d; color:#e9f6ef; }
    #usk-launch img { display:block; margin:0 auto 1rem; border-radius:1.35rem; }
    #usk-launch strong { display:block; font-size:1.15rem; }
    #usk-launch small { display:block; margin-top:.5rem; }
    #usk-launch[data-state] small { max-width:22rem; margin-inline:auto; font-size:.95rem; line-height:1.5; }
    #usk-launch button { margin-top:1rem; min-height:44px; padding:.55rem 1.2rem; border:0; border-radius:.65rem; background:#073e32; color:#fff; font:600 1rem system-ui; cursor:pointer; }
    html[data-usk-theme-loading] #usk-launch button { background:#24694e; }
    #usk-launch button:focus-visible { outline:3px solid #b59444; outline-offset:2px; }
    @media (prefers-reduced-motion:no-preference) {
        #usk-launch > div { animation:usk-launch-in .28s ease-out both; }
        @keyframes usk-launch-in { from { opacity:.4; transform:translateY(5px); } }
    }
</style>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (() => {
        let theme = 'system';
        try { theme = localStorage.getItem('usk-dashboard-theme') || 'system'; } catch {}
        if (theme === 'dark' || (theme !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.setAttribute('data-usk-theme-loading', '');
        }
        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            window.uskInstallPrompt = event;
        });
        window.addEventListener('appinstalled', () => { delete window.uskInstallPrompt; });

        // L'écran de lancement ne doit jamais rester indéfiniment : hors connexion, ou si les scripts ne se chargent pas,
        // il explique la situation et propose de réessayer. Aucune donnée n'est mise en cache ici.
        const stalled = (offline) => {
            const launch = document.getElementById('usk-launch');
            const status = document.getElementById('usk-launch-status');
            if (!launch || !status || launch.dataset.state === 'offline') return;
            launch.dataset.state = offline ? 'offline' : 'slow';
            status.textContent = offline
                ? 'Pas de connexion. Votre espace a besoin d’Internet et du serveur de l’université pour afficher vos cours, notes, paiements et documents. La page se rechargera dès le retour de la connexion.'
                : 'Le chargement prend plus de temps que prévu. Vérifiez votre connexion puis réessayez.';
            launch.querySelector('button')?.remove();
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.textContent = 'Réessayer';
            retry.addEventListener('click', () => location.reload());
            status.after(retry);
        };
        window.addEventListener('offline', () => stalled(true));
        window.addEventListener('online', () => { if (document.getElementById('usk-launch')) location.reload(); });
        window.addEventListener('error', (event) => {
            const tag = event.target && event.target.tagName;
            if (tag === 'SCRIPT' || tag === 'LINK') stalled(!navigator.onLine);
        }, true);
        document.addEventListener('DOMContentLoaded', () => { if (!navigator.onLine) stalled(true); });
        setTimeout(() => stalled(!navigator.onLine), 12000);
    })();
</script>
