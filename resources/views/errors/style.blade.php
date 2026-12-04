<style>
:root{--bg:#f7f5ef;--surface:#fff;--text:#16352c;--muted:#4f5f4a;--border:#dde3d6;--brand:#073e32;--brand-hover:#155b43;--accent:#b59444;color-scheme:light dark}
@media(prefers-color-scheme:dark){:root{--bg:#0d151d;--surface:#15232c;--text:#eef4ed;--muted:#b2c5bd;--border:#374e50;--brand:#205c47;--brand-hover:#2a7259;--accent:#e6c470}}
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px 16px;background:var(--bg);color:var(--text);font:16px/1.6 'DM Sans',system-ui,sans-serif}
main{width:100%;max-width:560px;padding:32px;border:1px solid var(--border);border-radius:12px;background:var(--surface)}
.brand{display:flex;align-items:center;gap:12px;margin:0 0 28px;color:var(--text);font-weight:600;font-size:15px;text-decoration:none}
.brand img{width:44px;height:44px;border-radius:8px;background:#073e32;padding:4px}
.code{margin:0 0 6px;color:var(--accent);font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
h1{margin:0 0 12px;font:400 clamp(28px,6vw,36px)/1.15 'Libre Caslon Display',Georgia,serif;letter-spacing:-.02em}
p.msg{margin:0 0 24px;color:var(--muted)}
nav{display:flex;flex-wrap:wrap;gap:10px}
nav a{display:inline-flex;align-items:center;min-height:44px;padding:0 16px;border:1px solid var(--border);border-radius:8px;color:var(--text);font-weight:600;font-size:15px;text-decoration:none}
nav a:hover{background:color-mix(in srgb,var(--border) 45%,transparent)}
nav a.primary{background:var(--brand);border-color:var(--brand);color:#fff}
nav a.primary:hover{background:var(--brand-hover)}
a:focus-visible{outline:3px solid var(--accent);outline-offset:3px}
@media(max-width:480px){main{padding:24px 20px}nav a{flex:1 1 100%;justify-content:center}}
</style>
