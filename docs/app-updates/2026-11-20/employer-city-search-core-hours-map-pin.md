# Employer app: search in the city list, core hours inside the day, the map pin

Asked on 2026-11-20 about the website's New Job Post. The website now does all
three. The app's job form has the same spots.

## 1. City: a search box, not a long list

A state's list from `GET /reference/cities?state=…` runs long: Tamil Nadu has
1,129 towns, Uttar Pradesh 662. Nobody scrolls to Kanpur Nagar.

- Make City a search box over the state's list. As the employer types, show
  the names that start with the text first, then names with a word that
  starts with it ("nagar" finds Kanpur Nagar), then any that hold it, each
  in A–Z order. Put the typed part in bold.
- Only a city from the list can be picked. If the employer leaves text that is
  not a city, go back to the city picked before.
- When nothing matches, show "No city called “‹text›” in this state".
- Do the same on the company profile.

## 2. Core hours must fit inside a day's working hours

A flexible shift sends `work_hours` + `work_hours_period` (`day` / `week`) and
can add `core_start` / `core_end`. The server has checked this since
2026-11-18. Nothing on the server changed today.

- The core window can't be longer than the hours of one day. A weekly total
  counts as `work_hours / 6` a day. An end before the start runs past
  midnight (10 PM – 2 AM is 4 hrs).
- If the core window is too long, the server answers `422` on `errors.core_end`:
  "Core hours (5 hrs) cannot be more than the working hours in a day (4 hrs)."
- If core times come with no hours, it answers `422` on `errors.work_hours`.
- In the app, show the message under the core times as soon as both are
  picked, and don't let Next go on. Example: 4 hours / day with 9:00 AM –
  2:00 PM is 5 hrs, so it is refused. 6 hours / day is fine.

## 3. Map pin

Nothing to change if the app saves an address without coordinates. The
server places the pin. Since today it tries three things in order:

1. the address as typed;
2. the address's place names, without house numbers ("B 211 Barra 8" →
   "Barra");
3. the city's centre, from the reference list.

Before, "Kanpur Nagar" and any address with a house number got no pin, so the
job had no distance and "nearby only" reached everyone.

If the app places the pin itself by asking OpenStreetMap from the phone, the
same names fail there. The website asks its own server (`GET /map-pin`, web
only). Ask if the app needs the same thing on the API.

## Texts

| Where | English | Hindi |
|---|---|---|
| City box, open | Type a city name | शहर का नाम लिखें |
| City box, no match | No city called “‹text›” in this state | इस राज्य में “‹text›” नाम का कोई शहर नहीं |
| Core times too long | Core hours ({core} hrs) can’t be more than the working hours in a day ({hours} hrs). | ज़रूरी समय ({core} घंटे) दिन के कुल काम के घंटों ({hours} घंटे) से ज़्यादा नहीं हो सकता। |
| Core times, no hours | Enter the total working hours first. | पहले कुल काम के घंटे भरें। |

## Test it

Employer 9000000001 / OTP 1234, on a plan that allows posting:

- State Uttar Pradesh, City: type "kanpur". Kanpur, Kanpur Cantonment, Kanpur
  Dehat and Kanpur Nagar come up. Pick Kanpur Nagar.
- Flexible shift, 4 hours / day, core 9:00 AM – 2:00 PM. The error shows and
  Next stays. Make it 6 hours / day and the error goes.
- Save a draft with address "B 12 Barra 2 Kanpur Nagar" and no coordinates.
  The job comes back with a pin in Kanpur.
