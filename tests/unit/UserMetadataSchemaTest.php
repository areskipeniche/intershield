<?php

declare(strict_types=1);

namespace Tests\Unit;

use AreskiPeniche\InterShield\Services\UserMetadataSchema;
use CodeIgniter\Test\CIUnitTestCase;

final class UserMetadataSchemaTest extends CIUnitTestCase
{
    private array $originalFields = [];
    private bool $originalAllowUnconfigured = true;

    protected function setUp(): void
    {
        parent::setUp();
        $config = config('InterShield');
        $this->originalFields = $config->userMetadataFields;
        $this->originalAllowUnconfigured = $config->allowUnconfiguredMetadata;
        $config->userMetadataFields = [
            'contact_email' => ['label' => 'E-mail de contato', 'type' => 'email', 'rules' => 'valid_email', 'required' => true],
            'department' => ['label' => 'Departamento', 'type' => 'select', 'options' => ['ops' => 'Operações']],
        ];
        $config->allowUnconfiguredMetadata = false;
    }

    protected function tearDown(): void
    {
        $config = config('InterShield');
        $config->userMetadataFields = $this->originalFields;
        $config->allowUnconfiguredMetadata = $this->originalAllowUnconfigured;
        parent::tearDown();
    }

    public function testRequiredAndConfiguredRulesAreValidated(): void
    {
        $schema = new UserMetadataSchema();
        self::assertArrayHasKey('contact_email', $schema->validate(['contact_email' => 'invalid']) );
        self::assertArrayHasKey('contact_email', $schema->validate([]));
        self::assertSame([], $schema->validate(['contact_email' => 'user@example.test', 'department' => 'ops']));
    }

    public function testUnknownFieldsAreRejectedWhenFreeMetadataIsDisabled(): void
    {
        self::assertArrayHasKey('new_field', (new UserMetadataSchema())->validate(['contact_email' => 'a@b.test', 'new_field' => 'value']));
    }

    public function testRequiredFieldCannotBeDeleted(): void
    {
        self::assertArrayHasKey('contact_email', (new UserMetadataSchema())->validate(['contact_email' => 'a@b.test'], ['contact_email']));
    }

    public function testSelectFieldRejectsValuesOutsideConfiguredOptions(): void
    {
        self::assertArrayHasKey('department', (new UserMetadataSchema())->validate([
            'contact_email' => 'user@example.test',
            'department' => 'admin',
        ]));
    }

    public function testInvalidAndNonStringMetadataKeysAreRejectedSafely(): void
    {
        $errors = (new UserMetadataSchema())->validate(['bad key' => 'value', 12 => 'numeric key']);
        self::assertArrayHasKey('metadata', $errors);
        self::assertArrayNotHasKey('12', $errors);
    }

    public function testTypeReturnsConfiguredTypeAndFallsBackForUnknownType(): void
    {
        $config = config('InterShield');
        $config->userMetadataFields['department']['type'] = 'select';
        $config->userMetadataFields['unknown_type'] = ['type' => 'color'];

        $schema = new UserMetadataSchema();
        self::assertSame('select', $schema->type('department'));
        self::assertSame('text', $schema->type('unknown_type'));
    }
}
