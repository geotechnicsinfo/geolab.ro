# geolab.ro

Site-ul laboratorului geotehnic BBCGEOTECHNIC, publicat la https://geolab.ro.

- Textele paginilor sunt în `pages/`; stilul comun în `assets/site.css`.
- `py build.py` asamblează paginile finale: `index.html`, `incercari/`, `echipamente/`, `404.html`.
- Publicare: fișierele construite și `.htaccess` se urcă în folderul `geolab.ro` de pe hostingul cyber_Folks (contul cPanel geotechnic.ro).
- Pe site nu se afișează adresa poștală.

Draftul din octombrie 2026 e păstrat în ramura `draft-octombrie-2026`.

## Portalul clienților (`client/`)

Zona cu cont, la https://geolab.ro/client/. Codul e în `client/` (PHP 8.3). Pe server, în afara folderului public:

- `~/portal/`: `conturi.json` (parolele doar ca hash), `clienti.json`, `acces.log` (jurnal), sesiunile;
- `~/rapoarte/<client>/<lucrare>/`: fișierele fiecărui raport, plus `_lucrare.json` (titlu, locație, stadiu, dată).

Rapoartele se deschid numai prin `client/gate.php`, care verifică sesiunea și clientul. Conturile și lucrările se administrează din `client/admin.php`.
