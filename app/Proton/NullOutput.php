<?php

declare(strict_types=1);

namespace App\Proton;

class NullOutput implements Output
{
    public function info(string $message): void
    {
    }

    public function detail(string $message): void
    {
    }

    public function error(string $message): void
    {
    }
}
