# Employer app: "Matching skills" filter in the Karigar Database (3 Dec 2026)

## Server

`GET /api/v1/employer/workers` takes one more filter and returns its choices.

| Param | Values | What it does |
|---|---|---|
| `match_job` | `all` or a job id | Only karigars whose craft (`skills`) is the craft of that live job (`all` = the crafts of every live job), plus karigars who applied to another employer's job of that craft. A job id is also where distances are measured from (`origin`), unless `job_id` is sent too. Any other value → 422. |

The response has a new key:

```json
"match_jobs": [
  { "id": 188, "title": "Blouse Tailor", "category": "Tailoring" },
  { "id": 187, "title": "Embroidery Machine Operator", "category": "Kadhai / Embroidery" }
]
```

These are the employer's live jobs that have a craft, newest first. It is empty when the employer has no live job.

A karigar profile lists crafts only (Tailoring, Crochet…), not job sub-skills (Cutting, Stitching), so "matching skills" means the same craft.

## App (done in karigar-flutter-employer)

- **Filter sheet:** a "Matching skills" picker under Trade / Category. It offers Any, "Skills of all my live jobs", and one row per live job ("Blouse Tailor · Tailoring"). There is a hint when the employer has no live job. Reset clears it.
- **Distance:** with a job picked, the app no longer sends the business latitude/longitude, so "Nearest" and "Within N km" measure from that job.
- **Manage Job header:** the craft chip is hidden when a job has no craft. It used to draw an empty chip that looked like a blank circle (live job 183 "Driver" has no category). The status pill now sits beside the title.
- **Strings:** new text in Hindi and Hinglish.

## Web panel (same as the app)

The web Karigar Database (`/employer/workers`) has the same **Matching skills** dropdown: Any, "Skills of all my live jobs", or one live job. It takes the same `match_job` value, and a picked job is where distances are measured from. The app API and the web share `App\Support\MatchingSkills`, so both give the same list.

## Admin (web)

In Admin → Users, the employer "Bonus" box now reads "Extra database contacts (not AI credits)", with an "Add AI credits →" link. The save message also says what changed. A tester had typed 600 there expecting AI credits, which showed as 620 Karigar Database contacts.
