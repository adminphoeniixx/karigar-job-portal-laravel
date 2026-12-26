<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;

/**
 * Karigars who signed up on the website with only a phone number were named
 * "Worker 9077" by the system. They become "Karigar 9077", as the apps already
 * name them (26 Dec 2026).
 *
 * Only the system's own name changes: "Worker" and the last four digits of that
 * account's phone. A name somebody typed stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        User::query()->with('workerProfile')
            ->where('role', UserRole::Worker->value)
            ->where('name', 'like', 'Worker ____')
            ->chunkById(200, function ($users) {
                foreach ($users as $user) {
                    $digits = substr((string) $user->phone, -4);

                    if ($user->name !== "Worker {$digits}") {
                        continue;
                    }

                    // The row's own dates stay as they were: nothing about the person changed.
                    $user->timestamps = false;
                    $user->forceFill(['name' => UserRole::Worker->autoName((string) $user->phone)])->saveQuietly();

                    // Employers search karigars by name in the search index. A search
                    // server that is down must not stop the deploy.
                    try {
                        $user->workerProfile?->setRelation('user', $user);

                        if ($user->workerProfile?->shouldBeSearchable()) {
                            $user->workerProfile->searchable();
                        }
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });
    }

    /**
     * Not undone: the apps were already naming accounts "Karigar 0873", so
     * nothing here can tell which ones were "Worker" before.
     */
    public function down(): void {}
};
