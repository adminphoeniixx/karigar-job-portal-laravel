<?php

namespace App\Rules;

use App\Support\UploadScanner;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * Refuses an upload that looks like malware (see UploadScanner).
 */
class SafeUpload implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $problem = UploadScanner::problem($value);

        if ($problem !== null) {
            Log::warning('Upload refused as unsafe', [
                'field' => $attribute,
                'name' => $value->getClientOriginalName(),
                'reason' => $problem,
                'user' => auth()->id(),
            ]);

            $fail(__('This file could not be accepted. Please upload a clear photo (JPG or PNG) or a plain PDF.'));
        }
    }
}
