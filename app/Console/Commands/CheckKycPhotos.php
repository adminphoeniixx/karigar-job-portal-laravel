<?php

namespace App\Console\Commands;

use App\Enums\KycStatus;
use App\Jobs\CheckKycPhoto;
use App\Models\KycDocument;
use App\Services\Kyc\DocumentReader;
use Illuminate\Console\Command;

/** Puts the photos of submissions made before the photo check into its queue. */
class CheckKycPhotos extends Command
{
    protected $signature = 'kyc:check-photos {--status=pending : pending, verified, rejected or all}';

    protected $description = 'Read the document photos of KYC submissions already sent';

    public function handle(): int
    {
        if (! DocumentReader::available()) {
            $this->error('Tesseract or pdftoppm is not installed here.');

            return self::FAILURE;
        }

        $photos = 0;

        KycDocument::with('user.employerProfile')
            ->when($this->option('status') !== 'all', fn ($q) => $q->where('status', KycStatus::from((string) $this->option('status'))))
            ->eachById(function (KycDocument $kyc) use (&$photos): void {
                $photos += CheckKycPhoto::queueFor($kyc);
            });

        $this->info("Queued {$photos} photos.");

        return self::SUCCESS;
    }
}
