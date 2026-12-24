# Add-ons

An add-on is a folder that plugs a feature into E-Commerce Kit without changing core files. E-Commerce Kit loads
every add-on it finds here (shipped with the code) and in `storage/app/addons/` (installed later; kept
across updates). Switch one off with `ECOM_ADDONS_DISABLED=slug,slug` in `.env`.

Full guide: [docs/ADDONS.md](../docs/ADDONS.md).
