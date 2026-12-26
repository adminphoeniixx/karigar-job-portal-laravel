<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The buttons in the automatic emails came in three colours: teal, bright orange and the
 * terracotta of the site. All of them get the terracotta (26 Dec 2026).
 *
 * Only the button colour inside body_html changes; the wording an admin wrote stays.
 */
return new class extends Migration
{
    private const BRAND = '#bf3a16';

    /** Which template had which other colour, so down() can put it back. */
    private const OLD = [
        '#0d9488' => ['job_under_review', 'application_received', 'application_submitted', 'application_accepted', 'application_rejected', 'job_posted', 'job_posted_match', 'chat_message'],
        '#f24711' => ['application_shortlisted', 'interview_scheduled', 'job_invite', 'screening_call_completed', 'interview_reminder'],
    ];

    public function up(): void
    {
        foreach (self::OLD as $colour => $keys) {
            $this->recolour($keys, $colour, self::BRAND);
        }
    }

    public function down(): void
    {
        foreach (self::OLD as $colour => $keys) {
            $this->recolour($keys, self::BRAND, $colour);
        }
    }

    /** @param list<string> $keys */
    private function recolour(array $keys, string $from, string $to): void
    {
        foreach (DB::table('email_templates')->whereIn('key', $keys)->get(['id', 'body_html']) as $template) {
            $body = str_ireplace("background:{$from}", "background:{$to}", (string) $template->body_html);

            if ($body !== $template->body_html) {
                DB::table('email_templates')->where('id', $template->id)->update(['body_html' => $body]);
            }
        }
    }
};
