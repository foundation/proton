<?php

declare(strict_types=1);

namespace App\Proton;

class NullOutput implements Output
{
    #[\Override]
    public function info(string $message): void
    {
    }

    #[\Override]
    public function detail(string $message): void
    {
    }

    #[\Override]
    public function error(string $message): void
    {
    }
}
