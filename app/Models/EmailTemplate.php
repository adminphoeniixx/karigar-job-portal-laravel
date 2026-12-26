<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string $subject
 * @property string $body_html
 * @property array<int, string>|null $placeholders
 * @property bool $is_active
 * @property bool $is_custom Added by an admin and sent by hand; the system sends the rest.
 * @property Carbon|null $last_sent_at
 * @property int|null $last_sent_count
 */
class EmailTemplate extends Model
{
    protected $fillable = [
        'key', 'name', 'description', 'subject', 'body_html', 'placeholders', 'is_active',
        'is_custom', 'last_sent_at', 'last_sent_count',
    ];

    protected function casts(): array
    {
        return [
            'placeholders' => 'array',
            'is_active' => 'boolean',
            'is_custom' => 'boolean',
            'last_sent_at' => 'datetime',
            'last_sent_count' => 'integer',
        ];
    }

    /**
     * Render the subject + body with the given data, replacing {{ placeholder }} tokens.
     *
     * The template is HTML an admin wrote, but the values are what people typed: a
     * name, a cover note, a job title. In the body they go in as plain text, so
     * nobody can put a link or a form into a mail that comes from us. A template
     * written as plain text, with no HTML in it, keeps its line breaks.
     *
     * @param  array<string, string|int|null>  $data
     * @return array{subject: string, body: string}
     */
    public function render(array $data): array
    {
        $html = strip_tags($this->body_html) === $this->body_html ? nl2br($this->body_html, false) : $this->body_html;

        return [
            // One line, not HTML: a line break here would end the mail header.
            'subject' => $this->interpolate($this->subject, $data, fn (string $v) => trim((string) preg_replace('/\s+/u', ' ', $v))),
            'body' => $this->interpolate($html, $data, fn (string $v) => nl2br(e($v), false)),
        ];
    }

    /**
     * @param  array<string, string|int|null>  $data
     * @param  callable(string): string  $clean
     */
    protected function interpolate(string $template, array $data, callable $clean): string
    {
        return preg_replace_callback(
            '/\{\{\s*(\w+)\s*\}\}/',
            fn (array $m): string => $clean((string) ($data[$m[1]] ?? '')),
            $template,
        ) ?? $template;
    }
}
