<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Move task attachments, including ones left behind by deleted tasks, off the public disk.
     */
    public function up(): void
    {
        $this->move('public', 'local');
    }

    public function down(): void
    {
        $this->move('local', 'public');
    }

    private function move(string $from, string $to): void
    {
        foreach (Storage::disk($from)->allFiles() as $path) {
            if (! str_starts_with($path, 'task-')) {
                continue;
            }

            if (! Storage::disk($to)->writeStream($path, Storage::disk($from)->readStream($path))) {
                throw new RuntimeException("Could not move [{$path}] to the [{$to}] disk.");
            }

            Storage::disk($from)->delete($path);
        }
    }
};
