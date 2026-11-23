# Employer app: New Job Post redone (Work & pay, Karigar profile, Shift & interview, Preview & publish)

Asked on 2026-11-22. The 4-step job post from 2026-11-19 looked too much like
WorkIndia, so it gets names and a layout of its own, and these changes:

1. **No "Job basics"**: the steps are now **Work & pay · Karigar profile ·
   Shift & interview · Preview & publish**. Most labels were reworded too (all
   below).
2. **No job type** (Full time / Part time): the field is gone.
3. **Bonus / incentive sits with the pay**: a switch inside the Pay card, right
   under the monthly pay. On job pages it shows under the pay too.
4. **The job title is the first field.**
5. **The contact person's designation is required on a job that takes calls**
   (Call me directly / Both). On an "Apply in the app" job it is optional.
6. **English is Basic / Good / Fluent** ("No English needed" is gone).
7. **No minimum education**: the field is gone.
8. **"Get karigars from"**: **Nearby** now takes a range in km (slider, 1–50);
   **From a city** needs a city picked, from any state.
9. **Languages and "Must have"** are tags, and the employer can add their own.
10. **No "How will you take the interview?"**: the interview follows where
    the work is.

The design to copy is the mockup: `app-mockup/employer-app.html`, opened at
`#post1` (empty form) or `#post2`, `#post3`, `#post4` (a filled-in demo job).
The website's job form is the same.

The save is still `POST /employer/jobs` / `PATCH /employer/jobs/{job}`, and the
choices still come from `GET /employer/jobs/form-options`. What changed in the
API is listed under **API changes** at the end.

---

## The screen

```
 ←  Post a Job                                   1/4
 ▬▬▬▬▬▬▬▬▬▬▬  ▬▬▬▬▬▬▬▬▬▬▬  ▬▬▬▬▬▬▬▬▬▬▬  ▬▬▬▬▬▬▬▬▬▬▬
 Work & pay   Karigar      Shift &      Preview &
              profile      interview    publish
 ──────────────────────────────────────────────────
   (the step's cards)
 ──────────────────────────────────────────────────
 [ Save draft ]                    [ Next ]  /  [ Post job ]
```

- **Top bar**: back arrow, "Post a Job" ("Edit Job" when editing), and the
  step counter "1/4".
- **Step bar**: four segments with the step names. The current one is filled
  in brand colour, the ones already passed are lighter, the ones not reached
  yet are grey and cannot be tapped. On an edit every step can be tapped.
- **Back arrow**: goes to the previous step; on step 1 it leaves the form.
- **Footer**: **Save draft** on every step; **Next** on steps 1–3;
  **Post job** on step 4. Editing a job that has been live: **Save changes**
  instead of Save draft / Post job.
- **Next** checks the step's fields. If any fail: a red banner at the top,
  "Fill in the fields marked in red to go on.", the step stays, and each field
  shows its message under it in red (the box turns red too).
- **Save draft** needs only the title (`status: "draft"`).
- A star (*) after a label = required.

---

## Step 1 · Work & pay

### Unfinished job (top, only when one is kept on the phone)

Card: ↺ **Finish your saved job “{title}”?** · second line "₹12,000 – ₹18,000 ·
Jaipur · 3 karigars" (pay, city, openings) · buttons **Continue it** and
**Start fresh**. Same rules as before: keep the new job's fields on the phone
from the 2nd letter of the title, forget them once posted / saved as a draft /
after 7 days / on Start fresh.

Under it, right-aligned small text: "Need help? **Call {support phone}** ·
{hours}" (from the Help endpoint).

### Card 1 (no heading)

| Field | Body key | UI and rules |
|---|---|---|
| **Job title \*** | `title` | First field of the form. Search box with the job titles list (`job_profiles`) and "+ Add “{typed}”", as on 2026-11-19. Placeholder "e.g. Darzi, Zardozi Karigar". Hint "Pick from the list, or add your own title." Error: "Enter the job title." A job that has been live shows it read-only (`title_locked`). |
| **Craft / category \*** | `category` | Dropdown, first option "Select a craft", last option "Other (not in the list)" (→ `category: null`). Filled from the title; then the hint "✨ Filled from the title — change it if it is wrong." For Other: "Karigars find this job only by searching: feeds and alerts go by craft." Error: "Pick the craft, or “Other”." |
| **How many karigars do you need? \*** | `vacancies` | A − [ 1 ] + stepper, starts at 1, never below 1. Error: "Enter how many karigars you need." |

### Card 2: 📍 Where is the work?

| Field | Body key | UI and rules |
|---|---|---|
| **State \*** | `state` | Dropdown "Select state". Error "Pick the state." |
| **City \*** | `city` | City search over the state's list (as on 2026-11-20); disabled until a state is picked ("Pick state first"). Error "Pick the city." |
| **Address** | `address` | Placeholder "Shop / building, street, area". Hint "Where the karigar comes to work. The map pin follows it." |
| **Pin on the map** | `latitude`, `longitude` | Map with a draggable pin. The line under it: "Pick the state and city to place the pin, then drag it to the exact spot." → after a city: "The pin is on the centre of {city}. Drag it, or tap the map, to the exact spot." → after an address: "Pin placed from the address. Drag it if it is off." |

