<?php

declare(strict_types=1);

namespace Magna\Settings;

use Illuminate\Support\Facades\DB;
use Magna\Settings\Events\SettingsSaved;
use Magna\Settings\Exceptions\SettingsNotLoadedException;
use ReflectionClass;
use ReflectionProperty;

class SettingsRepository
{
    public function __construct(
        private readonly SettingValueCodec $codec,
        private readonly SettingsChangeLogger $changeLogger,
        private readonly SettingsCache $cache,
    ) {}

    public function hydrate(Settings $instance): void
    {
        $group = $instance::group();
        $stored = $this->storedValues($group);
        $ref = new ReflectionClass($instance);

        foreach ($ref->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
            $key = $prop->getName();

            if (! array_key_exists($key, $stored)) {
                continue;
            }

            $prop->setValue($instance, $this->codec->decode($prop, $stored[$key]));
        }

        $instance->markSynced($this->currentValues($instance, $ref));
    }

    public function persist(Settings $instance): void
    {
        $group = $instance::group();
        $ref = new ReflectionClass($instance);

        // Read from the table, never the cached snapshot: both the refusal and
        // the choice of rows to write depend on what is there right now.
        $stored = $this->freshValues($group);

        $synced = $instance->syncedValues();

        if ($synced === null && $stored !== []) {
            throw SettingsNotLoadedException::for($instance);
        }

        $before = $this->auditSnapshot($stored, $ref);

        foreach ($this->propertiesToWrite($instance, $ref, $stored) as $prop) {
            Setting::updateOrCreate(
                ['group' => $group, 'key' => $prop->getName()],
                ['value' => $this->codec->encode($prop, $prop->getValue($instance))],
            );
        }

        $instance->markSynced($this->currentValues($instance, $ref));
        // A rolled-back write is not stored, so a retry must write it again.
        DB::afterRollBack(static fn () => $instance->markSynced($synced));
        $this->cache->forget($group);

        $after = $this->auditSnapshot($this->freshValues($group), $ref);
        $this->changeLogger->log($group, $before, $after);

        // After the cache is busted, so a listener that re-reads the group
        // sees what was just written rather than the snapshot it replaced.
        event(new SettingsSaved($group));
    }

    /**
     * The properties a save has to write: those that differ from what this
     * object last synced, and those the group has no row for yet. An untouched
     * property is skipped so that saving one field can neither revert a newer
     * value nor re-encrypt, and so risk losing, a secret nobody edited.
     *
     * @param  ReflectionClass<covariant Settings>  $ref
     * @param  array<string, mixed>  $stored
     * @return list<ReflectionProperty>
     */
    private function propertiesToWrite(Settings $instance, ReflectionClass $ref, array $stored): array
    {
        $synced = $instance->syncedValues() ?? [];

        return array_values(array_filter(
            $ref->getProperties(ReflectionProperty::IS_PUBLIC),
            static function (ReflectionProperty $prop) use ($instance, $synced, $stored): bool {
                $key = $prop->getName();

                return ! array_key_exists($key, $stored)
                    || ! array_key_exists($key, $synced)
                    || $synced[$key] !== $prop->getValue($instance);
            },
        ));
    }

    /**
     * @param  ReflectionClass<covariant Settings>  $ref
     * @return array<string, mixed>
     */
    private function currentValues(Settings $instance, ReflectionClass $ref): array
    {
        $values = [];

        foreach ($ref->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
            // A typed property without a default has no value until somebody
            // assigns one, and reading it would throw.
            if ($prop->isInitialized($instance)) {
                $values[$prop->getName()] = $prop->getValue($instance);
            }
        }

        return $values;
    }

    /** @return array<string, mixed> */
    private function storedValues(string $group): array
    {
        return $this->cache->remember($group, fn (): array => $this->freshValues($group));
    }

    /** @return array<string, mixed> */
    private function freshValues(string $group): array
    {
        return Setting::query()
            ->where('group', $group)
            ->get()
            ->mapWithKeys(fn (Setting $s): array => [$s->key => $s->value])
            ->all();
    }

    /**
     * Masked snapshot of a settings group's current values, for audit logging.
     *
     * @param  array<string, mixed>  $stored
     * @param  ReflectionClass<covariant Settings>  $ref
     * @return array<string, mixed>
     */
    private function auditSnapshot(array $stored, ReflectionClass $ref): array
    {
        $result = [];

        foreach ($ref->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
            $key = $prop->getName();

            if ($this->codec->isSecret($prop)) {
                $result[$key] = '[secret]';
            } elseif (array_key_exists($key, $stored)) {
                $result[$key] = $stored[$key];
            }
        }

        return $result;
    }
}
