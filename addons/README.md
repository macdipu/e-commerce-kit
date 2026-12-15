# Add-ons

An add-on is a folder that plugs a feature into HelloSquare without changing core files. HelloSquare loads
every add-on it finds here (shipped with the code) and in `storage/app/addons/` (installed later; kept
across updates). Switch one off with `HELLOSQUARE_ADDONS_DISABLED=slug,slug` in `.env`.

Full guide: [docs/ADDONS.md](../docs/ADDONS.md).
