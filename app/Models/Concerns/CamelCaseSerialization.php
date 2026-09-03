<?php

namespace App\Models\Concerns;

/**
 * Serializes model attributes exactly like the Node backend's Sequelize
 * models:
 *  - attribute keys come out camelCase (first_name → firstName) because the
 *    Sequelize model definitions used camelCase attribute names
 *  - timestamps come out as ISO-8601 UTC with millisecond precision
 *    ("2024-05-01T10:00:00.000Z" — JS Date.toISOString() format)
 *  - nested relations keep the JSON keys Sequelize used ("User", "Class",
 *    "Subject", ...), configured per model via jsonRelationMap()
 */
trait CamelCaseSerialization
{
    /**
     * Relation method name => JSON key name, matching the Sequelize include
     * aliases the old API emitted.
     *
     * @return array<string, string>
     */
    protected function jsonRelationMap(): array
    {
        return [];
    }

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d\TH:i:s.v\Z');
    }

    public function toArray(): array
    {
        $array = parent::toArray();
        $array = $this->camelizeKeys($array);

        foreach ($this->jsonRelationMap() as $from => $to) {
            if (array_key_exists($from, $array)) {
                $array[$to] = $array[$from];
                if ($from !== $to) {
                    unset($array[$from]);
                }
            }
        }

        return $array;
    }

    private function camelizeKeys(array $array): array
    {
        $result = [];
        foreach ($array as $key => $value) {
            // Only snake_case keys get camelized. Keys that are already
            // camelCase (relation names like "User", "classTeacher", or a
            // nested model's already-mapped relation keys) are preserved
            // verbatim — otherwise "User" would be re-lowercased to "user"
            // when a parent model recurses into a nested relation.
            if (str_contains((string) $key, '_')) {
                $key = lcfirst(str_replace('_', '', ucwords((string) $key, '_')));
            }
            if (is_array($value)) {
                $value = $this->camelizeKeys($value);
            }
            $result[$key] = $value;
        }

        return $result;
    }
}
