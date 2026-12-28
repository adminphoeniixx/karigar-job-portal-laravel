# Worker app: searchable places, area, skills by category (28 Dec 2026)

No endpoint changed; the app now uses two that were already there. Done in the worker app and on the website.

- **State, city, area** open a sheet with a search box (sign-up and Edit profile). City and area can be used as typed.
- **Area / Mohalla** is new in sign-up: `GET /reference/areas?state=&city=` → `areas[] {name, pincode, latitude, longitude}`.
  With the phone's own position the nearest areas come first, with the distance, and up to 6 show as one-tap choices.
  Saved with `PATCH /worker/profile`: `area`, `latitude`, `longitude`, `location_source` (`gps` = the phone or a pin
  moved by hand, `area` = an area picked).
- **Skills** come from the chosen category: `GET /reference` → `category_skills {category: [skills]}`. "Add other skill"
  takes a typed one. The category is saved first in `skills`, then the skills.
- **Skip for now** is on its own line under Finish setup.
