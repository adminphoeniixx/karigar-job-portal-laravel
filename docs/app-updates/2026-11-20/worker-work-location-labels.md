# Worker app: work location chips now read "At workplace / Site", "Work from home", "Both (Site & Home)"

Asked on 2026-11-20 (the employer's job form wording changed). Only the texts
change. `work_mode` is still `on_site`, `remote` or `both`. The new texts come
after the next deploy.

`work_mode_label` on job cards, the job detail, home "Latest jobs" and saved
jobs (`GET /jobs`, `GET /jobs/{id}`, `GET /worker/dashboard`,
`GET /worker/saved`):

| `work_mode` | Was | Now | Hindi |
|---|---|---|---|
| `on_site` | On-site | **At workplace / Site** | कार्यस्थल / साइट पर |
| `remote` | Work from home | **Work from home** (unchanged) | घर से काम |
| `both` | On-site or from home | **Both (Site & Home)** | दोनों (साइट और घर) |

If the app shows `work_mode_label`, nothing to change. If it has its own text
per `work_mode`, use the ones above. The chip next to the location still shows
for `remote` and `both` only, e.g. "📍 Jaipur, Rajasthan · Both (Site & Home)".