### Card 3: ₹ Pay

```
 ₹ Pay
 Monthly pay (₹)
 [ ₹ From ]   [ ₹ To ]
 The fixed amount the karigar gets every month.

 Bonus / incentive on top                    (switch)
 Per-piece rate, overtime, festival bonus…
 ┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄ (switch on)
 Up to (₹ a month) *        For
 [ ₹ 2000 ]                 [ e.g. Per-piece rate ]
 (Per-piece rate) (Overtime) (Performance bonus) (Festival bonus) (Commission)
```

| Field | Body key | Rules |
|---|---|---|
| Monthly pay (₹) From / To | `wage_min`, `wage_max` | Optional. Numbers only. To ≥ From, else "“To” can’t be less than “From”." `wage_type` is always `monthly`. |
| Bonus / incentive on top | — | A switch, off by default. On opens the two fields under a dashed line. Off sends `incentive_max: null`, `incentive_type: null`. |
| Up to (₹ a month) \* | `incentive_max` | Required when the switch is on: "Enter the most it comes to in a month." |
| For | `incentive_type` | Free text ≤100. Tapping a chip fills the box; the chip matching the box is highlighted. |

### Card 4: Note for karigars (optional)

| Field | Body key | Rules |
|---|---|---|
| Note for karigars (optional) | `other_requirements` | Textarea ≤500 with a "0/500" counter. Placeholder "e.g. Must know silk embroidery. Bring your own scissors." |

**Next** needs: title, craft (or Other), state, city, openings ≥ 1, To ≥ From,
and the bonus amount when the switch is on.

---

## Step 2 · Karigar profile

At the top, a green note:
- "✨ Filled in from {count} recent {category} jobs. Change anything that
  doesn’t fit." when `requirement_defaults[category].jobs > 0`,
- else "✨ Filled in with what most craft jobs ask. Change anything that
  doesn’t fit."

As before: on a **new** job, once the craft is picked, set each of
experience / who can apply / English / get karigars from that the employer
has not tapped yet to `requirement_defaults[category].values` (`""` = the
usual values). Never change them on an edit. Put a small green tag on the
chip that matches the default: **Popular** when its field is in `from_jobs`,
else **Usual**.

### Card 1 (no heading)

| Field | Body key | Choices | Notes |
|---|---|---|---|
| **Experience** | `experience_min`, `experience_max` | **Anyone** (both `null`) · **Freshers** (`0` and `0`) · **Experienced** (min ≥ 1, max optional) | Experienced opens "Min years \*" and "Max years" side by side. Errors: "Enter the minimum years." · "Max years can’t be less than min years." |
| **Who can apply** | `gender` | **Men & women** (`both`) · **Men** (`male`) · **Women** (`female`) | |
| **English** | `english` | **Basic** (`basic`) · **Good** (`good`) · **Fluent** (`fluent`) | Hint under it: "Most craft jobs need only Basic." The usual default is Basic. |

(No "Minimum education" any more.)

### Card 2: ◎ Get karigars from

Two option cards (radio):

| Card | Value | Line under it |
|---|---|---|
| **Nearby** | `reach: "nearby"` | Karigars living close to the work. You set the range. |
| **From a city** | `reach: "city"` | Karigars living in the city you pick. |

**Nearby** opens, under a dashed line:

```
 Range                                   within 10 km
 ●━━━━━━━━○────────────────────────────────
 1 km                 25 km                 50 km
 (5 km) (10 km) (20 km) (30 km)
 Karigars living within 10 km of the job pin see this job and get its alert.
```

| Field | Body key | Rules |
|---|---|---|
| Range slider | `reach_km` | 1–50 km, step 1, starts at 10 (`details.nearby_km`). The big number on the right follows the slider. The chips set it in one tap (`details.reach_km_quick`); the chip matching the slider is highlighted. The hint repeats the number. |

**From a city** opens, under a dashed line:

```
 Which city? *
 [ Type a city name              ]
 (Same as the job: Jaipur)
 Karigars living anywhere in this city see the job and get its alert.
```

| Field | Body key | Rules |
|---|---|---|
| Which city? \* | `reach_city`, `reach_state` | **Required.** One search box over the cities of **every** state: as the employer types (wait ~200 ms after the last key), call `GET /reference/cities/search?q={text}` (new, public, see API changes) and list what comes back, up to 8, each with its state on the right ("Kanpur · Uttar Pradesh", "Kanpur · West Bengal"). While it loads: "Searching…". Only a city from the list can be picked; text that is not one goes back to the city picked before. Send both the city and its state. Error: "Pick the city the karigars should come from." No match: "No city called “{text}”". |
| Same as the job: {city} | — | A chip under the box (shown once step 1 has a city). Tapping it picks the job's own city and state. Highlighted while the picked city is the job's. |

Then, in the same card:

