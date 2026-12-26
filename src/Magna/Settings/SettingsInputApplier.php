<?php

declare(strict_types=1);

namespace Magna\Settings;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Magna\Settings\Attributes\Secret;
use ReflectionNamedType;
use ReflectionProperty;
use TypeError;

/**
 * Applies untrusted key/value input (the management API) to a typed Settings
 * object.
 *
 * Each public property's declared type is its validation rule, so a wrong type
 * is a 422 naming the field instead of a TypeError (500) halfway through the
 * update. A secret property that receives the mask a GET returned means "keep
 * what is stored": echoing a masked payload back must never overwrite a real
 * secret with the literal mask.
 */
final class SettingsInputApplier
{
    /**
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    public function apply(Settings $settings, array $values): void
    {
        $properties = [];
        foreach ($values as $key => $value) {
            $property = $this->property($settings, (string) $key);

            if ($property === null || $this->isUnchangedSecret($property, $value)) {
                continue;
            }

            $properties[(string) $key] = $property;
        }

        $input = [];
        $rules = [];
        foreach ($properties as $key => $property) {
            $input[$key] = $this->normalise($property, $values[$key]);
            $rules['values.'.$key] = $this->rulesFor($property);
        }

        $validated = Validator::make(['values' => $input], $rules)->validate();

        foreach ($properties as $key => $property) {
            try {
                $settings->{$key} = $this->cast($property, $validated['values'][$key] ?? null);
            } catch (TypeError) {
                throw ValidationException::withMessages(['values.'.$key => 'The value has the wrong type.']);
            }
        }
    }

    private function property(Settings $settings, string $key): ?ReflectionProperty
    {
        if (! property_exists($settings, $key)) {
            return null;
        }

        $property = new ReflectionProperty($settings, $key);

        return $property->isPublic() && ! $property->isStatic() ? $property : null;
    }

    private function isUnchangedSecret(ReflectionProperty $property, mixed $value): bool
    {
        return $value === Settings::SECRET_MASK && $property->getAttributes(Secret::class) !== [];
    }

    /** A non-nullable string cannot hold the null that empty-string middleware produces. */
    private function normalise(ReflectionProperty $property, mixed $value): mixed
    {
        $type = $property->getType();

        if ($value === null && $type instanceof ReflectionNamedType && ! $type->allowsNull() && $type->getName() === 'string') {
            return '';
        }

        return $value;
    }

    /** @return list<string> */
    private function rulesFor(ReflectionProperty $property): array
    {
        $type = $property->getType();

        if (! $type instanceof ReflectionNamedType) {
            return ['present'];
        }

        $rules = [$type->allowsNull() ? 'nullable' : 'present'];

        $rules[] = match ($type->getName()) {
            'bool' => 'boolean',
            'int' => 'integer',
            'float' => 'numeric',
            'string' => 'string',
            'array' => 'array',
            default => 'present',
        };

        return $rules;
    }

    private function cast(ReflectionProperty $property, mixed $value): mixed
    {
        $type = $property->getType();

        if ($value === null || ! $type instanceof ReflectionNamedType) {
            return $value;
        }

        return match ($type->getName()) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'int' => is_numeric($value) ? (int) $value : $value,
            'float' => is_numeric($value) ? (float) $value : $value,
            default => $value,
        };
    }
}
