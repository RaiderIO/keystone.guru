<?php

namespace Tests\Tier;

use PHPUnit\Metadata\Parser\Registry;
use PHPUnit\Runner\Extension\ChildProcessExtension;
use PHPUnit\Runner\Extension\ChildProcessFacade;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use ReflectionProperty;

/**
 * Puts the tests of UndeclaredFullTests in the "full" group, which decides both what --group selects and what a test
 * runs on. PHPUnit has no public way to add a group, and it bootstraps extensions before it reads the first test.
 */
final class UndeclaredFullTestsExtension implements ChildProcessExtension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $this->readTheList();
    }

    public function bootstrapChildProcess(Configuration $configuration, ChildProcessFacade $facade, ParameterCollection $parameters): void
    {
        $this->readTheList();
    }

    public function shutdownChildProcess(): void
    {
    }

    private function readTheList(): void
    {
        new ReflectionProperty(Registry::class, 'instance')->setValue(
            null,
            new UndeclaredFullTestsParser(Registry::parser(), UndeclaredFullTests::fromFile()),
        );
    }
}
