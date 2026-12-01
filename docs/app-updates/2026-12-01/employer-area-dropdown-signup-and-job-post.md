# State → City → Area (sign-up and New Job Post)

Done in the employer app on branch `app-fixes-2026-11-28`. Needs this day's server deploy.

## List the areas of a city

`GET /api/v1/reference/areas?state=Rajasthan&city=Jaipur` (public)

```json
{ "areas": [ { "name": "Malviya Nagar", "pincode": "302017", "latitude": 26.91925, "longitude": 75.71964 } ] }
```

- Names are India Post's post-office localities, A–Z. `latitude` / `longitude` may be `null`.
- The list is not complete: let the employer use what they typed.
- Some postal points are wrong by several km. The app searches the area on the phone first
  (`lib/core/area_pin.dart`) and uses the listed point only as the fallback.

## Send and read

| Where | Field | Notes |
|---|---|---|
| `PUT /employer/profile` | `area` (≤120) | A new city sent without `area` clears the old one |
| `POST/PUT /employer/jobs` | `area` (≤120) | Send `latitude`/`longitude` of the area: "Nearby" is counted from the pin |
| Profile and job answers | `area` | |

Send `area` on its own. Do not put `Area: …` inside `address` any more.
