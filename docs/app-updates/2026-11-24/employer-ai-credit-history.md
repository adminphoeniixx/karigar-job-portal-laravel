# Employer app: AI credit history (how much was added, how much was spent)

**Date:** 2026-11-24 · **App:** employer · **Server change:** none — the APIs below are live since 16 Oct

The app shows the AI credit balance but not **where the credits came from and
where they went**. Every credit added (recharge, bonus, plan credits) and every
credit taken (each AI call) is already one line in the ledger on the server.
The app only needs to show it.

Background and every line type explained in detail:
[2026-11-05/employer-ai-credit-ledger.md](../2026-11-05/employer-ai-credit-ledger.md).

## Where to put it

On the Plans screen's new **AI calls** tab
([employer-ai-call-packs-on-plans-screen.md](employer-ai-call-packs-on-plans-screen.md)),
under the packs, and on the AI Credits screen if the app has one:

```
┌──────────────────────────────────────────┐
│ AI call credits                          │
│ 196 credits  ≈ 196 min of calls          │
│ Added 200   ·   Spent 4   ·   2 calls    │
│ ₹2,357.64 paid for recharges             │
├──────────────────────────────────────────┤
│ [ Starter ₹588 ] [ Growth ₹1,178 ] …     │  ← packs (already on the tab)
├──────────────────────────────────────────┤
│ Credit history                           │
│  ( All )  ( Added )  ( Spent )           │
│                                          │
│ 📞 AI call                         − 3   │
│ Test Worker · Tailor for boutique ·      │
│ 2 min 14 s                               │
│ 22 Oct 2026, 10:19 AM      Balance 196   │
│ ──────────────────────────────────────── │
│ 🎁 Bonus                          + 10   │
│ Bonus with the Growth pack               │
│ 17 Oct 2026, 9:47 AM       Balance 200   │
│ ──────────────────────────────────────── │
│ 💳 Recharge                       + 90   │
│ Recharge — Growth pack                   │
│ Paid ₹1,178.82 · Invoice KRG/26-27/00005 │
│ 17 Oct 2026, 9:47 AM       Balance 190   │
└──────────────────────────────────────────┘
```

Green **+** for added, red **−** for spent.

## 1. Totals card: `GET /employer/ai-credits`

```json
{
  "credits": { "enabled": true, "balance": 196, "held": 0, "available": 196, "minutes": 196, "per_minute": 1, "low": false },
  "totals": { "added": 200, "spent": 4, "calls": 2, "recharged_amount": 2357.64 },
  "packs": [ … ],
  "rules": [ … ],
  "can_buy": true
}
```

| Field | Show as |
|---|---|
| `totals.added` | "Added 200": every credit ever added (recharges, bonuses, plan credits, welcome, admin) |
| `totals.spent` | "Spent 4": every credit ever taken, as a positive number |
| `totals.calls` | "2 calls": AI calls that were charged |
| `totals.recharged_amount` | "₹2,357.64 paid for recharges" (incl. GST). Hide when 0 |
| `credits.balance` | Big number on the card |
| `credits.held` | When > 0: "`held` credits held by calls going on now" |
| `credits.enabled: false` | Show "AI calls are free right now" and hide totals + history |

## 2. History list: `GET /employer/ai-credits/ledger`

Query: `filter=all|added|spent` (one per tab), `page=1`, `per_page=20` (5–50).
Newest first. Load the next page when the list scrolls to the end
(`meta.current_page < meta.last_page`).

