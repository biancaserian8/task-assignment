<?php

declare(strict_types=1);

namespace App\Controller;

use App\Request\AssignTasksRequest;
use App\Service\DatasetLoaderService;
use App\Service\TaskAssignmentService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class AssignTasksController
{
    public function __construct(
        private DatasetLoaderService $datasetLoader,
        private TaskAssignmentService $taskAssignment,
    ) {
    }

    /**
     * An empty body gives a null request, which selects the sample dataset.
     * Invalid bodies are turned into 400 responses by ApiRequestExceptionListener.
     */
    #[Route('/api/assign-tasks', name: 'api_assign_tasks', methods: ['POST'])]
    public function __invoke(
        #[MapRequestPayload(
            acceptFormat: 'json',
            serializationContext: AssignTasksRequest::SERIALIZATION_CONTEXT,
            validationFailedStatusCode: 400,
        )]
        ?AssignTasksRequest $request = null,
    ): JsonResponse {
        [$dataset, $source] = $this->datasetLoader->fromRequest($request);

        return new JsonResponse($this->taskAssignment->assign($dataset, $source))
            ->setEncodingOptions(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
