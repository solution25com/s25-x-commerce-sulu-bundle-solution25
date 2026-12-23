<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tool;

final class ArgumentValidator
{
    /**
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    public function validate(mixed $arguments, array $schema): array
    {
        if (null === $arguments || [] === $arguments) {
            $arguments = [];
        } elseif (!\is_array($arguments) || array_is_list($arguments)) {
            throw new ToolException(ToolException::INVALID_ARGUMENTS, 'The arguments must be an object.');
        }

        /** @var array<string, array<string, mixed>> $properties */
        $properties = (array) ($schema['properties'] ?? []);
        $errors = [];
        $valid = [];

        if (false === ($schema['additionalProperties'] ?? true)) {
            foreach (array_diff(array_keys($arguments), array_keys($properties)) as $unknown) {
                $errors[(string) $unknown] = 'is not a known argument';
            }
        }

        foreach ($properties as $name => $property) {
            if (!\array_key_exists($name, $arguments) || null === $arguments[$name]) {
                if (\array_key_exists('default', $property)) {
                    $valid[$name] = $property['default'];
                }

                continue;
            }

            $error = $this->check($arguments[$name], $property, $value);
            if (null !== $error) {
                $errors[$name] = $error;
                continue;
            }

            $valid[$name] = $value;
        }

        foreach ($schema['required'] ?? [] as $name) {
            if (!isset($valid[$name]) && !isset($errors[$name])) {
                $errors[$name] = 'is required';
            }
        }

        if ([] === $errors && isset($schema['anyOf'])) {
            $satisfied = false;
            foreach ($schema['anyOf'] as $option) {
                if ([] === array_diff($option['required'] ?? [], array_keys($valid))) {
                    $satisfied = true;
                    break;
                }
            }

            if (!$satisfied) {
                $names = array_map(
                    static fn (array $option): string => implode(' + ', $option['required'] ?? []),
                    $schema['anyOf']
                );
                $errors['arguments'] = 'need one of: ' . implode(', ', $names);
            }
        }

        if ([] !== $errors) {
            throw new ToolException(
                ToolException::INVALID_ARGUMENTS,
                implode('; ', array_map(
                    static fn (string $name, string $error): string => $name . ' ' . $error,
                    array_keys($errors),
                    $errors
                )) . '.',
                $errors,
            );
        }

        return $valid;
    }

    /**
     * @param array<string, mixed> $property
     */
    private function check(mixed $input, array $property, mixed &$value): ?string
    {
        $value = $input;

        switch ($property['type'] ?? null) {
            case 'string':
                if (!\is_string($input)) {
                    return 'must be a string';
                }

                $value = trim($input);
                $length = mb_strlen($value);

                if (isset($property['minLength']) && $length < $property['minLength']) {
                    return 0 === $length
                        ? 'must not be empty'
                        : \sprintf('must be at least %d characters', $property['minLength']);
                }

                if (isset($property['maxLength']) && $length > $property['maxLength']) {
                    return \sprintf('must be at most %d characters', $property['maxLength']);
                }

                if ('email' === ($property['format'] ?? null) && false === filter_var($value, \FILTER_VALIDATE_EMAIL)) {
                    return 'must be an e-mail address';
                }

                break;
            case 'integer':
                if (\is_string($input) && preg_match('/^-?\d+$/', $input)) {
                    $value = (int) $input;
                } elseif (!\is_int($input)) {
                    return 'must be a whole number';
                }

                if (isset($property['minimum']) && $value < $property['minimum']) {
                    return \sprintf('must be at least %d', $property['minimum']);
                }

                if (isset($property['maximum']) && $value > $property['maximum']) {
                    return \sprintf('must be at most %d', $property['maximum']);
                }

                break;
            case 'boolean':
                if (!\is_bool($input)) {
                    return 'must be true or false';
                }

                break;
        }

        if (isset($property['enum']) && !\in_array($value, $property['enum'], true)) {
            return 'must be one of: ' . implode(', ', array_map(
                static fn (mixed $option): string => var_export($option, true),
                $property['enum']
            ));
        }

        if (\array_key_exists('const', $property) && $value !== $property['const']) {
            return 'must be ' . var_export($property['const'], true);
        }

        return null;
    }
}
