# Employer app, 26 Dec 2026: "invoice ready" notification

New server notification. Until now an employer who signs in by phone and has no
email was never told that their invoice was ready. Now every payment (plan,
renewal, AI call credits) sends one, on the web bell and as a push.

## Server

`GET /api/v1/notifications` gets a new row type, and the push carries the same
type in its data:

```json
{
  "type": "invoice.ready",
  "invoice_id": 41,
  "title": "Payment received, invoice ready",
  "message": "We received ₹588.82 for Pro. Invoice KRG/2026-27/0041 is in your order history.",
  "url": "/invoices/41"
}
```

In the push data every value is a string (`"invoice_id": "41"`).

## App

- `lib/core/push/push_router.dart` does not know the type yet: the row shows its
  title and text, but tapping it opens nothing. Map `invoice.ready` to
  `OrderHistoryScreen`.
- No other change. Older builds keep working.
