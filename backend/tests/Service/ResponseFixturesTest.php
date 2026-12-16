<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ResponseFixturesService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The frontend shows mock-results.json as its first screen and type-checks every fixture
 * against its API types, so each file must equal the live backend output (docs/adr/0002).
 */
final class ResponseFixturesTest extends KernelTestCase
{
    public function testFixturesMatchTheLiveBackendOutput(): void
    {
        $fixtures = self::getContainer()->get(ResponseFixturesService::class)->render();

        self::assertCount(3, $fixtures);
        foreach ($fixtures as $path => $expected) {
            self::assertFileExists($path, 'Run "php bin/console app:export-fixtures".');
            self::assertSame($expected, file_get_contents($path), \sprintf('%s is out of date. Run "php bin/console app:export-fixtures".', $path));
        }
    }
}
