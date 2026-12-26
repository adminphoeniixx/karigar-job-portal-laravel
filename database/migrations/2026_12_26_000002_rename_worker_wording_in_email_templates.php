<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Worker" becomes "Karigar" in the wording of the automatic emails (26 Dec 2026).
 *
 * Only the visible text of the stored templates changes: name, description, subject and
 * body_html. Placeholders such as {{ worker_name }}, code such as $worker->name, and URLs
 * or class names such as /workers or WorkerProfile stay as they are. A word is changed only
 * when it is a whole word, not glued to a letter, digit, "_", "-", "/", "$", "{" or "::".
 *
 * down() does nothing: the old wording is not kept anywhere to put back.
 */
return new class extends Migration
{
    private const COLUMNS = ['name', 'description', 'subject', 'body_html'];

    private const PATTERN = '/(?<![\w.$\/\\\\\-@:{])(Workers|Worker|workers|worker)(?!\w|\.\w|[(\[\/\\\\\-{]|::)/';

    public function up(): void
    {
        DB::table('email_templates')->chunkById(100, function ($templates) {
            foreach ($templates as $template) {
                $changes = [];

                foreach (self::COLUMNS as $column) {
                    $value = $template->{$column} ?? null;

                    if (! is_string($value) || stripos($value, 'worker') === false) {
                        continue;
                    }

                    $new = preg_replace_callback(self::PATTERN, fn (array $m) => match ($m[1]) {
                        'Workers' => 'Karigars',
                        'Worker' => 'Karigar',
                        'workers' => 'karigars',
                        default => 'karigar',
                    }, $value);

                    if ($new !== $value) {
                        $changes[$column] = $new;
                    }
                }

                if ($changes !== []) {
                    DB::table('email_templates')->where('id', $template->id)->update($changes);
                }
            }
        });
    }

    public function down(): void
    {
        // The old wording is not kept, so there is nothing to put back.
    }
};
