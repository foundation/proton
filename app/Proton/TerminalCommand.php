<?php

declare(strict_types=1);

namespace App\Proton;

use Symfony\Component\Process\Process;

// ---------------------------------------------------------------------------------
// Proton TerminalCommand — runs a program and prints its output
// ---------------------------------------------------------------------------------
class TerminalCommand implements ProcessInterface
{
    public Process $process;

    /**
     * @param string|list<string> $process a list is the program and its arguments,
     *                                     each passed as it is, with no shell. Text
     *                                     is a command line that a shell reads, so
     *                                     it must never hold a value from outside
     *                                     proton.yml.
     */
    public function __construct(string|array $process, public string $done= '')
    {
        $this->process = is_array($process)
            ? new Process($process)
            : Process::fromShellCommandline($process);
    }

    #[\Override]
    public function stop(): void
    {
        $this->process->stop();
    }

    public function isSuccessful(): bool
    {
        return $this->process->isSuccessful();
    }

    #[\Override]
    public function start(): void
    {
        if ($this->done === '' || $this->done === '0') {
            // If done is not provided run linear
            $this->process->run(function ($type, string $buffer): void {
                if (Process::ERR === $type) {
                    echo 'ERR > ' . $buffer;
                } else {
                    echo $buffer;
                }
            });
        } else {
            // Run Async print output until done string
            $this->process->start();
            $this->process->waitUntil(function ($type, $buffer): bool {
                echo $buffer;

                return str_contains($buffer, $this->done);
            });
        }
    }
}
