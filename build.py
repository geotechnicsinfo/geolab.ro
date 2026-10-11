#!/usr/bin/env python3
"""Assembles the static pages of geolab.ro from pages/*.html (body only)
into the site root with the shared header and footer. Run: python3 build.py"""
import pathlib, re

ROOT = pathlib.Path(__file__).parent
PAGES = ROOT / "pages"

NAV = [
    ("index.html", "Acasă"),
    ("incercari.html", "Încercări"),
    ("echipamente.html", "Echipamente"),
    ("comanda.html", "Comandă probe"),
    ("contact.html", "Contact"),
]

HEAD = """<!doctype html>
<html lang="ro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<meta name="description" content="{desc}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
</head>
<body>
<header class="top">
  <div class="wrap">
    <a class="brand" href="index.html">geolab.ro <small>laborator geotehnic BBCGEOTECHNIC</small></a>
    <button class="nav-toggle" aria-expanded="false" aria-controls="nav" onclick="const n=document.getElementById('nav');n.classList.toggle('open');this.setAttribute('aria-expanded',n.classList.contains('open'))">Meniu</button>
    <nav class="nav" id="nav">
{nav}
    </nav>
  </div>
</header>
<main>
"""

FOOT = """</main>
<footer>
  <div class="wrap">
    <div>
      <p><strong>BBCGEOTECHNIC S.R.L.</strong><br>Laborator de analize și încercări în activitatea de construcții<br>Autorizație ISC nr. 4084 / 03.08.2023 — profile GTF și D</p>
      <p>Laborator: str. Paroșeni nr. 71A, camera 1, Sector 2, București<br>Birou: str. Galița nr. 10, București</p>
    </div>
    <div>
      <p><a href="tel:+40723833382">0723 833 382</a><br><a href="mailto:office.geotehnica@gmail.com">office.geotehnica@gmail.com</a></p>
    </div>
    <div>
      <p><a href="incercari.html">Încercări</a><br><a href="echipamente.html">Echipamente</a><br><a href="comanda.html">Comandă probe</a><br><a href="contact.html">Contact</a></p>
    </div>
    <div class="legal">
      <p>BBCGEOTECHNIC S.R.L. · CUI <span class="todo">de completat</span> · Nr. Reg. Com. <span class="todo">de completat</span> · <a href="https://anpc.ro" rel="noopener">ANPC</a> · <a href="confidentialitate.html">Politica de confidențialitate</a></p>
    </div>
  </div>
</footer>
</body>
</html>
"""

for src in sorted(PAGES.glob("*.html")):
    body = src.read_text(encoding="utf-8")
    m = re.match(r"<!--\s*title:(.*?)\s*\|\s*desc:(.*?)\s*-->\s*", body, re.S)
    title, desc = (m.group(1).strip(), m.group(2).strip()) if m else (src.stem, "")
    body = body[m.end():] if m else body
    nav = "\n".join(
        f'      <a href="{href}"{" aria-current=\"page\"" if href == src.name else ""}>{label}</a>'
        for href, label in NAV
    )
    out = HEAD.format(title=title, desc=desc, nav=nav) + body + FOOT
    (ROOT / src.name).write_text(out, encoding="utf-8")
    print("built", src.name)
