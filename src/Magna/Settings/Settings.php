<?php

declare(strict_types=1);

namespace Magna\Settings;

use Illuminate\Support\Str;
use Magna\Settings\Attributes\Secret;
use Magna\Settings\Exceptions\SettingsNotLoadedException;
use ReflectionClass;
use ReflectionProperty;

/**
 * A typed, admin-editable settings group.
 *
 * Read and change one through get():
 *
 *     $settings = AcmeSettings::get();
 *     $settings->endpoint = 'https://example.com';
 *     $settings->save();
 *
 * `new AcmeSettings`, or one resolved from the container, has class defaults, not
 * what is stored. That is fine as a read-only fallback, and fine for the first
 * save of a group with no rows, but save() refuses such an object once the
 * group has rows: it would replace every stored value with a default.
 *
 * @phpstan-consistent-constructor
 */
abstract class Settings
{
    /**
     * The values this object last read from or wrote to storage, or null when
     * it has done neither. Private, so it is never a setting of its own.
     *
     * @var array<string, mixed>|null
     */
    private ?array $syncedValues = null;

    /** What toArray(maskSecrets: true) shows in place of a secret's value. */
    public const SECRET_MASK = '[secret]';

    public static function group(): string
    {
        return Str::snake(str_replace('Settings', '', class_basename(static::class)));
    }

    public static function get(): static
    {
        $instance = new static;
        /** @var SettingsRepository $repo */
        $repo = app(SettingsRepository::class);
        $repo->hydrate($instance);

        return $instance;
    }

    /**
     * Stores the fields that changed since get() or the last save(), plus any
     * field the group has no row for yet. The rest are left alone, so a value
     * somebody else saved in the meantime survives.
     *
     * @throws SettingsNotLoadedException when the object never came from get()
     *                                    and the group already has saved values
     */
    public function save(): void
    {
        /** @var SettingsRepository $repo */
        $repo = app(SettingsRepository::class);
        $repo->persist($this);
    }

    /**
     * @internal for SettingsRepository
     *
     * @return array<string, mixed>|null null when this object was never loaded
     */
    public function syncedValues(): ?array
    {
        return $this->syncedValues;
    }

    /**
     * @internal for SettingsRepository
     *
     * @param  array<string, mixed>|null  $values
     */
    public function markSynced(?array $values): void
    {
        $this->syncedValues = $values;
    }

    /**
     * Returns all public properties as an array. Secret properties are
     * masked to '[secret]' when $maskSecrets is true.
     *
     * @return array<string, mixed>
     */
    public function toArray(bool $maskSecrets = false): array
    {
        $result = [];
        $ref = new ReflectionClass($this);

        foreach ($ref->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
            $key = $prop->getName();
            $isSecret = $prop->getAttributes(Secret::class) !== [];

            if ($maskSecrets && $isSecret) {
                $result[$key] = self::SECRET_MASK;
            } else {
                /** @var mixed $value */
                $value = $prop->getValue($this);
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
