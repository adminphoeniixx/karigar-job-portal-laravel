# Employer app: a business may have to be verified before it opens karigar numbers (28 Dec 2026)

An admin can now ask for this in Admin → Settings → "Employers must be verified to open karigar numbers".
It is **off**: until it is turned on nothing changes, a plan is enough.

**Server (works for every app build)**
- While it is on, `POST /employer/workers/{worker}/unlock` answers `422` for a business that is not verified:
  `{ "message": "Verify your business (PAN / GST) to open karigar numbers.", "code": "verification_required" }`
  (another message while the KYC is under review or was turned down). No unlock is spent.
- `POST /employer/plans/{plan}/subscribe` answers the same for a **database** plan, before any payment starts, so nobody
  pays for numbers that would stay closed. Job plans are sold as before.
- Numbers already opened, and karigars who applied to the employer's jobs, stay visible.

**App (done in the employer app)**
- `verification_required` on an unlock or on buying a plan shows the message with **Verify business**, which opens the KYC page. The same
  box is used when a job cannot be posted for that reason. Older builds show the message at the bottom of the screen.

## Also in this build of the employer app
- **Find** and **Rejected** can be pulled down to refresh, like every other list. A karigar who joined since the app was
  opened did not show up before.
- The time and battery are dark on light pages; they were white on the cream sign-in page.
- **Wrong place on the map (important):** a shop without a saved pin was shown in Chennai on Edit Business Profile, and
  **Save** stored that as its place (`latitude` / `longitude` in `PUT /employer/profile`), so its jobs looked far away to
  karigars nearby. The app now sends a pin only when there is one: the saved one, one found from the address or town, or
  one tapped on the map. Picking another town drops the old pin. No live employer had been hit (checked 28 Dec).
- "Usually hiring for" is hidden while nothing is picked, and the names on Edit Business Profile carry a `*`.
