<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

class StartQueueWorkersCommand extends Command
{
    protected $signature = 'queue:workers';

    protected $description = 'Start configured queue workers for each action queue';

    /** @var array<int, Process> */
    private array $processes = [];

    /** @var array<int, string> */
    private array $queues = [];

    public function handle(): int
    {
        $php = (new PhpExecutableFinder)->find(false) ?: 'php';
        $connection = (string) config('queue.default', 'redis');
        $artisan = base_path('artisan');

        foreach (config('nahsenas.queues.workers', []) as $queue => $count) {
            for ($i = 0; $i < max(0, (int) $count); $i++) {
                $this->startWorker($php, $artisan, $connection, (string) $queue);
            }
        }

        if ($this->processes === []) {
            $this->error('No queue workers configured.');

            return self::FAILURE;
        }

        $this->info('Started '.count($this->processes).' queue worker(s).');

        while (true) {
            foreach ($this->processes as $index => $process) {
                if ($process->isRunning()) {
                    continue;
                }

                $queue = $this->queues[$index];
                $this->warn("Worker for [{$queue}] exited, restarting...");
                $this->startWorker($php, $artisan, $connection, $queue, $index);
            }

            sleep(1);
        }
    }

    private function startWorker(
        string $php,
        string $artisan,
        string $connection,
        string $queue,
        ?int $index = null,
    ): void {
        $sleep = (int) (config("nahsenas.queues.worker_options.{$queue}.sleep") ?? 1);
        $timeout = (int) (config("nahsenas.queues.worker_options.{$queue}.timeout") ?? 60);

        $process = new Process([
            $php,
            $artisan,
            'queue:work',
            $connection,
            '--queue='.$queue,
            '--tries=3',
            '--sleep='.$sleep,
            '--timeout='.$timeout,
        ]);
        $process->setTimeout(null);
        $process->start();

        if ($index === null) {
            $this->processes[] = $process;
            $this->queues[] = $queue;

            return;
        }

        $this->processes[$index] = $process;
        $this->queues[$index] = $queue;
    }
}
