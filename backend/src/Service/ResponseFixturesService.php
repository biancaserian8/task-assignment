<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\DatasetSource;
use App\Exception\InvalidDatasetException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Renders the backend responses that the frontend uses as a mock and as type-check fixtures.
 * The files are only correct while they equal this output: ResponseFixturesTest checks it,
 * and app:export-fixtures rewrites them (see docs/adr/0002).
 */
final readonly class ResponseFixturesService
{
    public const string MOCK_RESULTS = 'mock-results.json';
    public const string INFEASIBLE = 'fixtures/infeasible.json';
    public const string VALIDATION_ERROR = 'fixtures/validation-error.json';

    public function __construct(
        private DatasetLoaderService $datasetLoader,
        private TaskAssignmentService $taskAssignment,
        #[Autowire('%app.sample_data_dir%')]
        private string $dataDir,
    ) {
    }

    /**
     * @return array<string, string> file content by absolute path
     */
    public function render(): array
    {
        [$sample, $source] = $this->datasetLoader->fromFiles(null, null);

        $infeasible = $this->datasetLoader->fromPayload(
            [
                ['employeeId' => 1, 'skillLevel' => 1, 'hourlyRate' => 50],
                ['employeeId' => 2, 'skillLevel' => 2, 'hourlyRate' => 80],
            ],
            [
                ['taskId' => 1, 'skillLevel' => 1, 'estimation' => 2],
                ['taskId' => 2, 'skillLevel' => 2, 'estimation' => 3.5],
                ['taskId' => 3, 'skillLevel' => 3, 'estimation' => 4],
            ],
        );

        try {
            $this->datasetLoader->fromPayload(
                [['employeeId' => 1, 'skillLevel' => 0, 'hourlyRate' => 100]],
                [['taskId' => 1, 'skillLevel' => 1]],
            );
            throw new \LogicException('The validation-error fixture dataset must be invalid.');
        } catch (InvalidDatasetException $e) {
            $validationError = ['errors' => $e->errors];
        }

        return [
            $this->path(self::MOCK_RESULTS) => self::encode($this->taskAssignment->assign($sample, $source)),
            $this->path(self::INFEASIBLE) => self::encode($this->taskAssignment->assign($infeasible, DatasetSource::Request)),
            $this->path(self::VALIDATION_ERROR) => self::encode($validationError),
        ];
    }

    private function path(string $file): string
    {
        return $this->dataDir.'/'.$file;
    }

    private static function encode(mixed $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }
}
