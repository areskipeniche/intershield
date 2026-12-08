<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Services;

/** Provides field definitions and validation for the extensible user metadata. */
final class UserMetadataSchema
{
    public const TYPES = ['text', 'email', 'url', 'tel', 'number', 'date', 'textarea', 'select'];

    /** @return array<string, array<string, mixed>> */
    public function fields(): array
    {
        return (array) config('InterShield')->userMetadataFields;
    }

    /** @return array<string, string> validation errors, keyed by metadata field */
    public function validate(array $values, array $deleted = []): array
    {
        $config = config('InterShield');
        $fields = $this->fields();
        $errors = [];
        $rules = [];
        $data = [];

        foreach ($values as $key => $value) {
            if (! is_string($key)) continue;
            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,99}$/', $key)) {
                $errors['metadata'] = 'A chave de metadado informada é inválida.';
                continue;
            }
            if (! isset($fields[$key]) && ! $config->allowUnconfiguredMetadata) {
                $errors[$key] = 'Este campo não está configurado.';
                continue;
            }
            $data[$key] = is_scalar($value) || $value === null ? (string) $value : '';
        }

        foreach ($fields as $key => $definition) {
            $isDeleted = in_array($key, $deleted, true);
            $value = $data[$key] ?? '';
            if (($definition['required'] ?? false) && ($isDeleted || trim($value) === '')) {
                $errors[$key] = 'Este campo é obrigatório.';
                continue;
            }
            if ($isDeleted || trim($value) === '') continue;
            $fieldRules = $definition['rules'] ?? [];
            if (is_string($fieldRules)) $fieldRules = $fieldRules === '' ? [] : explode('|', $fieldRules);
            if (($definition['type'] ?? 'text') === 'select') {
                $options = (array) ($definition['options'] ?? []);
                $optionValues = array_map('strval', array_keys($options));
                if (! in_array($value, $optionValues, true)) {
                    $errors[$key] = 'Selecione uma opção válida.';
                    continue;
                }
            }
            $rules[$key] = ['label' => $definition['label'] ?? $key, 'rules' => $fieldRules];
        }

        if ($rules !== []) {
            $validation = service('validation');
            $validation->reset();
            $validation->setRules($rules);
            if (! $validation->run($data)) $errors += $validation->getErrors();
        }

        return $errors;
    }

    public function type(string $key): string
    {
        $type = (string) ($this->fields()[$key]['type'] ?? 'text');
        return in_array($type, self::TYPES, true) ? $type : 'text';
    }
}