```json
{
  "data": [
    {
      "id": 9,
      "type": "call",
      "type_label": "AI call",
      "direction": "debit",
      "credits": -3,
      "balance_after": 196,
      "description": "AI call — Test Worker (Test) · QA TEST - Tailor for boutique (delete me) · 2 min 14 s",
      "seconds": 134,
      "screening_call_id": 84,
      "amount_paid": null,
      "invoice": null,
      "created_at": "2026-10-22T04:49:40+00:00",
      "created_label": "22 Oct 2026, 10:19 AM"
    },
    {
      "id": 3,
      "type": "recharge",
      "type_label": "Recharge",
      "direction": "credit",
      "credits": 90,
      "balance_after": 190,
      "description": "Recharge — Growth pack",
      "seconds": null,
      "screening_call_id": null,
      "amount_paid": 1178.82,
      "invoice": {
        "id": 9, "number": "KRG/26-27/00005",
        "url": "https://superkarigar.com/api/v1/employer/invoices/9",
        "pdf_url": "https://superkarigar.com/api/v1/employer/invoices/9/pdf",
        "web_url": "https://superkarigar.com/invoices/9",
        "web_pdf_url": "https://superkarigar.com/invoices/9/pdf"
      },
      "created_at": "2026-10-17T04:17:50+00:00",
      "created_label": "17 Oct 2026, 9:47 AM"
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 4 },
  "balance": 196
}
```

### Each row

| Field | Show as |
|---|---|
| `direction` | `credit` = green **+** (added), `debit` = red **−** (spent) |
| `credits` | Signed number: `+90`, `−3` |
| `type_label` | Row title / chip ("AI call", "Recharge", "Bonus", …). Use `type` only to pick the icon |
| `description` | Second line, as it comes. For a call it is karigar · job · talk time |
| `created_label` | Date and time, already in IST. Don't format `created_at` yourself (it is UTC) |
| `balance_after` | "Balance 196", the balance right after this line |
| `amount_paid` | Recharge rows only: "Paid ₹1,178.82" |
| `invoice` | Recharge rows only: "Invoice KRG/26-27/00005", tap opens `invoice.pdf_url` (send the token) or `invoice.url` (JSON) |
| `screening_call_id` | Call rows only: tap opens the call (`GET /employer/screening-calls/{id}`: conversation, recording) |

### Types (icon by `type`)

| `type` | `direction` | When |
|---|---|---|
| `recharge` | credit | Employer paid for a pack |
| `bonus` | credit | Extra credits with a pack, or credits included with a plan payment |
| `welcome` | credit | One-time free credits (only if the admin set some) |
| `admin_credit` | credit | Added by Super Karigar by hand (e.g. a refund) |
| `refund` | credit | Not written today; handle it anyway |
| `call` | debit | An AI call where the karigar talked: per started minute |
| `admin_debit` | debit | Taken by Super Karigar by hand |

**Unknown `type`:** still show the row with `type_label` and `direction` and a
default icon. Don't hide it, or the balance won't add up.

### Tabs

| Tab | Request | Empty text |
|---|---|---|
| All | `filter=all` | "No credit activity yet" |
| Added | `filter=added` | "No credits added yet" |
| Spent | `filter=spent` | "No AI calls charged yet" |

Pull to refresh reloads page 1 and uses `balance` from the same response.

## 3. Credits on each call

AI Interviews list and View conversation already get `credits_charged` on every
call. Show it next to the duration: "2 min 14 s · 3 credits". `null` = free
(not picked up, busy, failed): show nothing.

## Things that look wrong but aren't

- **Calls that weren't picked up don't appear.** They are free, so no line.
- **Balance went down by 3 though 6 were "held".** A call holds 6 credits while
  it is on the line, then the hold goes and only the real talk time is charged.
  Holds are never history lines.
- **Plan credits have no invoice on their line.** They came with a plan
  payment; that invoice is in Plans → invoices.

## Checklist

1. Totals card: balance, Added, Spent, calls, ₹ paid (from `GET /employer/ai-credits`).
2. Credit history with All / Added / Spent tabs and paging (`GET /employer/ai-credits/ledger`).
3. Green + / red − by `direction`; `type_label`, `description`, `created_label`, "Balance `balance_after`".
4. Recharge row → "Paid ₹…" + invoice; call row → opens the call.
5. `credits_charged` next to call duration on AI Interviews / View conversation.
6. `credits.enabled: false` → "AI calls are free right now", no history.
7. Test on employer **9000000001** (OTP 1234): 4 lines (recharge +90, bonus +10, two calls −1 and −3), balance 196.