| Field | Body key | Choices |
|---|---|---|
| **Karigars from other cities who will move to {city}?** ({city} = the job's city) | `relocation_allowed` | **Yes, allow** (`true`) · **No, local only** (`false`, default) |

### Card 3: ✨ Skills

| Field | Body key | Rules |
|---|---|---|
| Skills | `skills` | Tags: the craft's skills (`category_skills[category]`) as chips, picked ones ticked ✓ and filled; then any the employer added. A box "Add a skill" + **Add** button (Enter adds too). Unticking an added skill removes it. When the title fills the craft, the first 3 skills `suggest-category` returns are ticked, as before. Hint: "Tap the skills the karigar must know, or add your own." (no craft yet: "Pick the craft on step 1 to see its skills, or add your own."). ≤30 skills, each ≤50. |

### Card 4: ⚙ More filters (optional)

Hint: "Add these only if they really matter — each one leaves some karigars out."

Three chips: **+ Age** · **+ Languages** · **+ Must have**. Tapping one opens
its section (the chip then shows ✓); the ✕ on a section closes it and clears
its values.

| Section | Body key | Rules |
|---|---|---|
| **Age** | `age_min`, `age_max` | "Min age" / "Max age", 18–70, max ≥ min. Hint "Never under 18." Errors: "Min age can’t be under 18." · "Max age can’t be less than min age." |
| **Languages they speak** | `languages` | Tags: `details.spoken_languages` (Hindi, English, Tamil, Telugu, Kannada, Malayalam, Marathi, Bengali, Gujarati, Punjabi, Odia, Urdu) **plus any the employer adds**: box "Add another language" + **Add**. Up to `details.max_languages` (15), each ≤30 characters. Send the names as shown. |
| **Must have** | `assets` | Tags: `details.assets` (Aadhaar card, PAN card, Bank account, Smartphone, Bike, Driving licence, Own tools, ITI / training certificate) **plus the employer's own**: box "Add your own, e.g. Sewing machine" + **Add**. Send a usual item by its **value** (`aadhaar`, `pan`, …) and an added one as typed ("Sewing machine"). Up to `details.max_assets` (15), each ≤40 characters. |

Typing a usual option into an "add" box picks that option instead of adding a
copy ("hindi" → Hindi, "Aadhaar card" → `aadhaar`); the server does the same.

**Next** needs: the minimum years when Experienced is picked (max ≥ min), a
range of 1–50 for Nearby, a city for From a city, and min age ≥ 18 / max ≥ min.

---

## Step 3 · Shift & interview

### Card 1: 🕘 Working hours

| Field | Body key | Rules |
|---|---|---|
| **Shift** | `shift` | Chips: **Day** · **Night** · **Rotational** · **Flexible**. A new job starts on Day. |
| From / To (Day, Night) | `shift_start`, `shift_end` | Two time boxes. Day starts at 09:00–18:00, Night at 21:00–06:00 (`shift_defaults`), unless the employer set their own. |
| Rotational | `shift_timings[]` | "Shift 1", "Shift 2"… rows of From / To, "+ Add another shift" (max 6), "Remove" on each row when there are 2+. |
| Flexible | `work_hours`, `work_hours_period`, `core_start`, `core_end` | "Working hours" number + "hours / day" or "hours / week"; ☐ "Add core hours (when they must be there)" opens Core from / Core to. The core window must fit in a day: "Core hours (5 hrs) can’t be more than the working hours in a day (4 hrs)." |
| **Working days** | `work_days` | Seven toggles Mon … Sun, a new job starts Mon–Sat. Hint "Give the real timings and days, or karigars may not join." |

### Card 2: 🏠 Where will the karigar work?

Three option cards, unchanged values and labels (2026-11-20):

| Card | `work_mode` | Line under it |
|---|---|---|
| At workplace / Site | `on_site` | Comes to your workshop or site |
| Work from home | `remote` | Works from their own home |
| Both (Site & Home) | `both` | Either: the karigar chooses |

### Card 3: 📅 Interview

| Field | Body key | Rules |
|---|---|---|
| **Interview days** | `interview_days` | Seven toggles, a new job starts Mon–Sat. |
| From / To | `interview_start`, `interview_end` | Time boxes, a new job starts 11:00–16:00. Both or neither: "Give both times, or neither." End after start: "The end time must be after the start." |
| ☑ The interview is at the work address | — | Ticked by default. Hidden for **Work from home** (that interview is on a phone or video call). |
| Interview address | `interview_address` | Shown when unticked. ≤255. Placeholder "Office / shop address, with a landmark". Ticked → send `null`. |

**"How will you take the interview?" is gone.** Do not show it, and do not
send `interview_mode`: the server sets it from `work_mode` (At workplace →
in person, Work from home → phone / video, Both → the karigar chooses on the
AI call).

### Card 4: 🎁 Perks

| Field | Body key | Rules |
|---|---|---|
| Perks | `perks` | Tags: `perks` from form-options (the usual ones plus this employer's own from earlier jobs) and any added here: box "Add your own, e.g. ESI" + **Add**. ≤15, each ≤40. |

### Card 5: 👛 Does the karigar pay anything?

| Card | Body | Line under it |
|---|---|---|
| **No — free to join** (default) | `requires_worker_fee: false` | The job shows a “No fee” badge. Karigars trust these more. |
| **Yes — the karigar pays a fee** | `requires_worker_fee: true` | e.g. a security deposit or uniform charge. The amount shows on the job. |

Yes opens, under a dashed line:

| Field | Body key | Rules |
|---|---|---|
| Fee amount (₹) \* | `worker_fee_amount` | Required: "Enter the fee amount." |
| What is it for? | `worker_fee_purpose` | Chips from `details.worker_fee_purposes` (Uniform / T-shirt / bag, Tools / kit, Security deposit, Training fee, Exam fee, Documentation, Other). Tap again to unpick. Optional. |

### Card 6: Job description \*

| Field | Body key | Rules |
|---|---|---|
| Job description \* | `description` | Textarea ≤5000. Top right: **English / हिंदी** toggle. Under the box: **✨ Write with AI** (the suggest-description endpoint, `language: en` or `hi`): "Reading your job and writing a description…", then "Tap a draft to use it, then change what you like." and the drafts as tappable cards. Error "Write a short description, or tap “Write with AI”." |

**Next** needs: a description, both interview times or neither (end after
start), the fee amount when a fee is charged, and a core window that fits.

---

## Step 4 · Preview & publish

Small text at the top: "This is how karigars will see your job. Tap **Edit**
to change a part."

### The job card (the title on top)

```
 Darzi                                         [Urgent]
 BuildRight Constructions · Jaipur, Rajasthan
 (Tailoring)
 ₹12,000 – ₹18,000 a month
 (+ Bonus up to ₹2,000 a month · Per-piece rate)
 👥 3 openings   🕘 Day shift · 9:30 AM – 6:30 PM   📅 Mon–Sat
```

- Title: big, first line. **Urgent** tag on the right when "Urgent — within
  1–2 weeks" is picked below.
- Second line: the business name · city, state.
- The craft as a chip ("Other" for no craft).
- Pay: "₹From – ₹To a month", or "Pay not shown".
- Bonus: a green pill under the pay, "+ Bonus up to ₹{amount} a month · {for}",
  only when the bonus switch is on.
- Openings, shift and hours, working days.

### Three blocks, each with ✎ Edit (opens that step)

| Block | Rows (a row with nothing to say is left out) |
|---|---|
| **Work & pay** | Craft · Openings · Address · Pay ("₹12,000 – ₹18,000 a month" / "Pay not shown") · Bonus / incentive · Note |
| **Karigar profile** | Experience ("Anyone" / "Freshers" / "2–8 yrs" / "2+ yrs") · Who can apply · English · Karigars from ("Within 10 km of the job" / "Anywhere in Kanpur") · Other cities ("Yes, if they move here" / "No, local only") · Skills · Age ("18–40 yrs") · Languages · Must have |
| **Shift & interview** | Shift · Working days · Work place · Interview ("Mon–Sat · 11:00 AM – 4:00 PM") · Interview at ("The work address" / the address; not for work from home) · Perks · Fee from karigar ("No — free to join" / "₹300 · Uniform / T-shirt / bag") · Description (first 180 characters…) |

### 👥 Karigars ready for this job

`GET /employer/jobs/matching-karigars` (see API changes): "**{count}**
karigars match, within {radius_km} km of the job." for Nearby, or "… in
{reach_city}." for From a city, then up to five cards (initials, "Vimla Y.",
"25 yrs exp" / "Fresher", the skill, distance and area), and under them "These
karigars get your job in their feed and alerts once it is live." `count: 0` →
"No karigars match yet. Try a bigger range, or ask for less." On a tablet this
card sits on the right; on a phone, under the job card.

### 📞 How should karigars reach you?

| Card | `contact_mode` | Line under it |
|---|---|---|
| **Apply in the app** | `apply` | Karigars apply here; you check them in Applicants. |
| **Call me directly** | `call` | Your number shows on the job. Karigars call you. |
| **Both** | `both` | Karigars can apply in the app or call you. |

### 👤 Contact person

| Field | Body key | Rules |
|---|---|---|
| Name (optional) | `contact_name` | ≤100. Placeholder "e.g. Ramesh Kumar". |
| **Designation \*** | `contact_designation` | **Required for Call me directly / Both** (label "Designation \*"); **optional for Apply in the app** (label "Designation (optional)"). ≤100. Placeholder "e.g. Supervisor". Chips under the box: **Owner · Manager · Supervisor · HR** (a tap fills the box). Error: "Enter the contact person’s designation, e.g. Owner or Supervisor." |
| **Number karigars will call \*** | `contact_phone` | Only for Call me directly / Both. A 10-digit mobile number: "Enter a 10-digit mobile number." Hint "This number shows on the job post." |

As before, karigars see the contact person and number only on a job that
takes calls (`call` / `both`).

### 🔥 When should they join?

| Card | `hiring_urgency` | Line under it |
|---|---|---|
| **Urgent — within 1–2 weeks** | `immediate` | Your job shows an “Urgent” tag. |
| **No rush** | `can_wait` | Finding the right karigar matters more. |

Optional: nothing picked → `null`.

### Job stays live till

| Field | Body key | Rules |
|---|---|---|
| Job stays live till | `expires_at` | Date, after today. Hint "You can close it earlier from My Jobs." A live job's edit also shows the status (Active / Closed) here. |

### 🤖 AI help

Unchanged: **AI shortlist** and **AI screening call** switches
(`ai_shortlist_enabled`, `ai_call_enabled`) with the credits line
"AI call credits: {balance} · Recharge".

### The warning at the end

Amber box: "Never ask a karigar for money that is not written on this job.
Jobs that do are taken down."

### Post job

Checks steps 1, 2, 3 and 4 in turn; the first that fails opens with the red
banner. Step 4 needs, for Call me directly / Both, the designation and the
number (nothing for Apply in the app). Then
`POST /employer/jobs` with `status: "active"`. A server `422` opens the step
that holds the first field in `errors` (the keys are the body keys above).

---

## The save body

```json
{
  "title": "Darzi",
  "category": "Tailoring",
  "vacancies": 3,
  "state": "Rajasthan", "city": "Jaipur", "address": "B-12, Sanganer Industrial Area",
  "latitude": 26.8505, "longitude": 75.7628,
  "wage_min": 12000, "wage_max": 18000, "wage_type": "monthly",
  "incentive_max": 2000, "incentive_type": "Per-piece rate",
  "other_requirements": "Must know blouse and kurti cutting. Bring your own scissors.",

  "experience_min": 2, "experience_max": 8,
  "gender": "both",
  "english": "basic",
  "reach": "nearby", "reach_km": 15,
  // or: "reach": "city", "reach_city": "Kanpur", "reach_state": "Uttar Pradesh",
  "relocation_allowed": false,
  "skills": ["Cutting", "Blouse stitching", "Kurti / suit stitching"],
  "age_min": 18, "age_max": 40,
  "languages": ["Hindi", "Marwari"],
  "assets": ["aadhaar", "Sewing machine"],

  "shift": "day", "shift_start": "09:30", "shift_end": "18:30",
  "work_days": ["mon","tue","wed","thu","fri","sat"],
  "work_mode": "on_site",
  "interview_days": ["mon","tue","wed","thu","fri","sat"],
  "interview_start": "11:00", "interview_end": "16:00",
  "interview_address": null,
  "perks": ["Food", "Weekly off"],
  "requires_worker_fee": false,
  "description": "We need 3 skilled tailors for blouse and kurti work…",

  "contact_mode": "apply",
  "contact_name": "Ramesh Kumar", "contact_designation": "Supervisor",
  "hiring_urgency": "immediate",
  "expires_at": "2026-12-07",
  "ai_shortlist_enabled": true, "ai_call_enabled": true,
  "status": "active"
}
```

Not in the body any more: `job_type`, `education`, `interview_mode`.

---

## API changes

### `POST /employer/jobs` · `PATCH /employer/jobs/{job}`

| Key | Change |
|---|---|
| `job_type` | **Removed.** Sent anyway, it is ignored. |
| `education` | **Removed.** Sent anyway, it is ignored. |
| `english` | `basic` / `good` / `fluent`. `none` is no longer listed; an older build that sends it gets `basic`. Anything else → `422`. |
| `reach_km` | **New.** With `reach: "nearby"`: 1–50 (`422` outside). Left out → the job's range on an edit, else 10. |
| `reach_city`, `reach_state` | **New.** With `reach: "city"`: the picked city and its state, each ≤100. Sending `reach_city` empty (or `null`) on a job going live → `422` "Pick the city the karigars should come from." A draft may leave it empty. Left out entirely (older build) → the job's own city and state, as "anywhere in the city" meant before. Spelling is matched to the city list ("jaipur" → Jaipur). |
| `reach` other fields | Switching reach clears the other one's fields (nearby → no city; city → no range). |
| `languages` | Any text, ≤30 characters each, up to 15. Repeats dropped in any case; a usual language is stored as the list spells it. |
| `assets` | Usual items by value (`aadhaar`…), the employer's own as typed, ≤40 characters each, up to 15. "Aadhaar card" (the name) is stored as `aadhaar`. |
| `interview_mode` | **Do not send.** Set from `work_mode`: `on_site` → `on_site`, `remote` → `remote`, `both` → `both`. An older build that sends it keeps its answer; an edit that sends neither `work_mode` nor `interview_mode` keeps the job's. |
| `contact_designation` | **Required on a job that takes calls**: `contact_mode` `call` or `both` with `status` `active` (posting, or saving a live job) and no designation → `422`, `errors.contact_designation`: "Enter the contact person’s designation, e.g. Owner or Supervisor." The same for the app and the website. Optional for `apply`. Drafts never need it. (Older builds already show the field on call jobs, so their employers can fill it in.) |
| `contact_name`, `contact_designation` | Trimmed; empty → `null`. |

The safety check now also reads the employer's own languages and must-have
items, and the contact person: "Registration fee ₹2000" typed as a must-have
item holds the job, like in the description.

### Job responses (`EmployerJobResource`, also `JobDetailResource` for karigars)

| Key | Change |
|---|---|
| `job_type`, `job_type_label` | **Removed.** |
| `education`, `education_label` | **Removed.** |
| `english` / `english_label` | `basic` / `good` / `fluent`; labels "Basic", "Good", "Fluent". An old job saved with `none` comes back as `basic`. |
| `reach_km` | **New.** The range for a nearby job (10 for one saved without it), else `null`. |
| `reach_city`, `reach_state` | **New.** The city (and state) of a city job, else `null`. A city job from before has the job's own city here. |
| `reach_label` | "Karigars within 15 km" / "Karigars from anywhere in Kanpur". |
| `assets` / `asset_labels` | `asset_labels` gives the name of a usual item and the employer's own item as written. |
| `interview_mode` | Still there, now following `work_mode`. |

### `GET /employer/jobs/form-options` → `details`

```json
"details": {
  "english_levels": [ { "value": "basic", "label": "Basic" }, { "value": "good", "label": "Good" }, { "value": "fluent", "label": "Fluent" } ],
  "reach": [ { "value": "nearby", "label": "Nearby" }, { "value": "city", "label": "From a city" } ],
  "worker_fee_purposes": [ ... ], "assets": [ ... ], "weekdays": [ ... ], "hiring_urgencies": [ ... ],
  "spoken_languages": ["Hindi", "English", ...],
  "max_languages": 15, "max_assets": 15,
  "default_work_days": ["mon","tue","wed","thu","fri","sat"],
  "age_min": 18, "age_max": 70,
  "nearby_km": 10, "reach_km_min": 1, "reach_km_max": 50, "reach_km_quick": [5, 10, 20, 30]
}
```

- **Removed**: `job_types`, `education_levels`.
- `requirement_defaults[…].values` no longer has `education`; the usual
  `english` is `basic` (`"" → { experience_level: any, english: basic,
  gender: both, reach: city }`).
- `interview_modes` is still in form-options for older builds; this build
  does not use it.

### `GET /reference/cities/search?q=kanpur` (new, public)

The cities of every state matching the text, for the "Which city?" box.
`q` required, ≤50 characters (missing → `422`). Up to 8, best first: the exact
name, then names starting with the text, then a word starting with it, then
names holding it; bigger places first within each.

```json
{ "cities": [
    { "city": "Kanpur", "state": "Uttar Pradesh" },
    { "city": "Kanpur", "state": "West Bengal" },
    { "city": "Kanpur Cantonment", "state": "Uttar Pradesh" },
    { "city": "Kanpur Dehat", "state": "Uttar Pradesh" },
    { "city": "Kanpur Nagar", "state": "Uttar Pradesh" },
    { "city": "Tekanpur", "state": "Madhya Pradesh" } ] }
```

The same list the website's box uses, so both show the same cities in the
same order.

### `GET /employer/jobs/matching-karigars`

- Query: `reach_km` (with `reach=nearby`), `reach_city` + `reach_state` (with
  `reach=city`). `education` is no longer read.
- Response: `{ "count", "radius_km", "reach_city", "karigars" }`.
  - Nearby: `radius_km` = the range (10 when not sent), `reach_city: null`.
  - From a city with a city: `radius_km: null`, `reach_city: "Kanpur"`; the
    karigars counted live in that city (and state).
  - From a city with no city picked yet: `radius_km: 30`, `reach_city: null`
    (within 30 km of the pin, or the job's city).

---

## Who sees the job (for the employer's own understanding; no app change)

| Get karigars from | Feed | New-job alert |
|---|---|---|
| Nearby, 15 km | Karigars within 15 km of the pin (without a position: in the job's city) | The same karigars |
| From a city: Kanpur | Karigars whose city is Kanpur (and, when the job names its own city, also those within 30 km of the pin) | Karigars whose city is Kanpur |
| Either, with "Yes, allow" for other cities | Everyone (sorted by distance) | As the row above |

Search still finds every job.

---

## Texts

| Where | English | हिंदी | Hinglish |
|---|---|---|---|
| Steps | Work & pay · Karigar profile · Shift & interview · Preview & publish | काम और पगार · कारीगर प्रोफ़ाइल · शिफ़्ट और इंटरव्यू · देखें और पोस्ट करें | Kaam aur pagaar · Karigar profile · Shift aur interview · Dekhein aur post karein |
| Red banner | Fill in the fields marked in red to go on. | आगे बढ़ने के लिए लाल निशान वाली जगहें भरें। | Aage badhne ke liye laal nishaan wali jagah bharein. |
| Restore | Finish your saved job “{title}”? · Continue it · Start fresh | अपनी सेव की हुई जॉब “{title}” पूरी करें? · पूरी करें · नए सिरे से शुरू करें | Apni save ki hui job “{title}” poori karein? · Poori karein · Naye sire se shuru karein |
| Title | Job title · e.g. Darzi, Zardozi Karigar · Pick from the list, or add your own title. | जॉब टाइटल · जैसे दर्ज़ी, ज़रदोज़ी कारीगर | Job title · jaise Darzi, Zardozi Karigar |
| Craft | Craft / category · Select a craft · Other (not in the list) | कारीगरी / कैटेगरी · कारीगरी चुनें | Kaarigari / category · Kaarigari chunein |
| Openings | How many karigars do you need? | कितने कारीगर चाहिए? | Kitne karigar chahiye? |
| Place | Where is the work? · Address · Pin on the map | काम कहाँ है? · पता · मैप पर पिन | Kaam kahan hai? · Address · Map par pin |
| Pay | Pay · Monthly pay (₹) · From · To · The fixed amount the karigar gets every month. | पगार · हर महीने की पगार (₹) · से · तक · हर महीने कारीगर को मिलने वाली पक्की रकम। | Pagaar · Har mahine ki pagaar (₹) · Se · Tak · Har mahine karigar ko milne wali pakki rakam. |
| Bonus | Bonus / incentive on top · Per-piece rate, overtime, festival bonus… · Up to (₹ a month) · For | ऊपर से बोनस / इंसेंटिव · पीस रेट, ओवरटाइम, त्योहार बोनस… · ज़्यादा से ज़्यादा (₹ महीना) · किस बात का | Upar se bonus / incentive · Per-piece rate, overtime, tyohaar bonus… · Zyada se zyada (₹ mahina) · Kis baat ka |
| Note | Note for karigars (optional) | कारीगरों के लिए नोट (ज़रूरी नहीं) | Karigaron ke liye note (zaroori nahi) |
| Filled in | Filled in from {count} recent {category} jobs. Change anything that doesn’t fit. | हाल की {count} {category} जॉब्स से भरा गया। जो ठीक न लगे, बदल दें। | Haal ki {count} {category} jobs se bhara gaya. Jo theek na lage, badal dein. |
| Tags | Popular · Usual | लोकप्रिय · आम तौर पर | Popular · Aam taur par |
| Experience | Anyone · Freshers · Experienced · Min years · Max years | कोई भी · फ्रेशर · अनुभवी · कम से कम साल · ज़्यादा से ज़्यादा साल | Koi bhi · Fresher · Experienced · Kam se kam saal · Zyada se zyada saal |
| Who can apply | Men & women · Men · Women | पुरुष और महिलाएँ · पुरुष · महिलाएँ | Purush aur mahilaayein · Purush · Mahilaayein |
| English | Basic · Good · Fluent · Most craft jobs need only Basic. | बेसिक · अच्छी · फ़्लुएंट · ज़्यादातर कारीगरी जॉब्स में बेसिक काफ़ी है। | Basic · Achhi · Fluent · Zyadatar kaarigari jobs mein Basic kaafi hai. |
| Reach | Get karigars from · Nearby · From a city | कारीगर कहाँ से · आस-पास से · किसी शहर से | Karigar kahan se · Aas-paas se · Kisi shehar se |
| Range | Range · within {km} km · Karigars living within {km} km of the job pin see this job and get its alert. | दूरी · {km} km तक · {km} km के अंदर रहने वाले कारीगरों को यह जॉब दिखेगी और इसका अलर्ट मिलेगा। | Doori · {km} km tak · {km} km ke andar rehne wale karigaron ko ye job dikhegi aur alert milega. |
| City | Which city? · Type a city name · Same as the job: {city} · Karigars living anywhere in this city see the job and get its alert. | कौन सा शहर? · शहर का नाम लिखें · जॉब वाला शहर: {city} | Kaunsa shehar? · Shehar ka naam likhein · Job wala shehar: {city} |
| Relocation | Karigars from other cities who will move to {city}? · Yes, allow · No, local only | दूसरे शहर के कारीगर, जो {city} आ सकते हैं? · हाँ, आने दें · नहीं, सिर्फ़ यहीं के | Doosre shehar ke karigar, jo {city} aa sakte hain? · Haan, aane dein · Nahi, sirf yahin ke |
| Skills | Skills · Add a skill · Add | स्किल्स · स्किल जोड़ें · जोड़ें | Skills · Skill jodein · Jodein |
| More filters | More filters (optional) · + Age · + Languages · + Must have · Add another language · Add your own, e.g. Sewing machine | और फ़िल्टर · उम्र · भाषाएँ · ज़रूरी चीज़ें · और भाषा जोड़ें · अपनी चीज़ जोड़ें, जैसे सिलाई मशीन | Aur filter · Umar · Bhashaayein · Zaroori cheezein · Aur bhasha jodein · Apni cheez jodein, jaise silai machine |
| Hours | Working hours · Shift · Day · Night · Rotational · Flexible · Working days | काम के घंटे · शिफ़्ट · दिन · रात · बदलती · फ्लेक्सिबल · काम के दिन | Kaam ke ghante · Shift · Din · Raat · Badalti · Flexible |
| Interview | Interview · Interview days · From · To · The interview is at the work address | इंटरव्यू · इंटरव्यू के दिन · से · तक · इंटरव्यू काम की जगह पर है | Interview · Interview ke din · Se · Tak · Interview kaam ki jagah par hai |
| Fee | Does the karigar pay anything? · No — free to join · Yes — the karigar pays a fee · What is it for? | क्या कारीगर को कुछ देना होगा? · नहीं — फ्री में जुड़ें · हाँ — कारीगर फ़ीस देगा · किस बात की? | Kya karigar ko kuch dena hoga? · Nahi — free mein judein · Haan — karigar fees dega · Kis baat ki? |
| Description | Job description · Write with AI · Tap a draft to use it, then change what you like. | जॉब डिस्क्रिप्शन · AI से लिखवाएँ · कोई ड्राफ़्ट चुनें, फिर जो चाहें बदलें। | Job description · AI se likhwaayein · Koi draft chunein, phir jo chahein badlein. |
| Preview | This is how karigars will see your job. Tap Edit to change a part. · Edit | कारीगरों को आपकी जॉब ऐसी दिखेगी। कोई हिस्सा बदलना हो तो “बदलें” दबाएँ। · बदलें | Karigaron ko aapki job aisi dikhegi. Koi hissa badalna ho toh “Badlein” dabaayein. · Badlein |
| Matching | Karigars ready for this job · within {km} km of the job · in {city} · No karigars match yet. Try a bigger range, or ask for less. | इस जॉब के लिए तैयार कारीगर · जॉब से {km} km के अंदर · {city} में | Is job ke liye taiyaar karigar · Job se {km} km ke andar · {city} mein |
| Contact | How should karigars reach you? · Apply in the app · Call me directly · Both | कारीगर आप तक कैसे पहुँचें? · ऐप में अप्लाई · मुझे सीधे कॉल करें · दोनों | Karigar aap tak kaise pahunchein? · App mein apply · Mujhe seedha call karein · Dono |
| Contact person | Contact person · Name (optional) · Designation · Number karigars will call · This number shows on the job post. | संपर्क व्यक्ति · नाम (ज़रूरी नहीं) · पद (डेज़िग्नेशन) · कारीगर किस नंबर पर कॉल करें · यह नंबर जॉब पोस्ट पर दिखेगा। | Contact person · Naam (zaroori nahi) · Designation · Karigar kis number par call karein · Ye number job post par dikhega. |
| Designation error | Enter the contact person’s designation, e.g. Owner or Supervisor. | संपर्क व्यक्ति का पद लिखें, जैसे Owner या Supervisor। | Contact person ka designation likhein, jaise Owner ya Supervisor. |
| Urgency | When should they join? · Urgent — within 1–2 weeks · No rush | कारीगर कब से जॉइन करे? · अर्जेंट — 1–2 हफ़्ते में · कोई जल्दी नहीं | Karigar kab se join kare? · Urgent — 1–2 hafte mein · Koi jaldi nahi |
| Live till | Job stays live till · You can close it earlier from My Jobs. | जॉब कब तक लाइव रहे · My Jobs से पहले भी बंद कर सकते हैं। | Job kab tak live rahe · My Jobs se pehle bhi band kar sakte hain. |
| Footer | Save draft · Next · Post job | ड्राफ़्ट सेव करें · आगे · जॉब पोस्ट करें | Draft save karein · Aage · Naukri post karein |

The website's labels in all three languages are in `resources/js/lang/en.ts`,
`hi.ts` and `hinglish.ts` (`jobForm`, `jobDetail`).

---

## Test it

Employer 9000000001 / OTP 1234 (renew its plan first if it has lapsed).

1. New job, title "Darzi": the craft becomes Tailoring with the hint, and 3
   skills are ticked on step 2.
2. Press **Next** with the title empty: the red banner, "Enter the job title."
3. Turn the bonus on and press Next without an amount: "Enter the most it comes
   to in a month."
4. Step 2: Nearby → drag to 30 km; "Karigars ready for this job" on step 4 says
   "within 30 km". Switch to From a city, press Next without a city: "Pick the
   city the karigars should come from." Type "kanpur": Kanpur · Uttar Pradesh
   and Kanpur · West Bengal both show; pick one.
5. More filters → Languages: add "Marwari"; Must have: add "Sewing machine".
6. Step 4: pick **Call me directly**, leave the designation empty and press
   **Post job**: the red error under Designation, nothing is sent. Tap
   **Supervisor** and post. (With **Apply in the app** the designation shows
   "(optional)" and can stay empty.)
7. The saved job: `english` `basic`, `reach_city` "Kanpur", `reach_state`
   "Uttar Pradesh", `assets` `["aadhaar", "Sewing machine"]` (if Aadhaar was
   ticked), no `job_type` / `education`, `interview_mode` equal to `work_mode`.
