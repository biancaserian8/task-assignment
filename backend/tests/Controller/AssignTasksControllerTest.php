<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AssignTasksControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    #[DataProvider('sampleBodies')]
    public function testEmptyBodyUsesTheSampleDataset(string $body): void
    {
        $result = $this->post($body, 200);

        self::assertSame('sample', $result['source']);
        self::assertSame('feasible', $result['status']);
        self::assertSame(78, $result['totalHours']);
        self::assertCount(30, $result['minCost']['assignments']);
        self::assertCount(30, $result['minMakespan']['assignments']);
        self::assertCount(10, $result['minMakespan']['employees']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sampleBodies(): iterable
    {
        yield 'no body' => [''];
        yield 'empty object' => ['{}'];
    }

    public function testEmptyBodyWithoutContentTypeUsesTheSampleDataset(): void
    {
        $this->client->request('POST', '/api/assign-tasks');

        self::assertResponseStatusCodeSame(200);
    }

    public function testBodyWithoutJsonContentTypeReturns415(): void
    {
        $this->client->request('POST', '/api/assign-tasks', server: ['CONTENT_TYPE' => 'text/plain'], content: '{}');

        self::assertResponseStatusCodeSame(415);
        $result = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringStartsWith('Send the body as JSON', $result['errors'][0]);
    }

    public function testRequestDatasetIsUsedAndSampleFilesStayUnchanged(): void
    {
        $dataDir = self::getContainer()->getParameter('app.sample_data_dir');
        $before = [md5_file($dataDir.'/employees.json'), md5_file($dataDir.'/tasks.json')];

        $result = $this->post((string) json_encode([
            'employees' => [['employeeId' => 7, 'skillLevel' => 2, 'hourlyRate' => 10]],
            'tasks' => [['taskId' => 3, 'skillLevel' => 1, 'estimation' => 2.5]],
        ]), 200);

        self::assertSame('request', $result['source']);
        self::assertSame([['taskId' => 3, 'employeeId' => 7]], $result['minCost']['assignments']);
        self::assertSame(25, $result['minCost']['totalCost']);
        self::assertArrayNotHasKey('lowerBound', $result['minCost']);
        self::assertSame(2.5, $result['minMakespan']['makespan']);
        self::assertSame(2.5, $result['minMakespan']['lowerBound']);
        self::assertTrue($result['minMakespan']['optimal']);
        self::assertSame($before, [md5_file($dataDir.'/employees.json'), md5_file($dataDir.'/tasks.json')]);
    }

    public function testEmptyListsAreARealDataset(): void
    {
        $result = $this->post('{"employees": [], "tasks": []}', 200);

        self::assertSame('request', $result['source']);
        self::assertSame('feasible', $result['status']);
        self::assertSame(0, $result['minCost']['makespan']);
    }

    public function testInfeasibleDatasetReturns200(): void
    {
        $result = $this->post((string) json_encode([
            'employees' => [['employeeId' => 1, 'skillLevel' => 1, 'hourlyRate' => 10]],
            'tasks' => [['taskId' => 1, 'skillLevel' => 2, 'estimation' => 1]],
        ]), 200);

        self::assertSame('infeasible', $result['status']);
        self::assertSame([1], $result['unassignableTaskIds']);
        self::assertNull($result['minCost']);
        self::assertNull($result['minMakespan']);
    }

    /**
     * @param list<string> $expectedErrors
     */
    #[DataProvider('invalidBodies')]
    public function testInvalidBodyReturns400(string $body, array $expectedErrors): void
    {
        $result = $this->post($body, 400);

        self::assertSame($expectedErrors, $result['errors']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function invalidBodies(): iterable
    {
        $both = 'Send both "employees" and "tasks", or an empty body to use the sample dataset.';

        yield 'malformed JSON' => ['{"employees": [', ['The body is not valid JSON.']];
        yield 'JSON list' => ['[1, 2]', ['The body must be a JSON object with "employees" and "tasks".']];
        yield 'only employees' => ['{"employees": []}', ['tasks: '.$both]];
        yield 'only tasks' => ['{"tasks": []}', ['employees: '.$both]];
        yield 'typo in key' => ['{"employees": [], "task": []}', ['Unknown key "task".']];
        yield 'extra key' => ['{"employees": [], "tasks": [], "foo": 1}', ['Unknown key "foo".']];
        yield 'null list' => ['{"employees": null, "tasks": []}', ['employees: This value should be of type array of employees.']];
        yield 'item not an object' => ['{"employees": [1], "tasks": []}', ['employees[0]: This value should be an object.']];
        yield 'invalid fields' => [
            '{"employees": [{"employeeId": 1.5, "skillLevel": 1, "hourlyRate": 10}], "tasks": [{"taskId": 1, "skillLevel": 1, "estimation": 1.125}]}',
            ['employees[0].employeeId: This value should be of type int.'],
        ];
        yield 'invalid values' => [
            '{"employees": [{"employeeId": 1, "skillLevel": 1}], "tasks": [{"taskId": 1, "skillLevel": 0, "estimation": 1.125}]}',
            [
                'employees[0].hourlyRate: This value should not be null.',
                'tasks[0].skillLevel: This value should be positive.',
                'tasks[0].estimation: This value should be a multiple of 0.01.',
            ],
        ];
        yield 'duplicate id' => [
            '{"employees": [], "tasks": [{"taskId": 1, "skillLevel": 1, "estimation": 1}, {"taskId": 1, "skillLevel": 1, "estimation": 2}]}',
            ['tasks[1].taskId: Duplicate taskId 1.'],
        ];
    }

    public function testOnlyPostIsAllowed(): void
    {
        $this->client->request('GET', '/api/assign-tasks');

        self::assertResponseStatusCodeSame(405);
    }

    /**
     * @return array<string, mixed>
     */
    private function post(string $body, int $expectedStatus): array
    {
        $this->client->request('POST', '/api/assign-tasks', server: ['CONTENT_TYPE' => 'application/json'], content: $body);

        self::assertResponseStatusCodeSame($expectedStatus);
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        return json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
