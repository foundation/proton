<?php

use App\Proton\ConsoleOutput;
use App\Proton\NullOutput;
use App\Proton\Output;
use LaravelZero\Framework\Commands\Command;

// Strict types turn a silent type conversion into an error. A value from YAML
// that is not text is turned into text where it comes in (see Page::text).
arch('every class declares strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('Proton exceptions extend RuntimeException')
    ->expect('App\Proton\Exceptions')
    ->toExtend(RuntimeException::class);

arch('Output implementations implement Output interface')
    ->expect(ConsoleOutput::class)
    ->toImplement(Output::class);

arch('NullOutput implements Output interface')
    ->expect(NullOutput::class)
    ->toImplement(Output::class);

arch('Settings DTOs are not extended')
    ->expect('App\Proton\Settings')
    ->toBeFinal();

arch('Proton classes do not use echo')
    ->expect('App\Proton')
    ->not->toUse(['echo']);

arch('Commands extend Laravel Command')
    ->expect('App\Commands')
    ->toExtend(Command::class);

arch('Only Commands and ConsoleOutput depend on Command class')
    ->expect(Command::class)
    ->toOnlyBeUsedIn([
        'App\Commands',
        ConsoleOutput::class,
    ]);

arch('Proton classes use custom exceptions not raw Exception')
    ->expect('App\Proton')
    ->not->toUse(['Exception']);
