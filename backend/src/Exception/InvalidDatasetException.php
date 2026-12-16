<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * A dataset that cannot be used. Every factory method formats errors as "path: message",
 * so the HTTP endpoint and the CLI report problems in the same words.
 */
final class InvalidDatasetException extends \RuntimeException
{
    /**
     * @param list<string> $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid dataset: '.implode('; ', $errors));
    }

    public static function fromViolations(ConstraintViolationListInterface $violations): self
    {
        $errors = [];
        foreach ($violations as $violation) {
            $errors[] = self::format($violation->getPropertyPath(), self::describeTypes((string) $violation->getMessage()));
        }

        return new self($errors);
    }

    public static function fromDenormalizationErrors(PartialDenormalizationException $exception): self
    {
        return new self(array_values(array_map(
            static fn (NotNormalizableValueException $error) => self::format(
                (string) $error->getPath(),
                self::describeTypes(\sprintf('This value should be of type %s.', implode('|', $error->getExpectedTypes() ?? ['unknown']))),
            ),
            $exception->getNotNormalizableValueErrors(),
        )));
    }

    /**
     * A numeric "unknown key" means a list was sent where an object was expected,
     * for example [1] as an employee, or a JSON list as the whole body.
     */
    public static function fromExtraAttributes(ExtraAttributesException $exception): self
    {
        $errors = [];
        foreach ($exception->getExtraAttributes() as $attribute) {
            if (1 === preg_match('/^(?:(.*)\.)?\d+$/', (string) $attribute, $match)) {
                $parent = $match[1] ?? '';
                $errors[] = '' === $parent
                    ? 'The body must be a JSON object with "employees" and "tasks".'
                    : self::format($parent, 'This value should be an object.');
            } else {
                $errors[] = \sprintf('Unknown key "%s".', $attribute);
            }
        }

        return new self(array_values(array_unique($errors)));
    }

    public static function unsupportedContentType(): self
    {
        return new self(['Send the body as JSON with the header "Content-Type: application/json", or send an empty body to use the sample dataset.']);
    }

    public static function invalidJson(): self
    {
        return new self(['The body is not valid JSON.']);
    }

    /**
     * Replaces request class names in type errors with words a client understands.
     */
    private static function describeTypes(string $message): string
    {
        return strtr($message, [
            'App\\Request\\EmployeeRequest[]' => 'array of employees',
            'App\\Request\\TaskRequest[]' => 'array of tasks',
            'App\\Request\\EmployeeRequest' => 'object',
            'App\\Request\\TaskRequest' => 'object',
        ]);
    }

    private static function format(string $path, string $message): string
    {
        return '' === $path ? $message : $path.': '.$message;
    }
}
