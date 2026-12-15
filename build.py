"""Asamblează site-ul geolab.ro din pages/*.html.

Fiecare fișier din pages/ începe cu un comentariu:
<!-- title: ... | desc: ... | out: cale/index.html | nav: incercari -->
iar restul e conținutul paginii (între antet și subsol).

Rulare:  py build.py
"""
import hashlib
import pathlib
import re

ROOT = pathlib.Path(__file__).parent
PAGES = ROOT / "pages"

NAV = [
    ("incercari", "Încercări", "incercari/"),
    ("echipamente", "Echipamente", "echipamente/"),
    ("autorizare", "Autorizare", "#autorizare"),
    ("cum-lucram", "Cum lucrăm", "#cum-lucram"),
]

HEAD = """<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<meta name="description" content="{desc}">
<link rel="icon" href="{r}assets/favicon.svg" type="image/svg+xml">
<link rel="preload" href="{r}assets/fonts/hanken-grotesk-latin-500-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{r}assets/site.css?v={cssv}">
</head>
<body>

<header class="top">
  <div class="wrap">
    <a class="brand" href="{home}">BBCGEOTECHNIC<i></i></a>
    <nav aria-label="Principal">
{nav}
    </nav>
    <a class="client" href="{r}client/">Zona clienților</a>
  </div>
</header>

<main>
"""

FOOT = """</main>

<footer>
  <div class="wrap">
    <span>© 2026 BBCGEOTECHNIC S.R.L.</span>
    <span>Laborator de analize și încercări în activitatea de construcții</span>
  </div>
</footer>
{script}</body>
</html>
"""


def nav_html(active, r, home):
    rows = []
    for key, label, href in NAV:
        if href.startswith("#"):  # secțiune a paginii principale
            link = href if r == "" else home + href
        else:
            link = r + href
        cur = ' aria-current="page"' if key == active else ""
        rows.append(f'      <a href="{link}"{cur}>{label}</a>')
    return "\n".join(rows)


# versiunea stilului în adresă, ca browserele să nu folosească un site.css vechi din cache
CSSV = hashlib.sha1((ROOT / "assets" / "site.css").read_bytes()).hexdigest()[:8]

for src in sorted(PAGES.glob("*.html")):
    text = src.read_text(encoding="utf-8")
    m = re.match(r"<!--(.*?)-->\s*", text, re.S)
    meta = dict(
        (k.strip(), v.strip())
        for k, v in (part.split(":", 1) for part in m.group(1).split("|"))
    )
    body = text[m.end():]
    script = ""
    sm = re.search(r"\n<script>.*?</script>\n", body, re.S)
    if sm:  # scriptul paginii merge după subsol
        script, body = sm.group(0).lstrip("\n"), body[: sm.start()] + "\n" + body[sm.end():]
    out = ROOT / meta["out"]
    depth = len(pathlib.PurePosixPath(meta["out"]).parts) - 1
    r = "../" * depth
    home = r or "./"
    if meta.get("abs") == "da":  # pagina de eroare: se poate afișa la orice adresă
        r = home = "/"
    html = (
        HEAD.format(title=meta["title"], desc=meta["desc"], r=r, home=home, cssv=CSSV,
                    nav=nav_html(meta.get("nav", ""), r, home))
        + body.strip("\n") + "\n"
        + FOOT.format(script=script)
    )
    html = html.replace("{r}", r)  # linkuri relative din conținut: {r}incercari/
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(html, encoding="utf-8", newline="\n")
    print("built", meta["out"])
