<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ResponseFixturesService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:export-fixtures',
    description: 'Writes the mock results and the response fixtures used by the frontend.',
)]
final readonly class ExportFixturesCommand
{
    public function __construct(private ResponseFixturesService $fixtures)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        foreach ($this->fixtures->render() as $path => $content) {
            if (!is_dir(\dirname($path))) {
                mkdir(\dirname($path), 0o777, true);
            }
            file_put_contents($path, $content);
            $io->writeln('Wrote '.$path);
        }

        return Command::SUCCESS;
    }
}
