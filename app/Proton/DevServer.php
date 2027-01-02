<?php

declare(strict_types=1);

namespace App\Proton;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

// ---------------------------------------------------------------------------------
// Proton DevServer — PHP built-in server with live reload
// ---------------------------------------------------------------------------------
class DevServer implements ProcessInterface
{
    public Process $process;
    public string $router;
    protected string $reloadFile;
    protected ?string $routerCopy = null;

    public function __construct(public string $path, public int $port = 8000, ?string $routerSource = null)
    {
        $this->reloadFile = sys_get_temp_dir() . '/proton_reload_' . getmypid();
        $this->router     = $this->resolveRouter($routerSource ?? __DIR__ . '/../bin/router.php');

        $php = new ExecutableFinder()->find('php');
        if ($php === null) {
            throw new Exceptions\BuildException('Could not find the php executable to start the dev server.');
        }

        $command = [
            $php,
            '-S', "localhost:{$this->port}",
            '-t', $this->path,
            $this->router,
        ];

        $this->process = new Process(
            command: $command,
            env: ['PROTON_RELOAD_FILE' => $this->reloadFile],
            timeout: null,
        );
    }

    /**
     * The server runs as a separate `php -S` process and needs the router as a
     * real file. Inside the PHAR the router sits at a phar:// path, which
     * realpath() cannot resolve, so the server gets a copy in the temp directory.
     */
    protected function resolveRouter(string $source): string
    {
        $real = realpath($source);
        if ($real !== false) {
            return $real;
        }

        $contents = is_file($source) ? file_get_contents($source) : false;
        if ($contents === false) {
            throw new Exceptions\BuildException("Could not read the dev server router script: $source");
        }

        $copy = sys_get_temp_dir() . '/proton_router_' . getmypid() . '.php';
        if (file_put_contents($copy, $contents) === false) {
            throw new Exceptions\BuildException("Could not write the dev server router script: $copy");
        }
        $this->routerCopy = $copy;

        return $copy;
    }

    #[\Override]
    public function start(): void
    {
        // Write initial timestamp so the reload file exists
        file_put_contents($this->reloadFile, (string)time());

        $this->process->start();

        if (!$this->process->isRunning()) {
            throw new Exceptions\BuildException('Could not start PHP dev server. Error output: ' . $this->process->getErrorOutput());
        }

        $this->process->waitUntil(function ($type, $buffer): bool {
            echo $buffer;

            return str_contains($buffer, 'started');
        });
    }

    #[\Override]
    public function stop(): void
    {
        $this->process->stop();

        // Clean up temp files
        foreach ([$this->reloadFile, $this->routerCopy] as $file) {
            if ($file !== null && file_exists($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Read and discard what the server has logged.
     *
     * `php -S` writes a line for every request. If nobody reads the pipe it
     * fills up and the server stops answering, so the watcher calls this on
     * every pass of its loop.
     */
    public function drainOutput(): void
    {
        if (!$this->process->isStarted()) {
            return;
        }

        $this->process->getIncrementalOutput();
        $this->process->getIncrementalErrorOutput();
        $this->process->clearOutput();
        $this->process->clearErrorOutput();
    }

    /**
     * Notify the browser that a rebuild has completed.
     */
    public function notifyRebuild(): void
    {
        file_put_contents($this->reloadFile, (string)time());
    }
}
