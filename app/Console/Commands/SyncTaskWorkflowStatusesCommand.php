<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Task;
use App\Models\WorkflowStatus;
use Illuminate\Console\Command;

class SyncTaskWorkflowStatusesCommand extends Command
{
    protected $signature = 'tasks:sync-workflow-statuses {--chunk=200 : Number of tasks per batch} {--dry-run : Report mismatches without updating DB}';

    protected $description = 'Synchronize tasks.status_id with tasks.status from workflow_statuses';

    public function handle(): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');

        $slugToId = WorkflowStatus::query()->pluck('id', 'slug')->all();
        if ($slugToId === []) {
            $this->warn('Таблица workflow_statuses пуста.');

            return self::SUCCESS;
        }

        $checked = 0;
        $updated = 0;

        Task::query()
            ->select(['id', 'status', 'status_id'])
            ->orderBy('id')
            ->chunkById($chunkSize, function ($tasks) use ($slugToId, $dryRun, &$checked, &$updated): void {
                foreach ($tasks as $task) {
                    $checked++;
                    $slug = (string) ($task->status ?? '');
                    if ($slug === '' || !isset($slugToId[$slug])) {
                        continue;
                    }

                    $expectedId = (int) $slugToId[$slug];
                    if ((int) ($task->status_id ?? 0) === $expectedId) {
                        continue;
                    }

                    $updated++;
                    if ($dryRun) {
                        $this->line("[dry-run] Task #{$task->id}: status={$slug}, status_id={$task->status_id} -> {$expectedId}");
                    } else {
                        Task::query()->whereKey($task->id)->update(['status_id' => $expectedId]);
                    }
                }
            });

        $mode = $dryRun ? 'DRY-RUN' : 'APPLIED';
        $this->info("[{$mode}] Проверено задач: {$checked}, рассинхронизировано/обновлено: {$updated}.");

        return self::SUCCESS;
    }
}
