<?php

declare(strict_types=1);

namespace App\Proton\Settings;

final class Layouts
{
    /**
     * @param array<string, string> $rules
     */
    public function __construct(
        public string $default = 'default.html',
        public array $rules = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            default: (string)($data['default'] ?? 'default.html'),
            rules: array_map(strval(...), (array)($data['rules'] ?? [])),
        );
    }
}
