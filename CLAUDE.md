# Working rules for this repository

## Paid services: never without the owner's permission
- Do not add, call or switch on any paid service or API (Google Maps Platform APIs, SMS gateways,
  WhatsApp/Meta paid messaging, e-invoice/GSP APIs, AI APIs, paid map/geocoding/routing, paid CDNs or
  hosting add-ons) without asking the owner first and getting a clear yes.
- Prefer free options: own calculations in PHP, OpenStreetMap / Leaflet for maps, plain Google Maps
  links (`https://www.google.com/maps/dir/?api=1...`, no key), browser features, PHP mail / SMTP.
- When a feature could use a paid service, build the free version and explain the paid option
  (what it adds, what it costs) so the owner can decide.
- Existing paid integrations stay optional and off until the owner enters their own key in Settings
  (e.g. Google Maps key for the 3D roof design, WhatsApp Cloud API).

## Other standing rules
- `dailikart/solar` is a separate repo handled by the owner: never change it.
- Commit only to branch `claude/sygma-solar-suite-name-0g3js5`; deploy happens when it is merged.
- No zip files: changes go through GitHub.
- Never commit `.env` or secrets. Keep the owner's personal email out of code and public material.
- Use the Sygma logo exactly as provided.
- Run `erp/tests/e2e/full_flow.sh` and `erp/tests/e2e/saas_flow.sh` before pushing ERP changes.
- New tables need a migration; companies update themselves on their first visit after a deploy.
- Demo data: `erp/docs/database/sygma_demo.sql` (built by `build_demo_sql.sh`, travel data in `demo_travel.sql`).
