<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Exception\InvalidDatasetException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Returns request errors on /api/ routes as {"errors": ["path: message", ...]}:
 * 400 for an invalid body, 415 for a body that is not sent as JSON.
 *
 * #[MapRequestPayload] reports validation failures and malformed JSON as HTTP exceptions,
 * and lets the serializer's ExtraAttributesException (unknown keys) through as a 500.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION)]
final class ApiRequestExceptionListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $throwable = $event->getThrowable();
        if ($throwable instanceof UnsupportedMediaTypeHttpException) {
            $invalid = InvalidDatasetException::unsupportedContentType();
            $status = Response::HTTP_UNSUPPORTED_MEDIA_TYPE;
        } else {
            $invalid = $this->toInvalidDataset($throwable);
            $status = Response::HTTP_BAD_REQUEST;
        }
        if (null === $invalid) {
            return;
        }

        $event->setResponse(
            new JsonResponse(['errors' => $invalid->errors], $status)
                ->setEncodingOptions(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    private function toInvalidDataset(\Throwable $throwable): ?InvalidDatasetException
    {
        for ($current = $throwable; null !== $current; $current = $current->getPrevious()) {
            if ($current instanceof InvalidDatasetException) {
                return $current;
            }
            if ($current instanceof ValidationFailedException) {
                return InvalidDatasetException::fromViolations($current->getViolations());
            }
            if ($current instanceof ExtraAttributesException) {
                return InvalidDatasetException::fromExtraAttributes($current);
            }
        }

        if ($throwable instanceof BadRequestHttpException && $throwable->getPrevious() instanceof UnexpectedValueException) {
            return InvalidDatasetException::invalidJson();
        }

        return null;
    }
}
