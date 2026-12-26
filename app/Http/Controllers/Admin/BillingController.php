<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\InvoiceDocument;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Billing (26 Dec 2026): every subscription, every payment (one invoice
 * each), the GST list by Indian financial year, and the GST register as CSV for
 * the accountant. Read-only: nothing here changes a payment or an invoice.
 */
class BillingController extends Controller
{
    public function subscriptions(Request $request): Response
    {
        $status = $this->enumValue($request->query('status'), SubscriptionStatus::class);
        $q = $this->search($request);

        $subscriptions = Subscription::query()
            ->with(['employer:id,name,phone,email', 'employer.employerProfile', 'plan:id,name'])
            ->withCount('invoices')
            ->withSum('invoices as paid_total', 'total_amount')
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($q, fn (Builder $query) => $query->whereHas('employer', fn (Builder $e) => $this->matchesEmployer($e, $q)))
            // Checkouts never paid have no start date; NULLS LAST keeps them off the first page.
            ->orderByRaw('starts_at DESC NULLS LAST')
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Subscription $s) => [
                'id' => $s->id,
                'employer' => $this->employer($s->employer),
                'plan' => $s->plan?->name ?? '—',
                'status' => $s->status->value,
                'started' => $this->stamp($s->starts_at),
                'ends' => $this->stamp($s->ends_at),
                // Renewals add invoices but leave the subscription's own total alone, so sum the invoices.
                'paid' => round((float) $s->paid_total, 2),
                'invoices' => (int) $s->invoices_count,
            ]);

        $counts = Subscription::query()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return Inertia::render('admin/Subscriptions', [
            'filters' => ['status' => $status, 'q' => $q],
            'statuses' => array_map(fn (SubscriptionStatus $case) => [
                'value' => $case->value,
                'label' => ucfirst($case->value),
                'count' => (int) ($counts[$case->value] ?? 0),
            ], SubscriptionStatus::cases()),
            'total' => (int) $counts->sum(),
            'subscriptions' => $subscriptions,
        ]);
    }

    public function transactions(Request $request): Response
    {
        $q = $this->search($request);
        $from = $this->day($request->query('from'));
        $to = $this->day($request->query('to'));

        $base = Invoice::query()
            ->when($from, fn (Builder $query) => $query->where('issued_at', '>=', $this->startOf($from)))
            ->when($to, fn (Builder $query) => $query->where('issued_at', '<=', $this->endOf($to)))
            ->when($q, fn (Builder $query) => $query->where(fn (Builder $w) => $w
                ->whereRaw('LOWER(number) LIKE ?', [$this->like($q)])
                ->orWhereRaw('LOWER(razorpay_payment_id) LIKE ?', [$this->like($q)])
                ->orWhereHas('employer', fn (Builder $e) => $this->matchesEmployer($e, $q))));

        $sums = (clone $base)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total_amount), 0) as paid, COALESCE(SUM(gst_amount), 0) as gst')
            ->first();

        $invoices = (clone $base)
            ->with(['employer:id,name,phone,email', 'employer.employerProfile'])
            ->latest('issued_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->number,
                'issued' => $this->stamp($i->issued_at),
                'employer' => $this->buyerOf($i),
                'plan' => $i->plan_name,
                'taxable' => (float) $i->subtotal_amount,
                'gst' => (float) $i->gst_amount,
                'total' => (float) $i->total_amount,
                'payment_id' => $i->razorpay_payment_id,
                'pdf' => route('admin.transactions.pdf', $i),
            ]);

        return Inertia::render('admin/Transactions', [
            'filters' => ['q' => $q, 'from' => $from, 'to' => $to],
            'totals' => [
                'count' => (int) ($sums->n ?? 0),
                'paid' => round((float) ($sums->paid ?? 0), 2),
                'gst' => round((float) ($sums->gst ?? 0), 2),
            ],
            'invoices' => $invoices,
        ]);
    }

    /**
     * One payment's invoice as a PDF, the same file the employer was emailed.
     */
    public function invoicePdf(Invoice $invoice): HttpResponse
    {
        $document = InvoiceDocument::for($invoice);

        return response($document->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$document->filename().'"',
        ]);
    }

    /**
     * The GST list for one financial year (1 April to 31 March, IST): a row per
     * month, with the taxable value and the GST split.
     */
    public function tax(Request $request): Response
    {
        $year = $this->financialYear($request->query('fy'));
        $rows = $this->monthlyRows($year);

        $totals = array_fill_keys(['invoices', 'taxable', 'cgst', 'sgst', 'igst', 'gst', 'total'], 0);

        foreach ($rows as $row) {
            foreach ($totals as $key => $_) {
                $totals[$key] += $row[$key];
            }
        }

        return Inertia::render('admin/Tax', [
            'year' => $year['label'],
            'years' => $this->recentYears(),
            'months' => array_values(array_map(fn (array $row) => [
                ...$row,
                'taxable' => round($row['taxable'], 2),
                'cgst' => round($row['cgst'], 2),
                'sgst' => round($row['sgst'], 2),
                'igst' => round($row['igst'], 2),
                'gst' => round($row['gst'], 2),
                'total' => round($row['total'], 2),
            ], $rows)),
            'totals' => array_map(fn ($value) => is_float($value) ? round($value, 2) : $value, $totals),
        ]);
    }

    /**
     * The GST register for the accountant: one line per invoice in the year.
     */
    public function exportTax(Request $request): StreamedResponse
    {
        $year = $this->financialYear($request->query('fy'));
        $zone = config('app.display_timezone');

        return response()->streamDownload(function () use ($year, $zone) {
            $out = fopen('php://output', 'w');

            // A byte-order mark makes Excel read the file as UTF-8, so Devanagari names stay readable.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Invoice number', 'Date (IST)', 'Buyer', 'Buyer GSTIN', 'Contact', 'Plan', 'Place of supply',
                'Taxable value', 'CGST', 'SGST', 'IGST', 'GST', 'Total paid', 'Razorpay payment id',
            ]);

            Invoice::query()
                ->whereBetween('issued_at', [$year['from'], $year['to']])
                ->with(['employer:id,name,phone,email', 'employer.employerProfile'])
                ->chunk(500, function ($invoices) use ($out, $zone) {
                    foreach ($invoices as $i) {
                        $buyer = $this->buyerOf($i);

                        // Missing splits stay blank rather than 0, so old invoices do not look like they had none.
                        fputcsv($out, array_map($this->cell(...), [
                            $i->number,
                            $i->issued_at->timezone($zone)->format('d-m-Y H:i'),
                            $buyer['name'],
                            $buyer['gstin'],
                            $buyer['contact'],
                            $i->plan_name,
                            $i->place_of_supply,
                            $i->subtotal_amount,
                            $i->cgst_amount,
                            $i->sgst_amount,
                            $i->igst_amount,
                            $i->gst_amount,
                            $i->total_amount,
                            $i->razorpay_payment_id,
                        ]));
                    }
                });

            fclose($out);
        }, 'gst-register-'.$year['label'].'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @param  class-string<\BackedEnum>  $enum
     */
    private function enumValue(mixed $value, string $enum): ?string
    {
        return is_string($value) && $enum::tryFrom($value) !== null ? $value : null;
    }

    private function search(Request $request): ?string
    {
        $term = $request->query('q');
        $term = is_string($term) ? trim($term) : '';

        return $term === '' ? null : $term;
    }

    /**
     * A "Y-m-d" date the admin picked, or null when blank or malformed.
     */
    private function day(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match)) {
            return null;
        }

        // Checked as a real calendar day, so 2026-13-45 is ignored instead of breaking the page.
        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? $value : null;
    }

    /**
     * The start and end of a picked Indian calendar day, as UTC instants.
     */
    private function startOf(string $day): Carbon
    {
        return Carbon::parse($day, config('app.display_timezone'))->startOfDay()->utc();
    }

    private function endOf(string $day): Carbon
    {
        return Carbon::parse($day, config('app.display_timezone'))->endOfDay()->utc();
    }

    /**
     * A case-insensitive "contains" pattern. LOWER(...) LIKE runs on Postgres and on the
     * SQLite test database alike, where ILIKE does not.
     */
    private function like(string $term): string
    {
        return '%'.mb_strtolower($term).'%';
    }

    private function matchesEmployer(Builder $query, string $term): void
    {
        $query->where(fn (Builder $w) => $w
            ->whereRaw('LOWER(name) LIKE ?', [$this->like($term)])
            ->orWhereRaw('LOWER(email) LIKE ?', [$this->like($term)])
            ->orWhereRaw('LOWER(phone) LIKE ?', [$this->like($term)]));
    }

    /**
     * @return array{name: string, contact: ?string}
     */
    private function employer(?User $user): array
    {
        return [
            'name' => $user?->employerProfile?->company_name ?: ($user?->name ?? '—'),
            'contact' => $user?->phone ?? $user?->email,
        ];
    }

    /**
     * Who an invoice was made out to: the snapshot kept when the account was deleted,
     * otherwise the account as it bills now (company name first).
     *
     * @return array{name: string, contact: ?string, gstin: ?string}
     */
    private function buyerOf(Invoice $invoice): array
    {
        $buyer = $invoice->buyer ?? [];
        $employer = $invoice->employer;
        $profile = $employer?->employerProfile;

        return [
            'name' => $buyer['name'] ?? ($profile?->company_name ?: $employer?->name) ?? '—',
            'contact' => $buyer['phone'] ?? $employer?->phone ?? $buyer['email'] ?? $employer?->email,
            'gstin' => $buyer['gstin'] ?? $profile?->gstin,
        ];
    }

    /**
     * Spreadsheets run a text cell that starts with = + - @ as a formula, so a leading quote keeps it text.
     */
    private function cell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && str_contains("=+-@\t\r", $value[0])
            ? "'".$value
            : $value;
    }

    private function stamp(?CarbonInterface $at): ?string
    {
        return $at?->timezone(config('app.display_timezone'))->format('d M Y, h:i A');
    }

    /**
     * The financial year as labels and UTC bounds. "2026-27" runs from 1 April
     * 2026 to 31 March 2027 IST; a blank or bad value means the current year.
     *
     * @return array{label: string, from: Carbon, to: Carbon}
     */
    private function financialYear(mixed $value): array
    {
        $zone = config('app.display_timezone');
        $now = now($zone);
        $start = $now->month >= 4 ? $now->year : $now->year - 1;

        if (is_string($value) && preg_match('/^(\d{4})-\d{2}$/', $value, $match)) {
            $picked = (int) $match[1];
            $start = $picked >= 2000 && $picked <= 2100 ? $picked : $start;
        }

        return [
            'label' => $start.'-'.substr((string) ($start + 1), -2),
            'from' => Carbon::create($start, 4, 1, 0, 0, 0, $zone)->utc(),
            'to' => Carbon::create($start + 1, 3, 31, 23, 59, 59, $zone)->utc(),
            'start' => $start,
        ];
    }

    /**
     * Twelve rows, April to March, each with that month's invoices summed.
     *
     * @param  array{label: string, from: Carbon, to: Carbon, start: int}  $year
     * @return list<array{month: string, invoices: int, taxable: float, cgst: float, sgst: float, igst: float, gst: float, total: float}>
     */
    private function monthlyRows(array $year): array
    {
        $zone = config('app.display_timezone');
        $rows = [];
        $cursor = Carbon::create($year['start'], 4, 1, 0, 0, 0, $zone);

        for ($i = 0; $i < 12; $i++) {
            $rows[$cursor->format('Y-m')] = [
                'month' => $cursor->format('M Y'),
                'invoices' => 0,
                'taxable' => 0.0,
                'cgst' => 0.0,
                'sgst' => 0.0,
                'igst' => 0.0,
                'gst' => 0.0,
                'total' => 0.0,
            ];
            $cursor = $cursor->copy()->addMonth();
        }

        $invoices = Invoice::query()
            ->whereBetween('issued_at', [$year['from'], $year['to']])
            ->get(['issued_at', 'subtotal_amount', 'cgst_amount', 'sgst_amount', 'igst_amount', 'gst_amount', 'total_amount']);

        foreach ($invoices as $invoice) {
            $key = $invoice->issued_at->timezone($zone)->format('Y-m');

            if (! isset($rows[$key])) {
                continue;
            }

            $rows[$key]['invoices']++;
            $rows[$key]['taxable'] += (float) $invoice->subtotal_amount;
            $rows[$key]['cgst'] += (float) ($invoice->cgst_amount ?? 0);
            $rows[$key]['sgst'] += (float) ($invoice->sgst_amount ?? 0);
            $rows[$key]['igst'] += (float) ($invoice->igst_amount ?? 0);
            $rows[$key]['gst'] += (float) $invoice->gst_amount;
            $rows[$key]['total'] += (float) $invoice->total_amount;
        }

        return array_values($rows);
    }

    /**
     * The current financial year and the four before it, for the year picker.
     *
     * @return list<string>
     */
    private function recentYears(): array
    {
        $now = now(config('app.display_timezone'));
        $current = $now->month >= 4 ? $now->year : $now->year - 1;

        return array_map(fn (int $start) => $start.'-'.substr((string) ($start + 1), -2), range($current, $current - 4));
    }
}
