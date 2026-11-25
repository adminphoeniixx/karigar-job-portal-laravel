# Employer app: AI call packs on the Plans screen

**Date:** 2026-11-24 · **App:** employer

AI call credit packs never showed in the app. They now come in the same
`GET /employer/plans` answer as job and database plans, so the Plans screen can
show them as a third tab: **Job plans · Database plans · AI calls**.

## What's new in `GET /employer/plans`

```json
{
  "plans": [ … job and database plans, unchanged … ],
  "ai_credits": {
    "enabled": true, "balance": 50, "held": 0, "available": 50,
    "per_minute": 1, "minutes": 50, "min_for_job": 6,
    "can_enable_on_job": true, "low": false, "max_call_minutes": 5
  },
  "ai_call_packs": [
    {
      "id": 1, "type": "ai_calls", "name": "Starter",
      "price": 499, "gst_amount": 89.82, "price_with_gst": 588.82,
      "credits": 40, "bonus_credits": 0, "total_credits": 40,
      "minutes": 40, "popular": false
    }
  ],
  "ai_call_rules": ["1 credit = 1 minute of AI calling.", "…"],
  "can_buy_ai_credits": true
}
```

| Field | Meaning |
|---|---|
| `ai_call_packs` | Packs on sale, in the admin's order. `[]` while AI call credits are switched off (AI calls are free then: hide the tab). |
| `ai_call_packs[].type` | Always `ai_calls`, so one card widget can branch on `job` / `database` / `ai_calls`. |
| `ai_call_packs[].price_with_gst` | What the employer pays. Show `total_credits` and "≈ `minutes` min of calls". |
| `ai_call_packs[].popular` | Show a "Most popular" badge. |
| `ai_credits` | Current balance card (same as `GET /employer/ai-credits` → `credits`). `null` while switched off. |
| `ai_call_rules` | The "how credits work" lines to show under the packs. |
| `can_buy_ai_credits` | `false` for team members (only the owner recharges) or when payments are off: show the Buy button disabled. |

## Buying a pack — NOT the plan subscribe endpoint

A pack is a one-time recharge, not a subscription, and its `id` is from a
different table. Never send it to `/employer/plans/{id}/subscribe`.

1. `POST /employer/ai-credits/packs/{id}/checkout` (body `{ "email": "…" }` when
   `billing_email` is null) → `razorpay_order_id`, `razorpay_key`, `amount_paise`.
2. Open Razorpay checkout with the **order id** (not a subscription id).
3. `POST /employer/ai-credits/callback` with `razorpay_payment_id`,
   `razorpay_order_id`, `razorpay_signature` → new `credits.balance`.
4. Reload `GET /employer/plans`.

Same endpoints as the existing AI credits screen
([2026-10-16](../2026-10-16/employer-ai-call-credits.md)); nothing about them changed.
