<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\DatasetSource;
use App\Exception\InvalidDatasetException;
use App\Model\Dataset;
use App\Model\Employee;
use App\Model\Task;
use App\Request\AssignTasksRequest;
use App\Request\EmployeeRequest;
use App\Request\TaskRequest;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Builds the Dataset for a task assignment: from a validated request, from two JSON files,
 * or from the sample files when no dataset is given. The sample files are never written.
 */
final readonly class DatasetLoaderService
{
    public function __construct(
        private DenormalizerInterface $denormalizer,
        private ValidatorInterface $validator,
        #[Autowire('%app.sample_data_dir%')]
        private string $sampleDataDir,
    ) {
    }

    /**
     * @param AssignTasksRequest|null $request already validated by #[MapRequestPayload]; null for an empty body
     *
     * @return array{Dataset, DatasetSource}
     *
     * @throws InvalidDatasetException
     */
    public function fromRequest(?AssignTasksRequest $request): array
    {
        if (null === $request || $request->isEmpty()) {
            return [$this->loadSample(), DatasetSource::Sample];
        }

        return [$this->toDataset($request), DatasetSource::Request];
    }

    /**
     * @return array{Dataset, DatasetSource}
     *
     * @throws InvalidDatasetException
     */
    public function fromFiles(?string $employeesPath, ?string $tasksPath): array
    {
        if (null === $employeesPath && null === $tasksPath) {
            return [$this->loadSample(), DatasetSource::Sample];
        }
        if (null === $employeesPath || null === $tasksPath) {
            throw new InvalidDatasetException(['Give both --employees and --tasks, or neither to use the sample dataset.']);
        }

        return [$this->loadFiles($employeesPath, $tasksPath), DatasetSource::Request];
    }

    /**
     * Applies the same mapping and validation as #[MapRequestPayload] on the HTTP endpoint.
     *
     * @throws InvalidDatasetException
     */
    public function fromPayload(mixed $employees, mixed $tasks): Dataset
    {
        try {
            $request = $this->denormalizer->denormalize(
                ['employees' => $employees, 'tasks' => $tasks],
                AssignTasksRequest::class,
                'json',
                AssignTasksRequest::SERIALIZATION_CONTEXT + [DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS => true],
            );
        } catch (PartialDenormalizationException $e) {
            throw InvalidDatasetException::fromDenormalizationErrors($e);
        } catch (ExtraAttributesException $e) {
            throw InvalidDatasetException::fromExtraAttributes($e);
        }

        $violations = $this->validator->validate($request);
        if (\count($violations) > 0) {
            throw InvalidDatasetException::fromViolations($violations);
        }

        return $this->toDataset($request);
    }

    private function loadSample(): Dataset
    {
        return $this->loadFiles($this->sampleDataDir.'/employees.json', $this->sampleDataDir.'/tasks.json');
    }

    private function loadFiles(string $employeesPath, string $tasksPath): Dataset
    {
        return $this->fromPayload($this->readJsonFile($employeesPath), $this->readJsonFile($tasksPath));
    }

    private function toDataset(AssignTasksRequest $request): Dataset
    {
        $employees = array_map(
            static fn (EmployeeRequest $e) => new Employee($e->employeeId, $e->skillLevel, self::toHundredths($e->hourlyRate)),
            $request->employees,
        );
        $tasks = array_map(
            static fn (TaskRequest $t) => new Task($t->taskId, $t->skillLevel, self::toHundredths($t->estimation)),
            $request->tasks,
        );
        usort($employees, static fn (Employee $a, Employee $b) => $a->id <=> $b->id);
        usort($tasks, static fn (Task $a, Task $b) => $a->id <=> $b->id);

        return new Dataset($employees, $tasks);
    }

    /**
     * Validation guarantees at most 2 decimals, so the rounding only removes float noise.
     */
    private static function toHundredths(int|float $value): int
    {
        return (int) round($value * 100);
    }

    /**
     * @throws InvalidDatasetException
     */
    private function readJsonFile(string $path): mixed
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidDatasetException([\sprintf('Cannot read file "%s".', $path)]);
        }
        try {
            return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidDatasetException([\sprintf('File "%s" is not valid JSON: %s', $path, $e->getMessage())]);
        }
    }
}
