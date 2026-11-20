# Employer app: the "Work location" options say "At workplace / Site", "Work from home", "Both (Site & Home)"

Asked on 2026-11-20. Only the wording changes. `work_mode` is still `on_site`,
`remote` or `both`, with the same validation and the same defaults for older
builds. The server side is live after the next deploy.

## The options

Job form, "Where will the karigar work?" (work location):

| `work_mode` | Was | Now | Hindi |
|---|---|---|---|
| `on_site` | On-site | **At workplace / Site** | कार्यस्थल / साइट पर |
| `remote` | Work from home | **Work from home** (unchanged) | घर से काम |
| `both` | On-site or from home | **Both (Site & Home)** | दोनों (साइट और घर) |

The short descriptions under each option don't change.

## Where the app gets them

- **Job form:** `GET /employer/jobs/form-options` → `work_modes[].label` gives
  the new texts. If the app shows these labels, as the 2026-11-05 doc asked,
  there is nothing to change. If it has its own texts, use the ones above.
  ```json
  "work_modes": [ { "value": "on_site", "label": "At workplace / Site" },
                  { "value": "remote", "label": "Work from home" },
                  { "value": "both", "label": "Both (Site & Home)" } ]
  ```
- **Job detail:** `work_mode_label` on every job, e.g. "Both (Site & Home) ·
  Interview on phone / video".

The website's job form and job pages show the same three texts.

## Test it

Post Job → the work location question shows the three options above. Pick
"Both (Site & Home)" and post: the job detail shows "Both (Site & Home)".
