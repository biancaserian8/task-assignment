<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Enum\AssignTasksExitCode;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class AssignTasksCommandTest extends KernelTestCase
{
    private CommandTester $tester;
    private string $dir;

    protected function setUp(): void
    {
        $application = new Application(self::bootKernel());
        $this->tester = new CommandTester($application->find('app:assign-tasks'));
        $this->dir = sys_get_temp_dir().'/assign-tasks-command-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dir);
        parent::tearDown();
    }

    public function testSampleDatasetWithoutOptions(): void
    {
        $exitCode = $this->tester->execute([]);

        self::assertSame(AssignTasksExitCode::Feasible->value, $exitCode);
        $output = $this->tester->getDisplay();
        self::assertStringContainsString('Source: sample dataset. Total hours: 78.', $output);
        self::assertStringContainsString('Total cost: 17460. Makespan: 51 h.', $output);
        self::assertStringContainsString('Makespan: 11 h. Lower bound: 11 h. Proven optimal.', $output);
    }

    public function testJsonOutputMatchesTheEndpointDocument(): void
    {
        $this->tester->execute(['--json' => true]);

        $result = json_decode($this->tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('sample', $result['source']);
        self::assertSame(['source', 'status', 'unassignableTaskIds', 'totalHours', 'minCost', 'minMakespan'], array_keys($result));
    }

    public function testFilesAreUsedWhenBothAreGiven(): void
    {
        $exitCode = $this->tester->execute([
            '--employees' => $this->write('employees.json', [['employeeId' => 1, 'skillLevel' => 1, 'hourlyRate' => 10]]),
            '--tasks' => $this->write('tasks.json', [['taskId' => 1, 'skillLevel' => 1, 'estimation' => 2]]),
            '--json' => true,
        ]);

        self::assertSame(AssignTasksExitCode::Feasible->value, $exitCode);
        $result = json_decode($this->tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('request', $result['source']);
        self::assertSame(20, $result['minCost']['totalCost']);
    }

    public function testInfeasibleExitsWith1(): void
    {
        $exitCode = $this->tester->execute([
            '--employees' => $this->write('employees.json', [['employeeId' => 1, 'skillLevel' => 1, 'hourlyRate' => 10]]),
            '--tasks' => $this->write('tasks.json', [['taskId' => 5, 'skillLevel' => 3, 'estimation' => 2]]),
        ]);

        self::assertSame(AssignTasksExitCode::Infeasible->value, $exitCode);
        self::assertStringContainsString('Infeasible: no eligible employee for task(s) 5.', $this->tester->getDisplay());
    }

    public function testOnlyOneFileExitsWith2(): void
    {
        $exitCode = $this->tester->execute([
            '--employees' => $this->write('employees.json', []),
        ]);

        self::assertSame(AssignTasksExitCode::InvalidInput->value, $exitCode);
        self::assertStringContainsString('Give both --employees and --tasks', $this->tester->getDisplay());
    }

    public function testInvalidFileExitsWith2(): void
    {
        $exitCode = $this->tester->execute([
            '--employees' => $this->dir.'/missing.json',
            '--tasks' => $this->write('tasks.json', []),
        ]);

        self::assertSame(AssignTasksExitCode::InvalidInput->value, $exitCode);
        self::assertStringContainsString('Cannot read file', $this->tester->getDisplay());
    }

    /**
     * @param list<array<string, mixed>> $data
     */
    private function write(string $name, array $data): string
    {
        $path = $this->dir.'/'.$name;
        file_put_contents($path, json_encode($data));

        return $path;
    }
}
