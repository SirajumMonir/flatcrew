<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class FreshResetCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'flatcrew:fresh-reset {--force : Skip interactive confirmation prompt}';

    /**
     * The console command description.
     */
    protected $description = 'Truncate all Flatcrew tenant tables, auth tokens, and uploaded media storage while preserving migrations.';

    /**
     * Tenant & auth tables ordered cleanly from leaf children up to root flats.
     */
    private const TENANT_TABLES = [
        'personal_access_tokens',
        'message_reactions',
        'message_reads',
        'messages',
        'flat_join_requests',
        'meal_requests',
        'meals',
        'deposits',
        'bazar_expenses',
        'monthly_bills',
        'mess_settings',
        'users',
        'flats',
    ];

    public function handle(): int
    {
        if (
            !$this->option('force') &&
            !$this->confirm(
                'This will permanently wipe ALL flats, users, meals, ledger records, chat messages, tokens, and uploaded media. Continue?',
                false
            )
        ) {
            $this->warn('Fresh reset aborted.');
            return self::FAILURE;
        }

        $truncatedTables = [];

        Schema::disableForeignKeyConstraints();
        try {
            foreach (self::TENANT_TABLES as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                    $truncatedTables[] = $table;
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $deletedFiles = 0;
        $publicDisk = Storage::disk('public');
        foreach (['chat_media', 'receipts'] as $directory) {
            if ($publicDisk->exists($directory)) {
                $files = array_filter(
                    $publicDisk->allFiles($directory),
                    fn (string $path) => basename($path) !== '.gitignore'
                );
                if (!empty($files)) {
                    $publicDisk->delete($files);
                    $deletedFiles += count($files);
                }
            }
        }

        $this->info('Flatcrew fresh reset complete:');
        $this->line(' - Truncated tables (' . count($truncatedTables) . '): ' . implode(', ', $truncatedTables));
        $this->line(" - Removed uploaded media files: {$deletedFiles}");

        return self::SUCCESS;
    }
}
