<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;

final class ShieldAdminViewTest extends CIUnitTestCase
{
    public function testProfileViewRendersAndEscapesMetadata(): void
    {
        $html = view('AreskiPeniche\\InterShield\\Views\\shield_admin\\profile', [
            'user' => (object) ['username' => '<script>alert(1)</script>', 'email' => 'person@example.test'],
            'metadata' => ['department' => '<Finance>'],
            'metadataFields' => [],
        ]);

        self::assertStringContainsString('name="metadata[department]"', $html);
        self::assertStringContainsString('&lt;Finance&gt;', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('name="new_metadata_key"', $html);
    }

    public function testNewUserFormRendersSelectableGroupsPermissionsAndMetadata(): void
    {
        $user = new class {
            public int $id = 0;
            public string $username = 'new-user';

            public function getGroups(): array
            {
                return [];
            }

            public function getPermissions(): array
            {
                return [];
            }
        };

        $html = view('AreskiPeniche\\InterShield\\Views\\shield_admin\\user_form', [
            'user' => $user,
            'groups' => ['support'],
            'permissions' => ['reports.view'],
            'metadata' => ['office' => 'Rio'],
            'metadataFields' => [],
            'isNew' => true,
        ]);

        self::assertStringContainsString('name="groups[]" value="support"', $html);
        self::assertStringContainsString('name="permissions[]" value="reports.view"', $html);
        self::assertStringContainsString('name="metadata[office]"', $html);
        self::assertStringContainsString('name="new_metadata_value"', $html);
        self::assertStringContainsString('type="password" class="form-control ', $html);
        self::assertStringContainsString('name="password" required', $html);
    }

    public function testConfiguredMetadataFieldsRenderTheirConfiguredTypesAndLabels(): void
    {
        $config = config('InterShield');
        $oldFields = $config->userMetadataFields;
        $oldAllowUnconfigured = $config->allowUnconfiguredMetadata;
        $config->userMetadataFields = [
            'department' => ['label' => 'Área', 'type' => 'select', 'options' => ['ops' => 'Operações']],
            'unknown_type' => ['label' => 'Tipo desconhecido', 'type' => 'color'],
        ];
        $config->allowUnconfiguredMetadata = false;
        try {
            $html = view('AreskiPeniche\\InterShield\\Views\\shield_admin\\profile', [
                'user' => (object) ['username' => 'person', 'email' => 'person@example.test'],
                'metadata' => ['department' => 'ops'],
                'metadataFields' => $config->userMetadataFields,
            ]);
            self::assertStringContainsString('Área', $html);
            self::assertStringContainsString('<select class="form-select ', $html);
            self::assertStringContainsString('value="ops" selected', $html);
            self::assertStringContainsString('type="text" name="metadata[unknown_type]"', $html);
            self::assertStringNotContainsString('name="new_metadata_key"', $html);
        } finally {
            $config->userMetadataFields = $oldFields;
            $config->allowUnconfiguredMetadata = $oldAllowUnconfigured;
        }
    }

    public function testUserFormShowsValidationErrorsBesideFields(): void
    {
        $user = new class {
            public int $id = 0;
            public string $username = '';
            public function getGroups(): array { return []; }
            public function getPermissions(): array { return []; }
        };
        $html = view('AreskiPeniche\\InterShield\\Views\\shield_admin\\user_form', [
            'user' => $user, 'groups' => [], 'permissions' => [], 'metadata' => [], 'metadataFields' => [], 'isNew' => true,
            'validationErrors' => ['username' => '<Invalid username>', 'email' => 'Informe um e-mail válido.'],
        ]);

        self::assertStringContainsString('is-invalid', $html);
        self::assertStringContainsString('&lt;Invalid username&gt;', $html);
        self::assertStringContainsString('Informe um e-mail válido.', $html);
    }

    public function testExistingUserFormShowsAuthenticationDetails(): void
    {
        $user = new class {
            public int $id = 9;
            public string $username = 'staff';
            public string $email = 'staff@example.test';
            public function getGroups(): array { return []; }
            public function getPermissions(): array { return []; }
        };
        $html = view('AreskiPeniche\\InterShield\\Views\\shield_admin\\user_form', [
            'user' => $user, 'groups' => [], 'permissions' => [], 'metadata' => [], 'metadataFields' => [], 'isNew' => false,
            'accountDetails' => ['lastLogin' => '2026-12-01', 'authenticationMethods' => ['E-mail e senha'], 'pendingShieldAction' => true, 'requiresPasswordReset' => true],
        ]);

        self::assertStringContainsString('Conta e autenticação', $html);
        self::assertStringContainsString('E-mail e senha', $html);
        self::assertStringContainsString('2026-12-01', $html);
        self::assertStringContainsString('Sim', $html);
    }

    public function testAccessViewSupportsReadOnlyAndAdministrativeModes(): void
    {
        $data = [
            'groups' => ['support' => ['title' => 'Support', 'description' => 'Help desk']],
            'permissions' => ['reports.view' => 'View reports'],
            'matrix' => ['support' => ['reports.view']],
            'defaultGroup' => 'support',
        ];

        $readOnly = view('AreskiPeniche\\InterShield\\Views\\shield_admin\\access', $data + ['canManageAccess' => false]);
        self::assertStringContainsString('Support', $readOnly);
        self::assertStringNotContainsString('access/groups/save', $readOnly);

        $editable = view('AreskiPeniche\\InterShield\\Views\\shield_admin\\access', $data + ['canManageAccess' => true]);
        self::assertStringContainsString('access/groups/save', $editable);
        self::assertStringContainsString('access/permissions/save', $editable);
        self::assertStringContainsString('reports.view', $editable);
    }

    public function testUserListDisablesSelfActionsAndProtectsPrivilegedAccountControls(): void
    {
        $makeUser = static function (int $id, string $username, int $active): object {
            return new class($id, $username, $active) {
                public function __construct(public int $id, public string $username, public int $active)
                {
                }

                public string $email = 'person@example.test';

                public function getGroups(): array
                {
                    return ['support'];
                }
            };
        };

        $pager = new class {
            public function links(string $group): string
            {
                return '<nav data-group="' . esc($group) . '">Pages</nav>';
            }
        };

        $html = view('AreskiPeniche\\InterShield\\Views\\shield_admin\\users', [
            'filters' => ['q' => 'person', 'group' => 'support', 'status' => 'active'],
            'groups' => ['support' => ['title' => 'Support']],
            'users' => [$makeUser(1, 'current', 1), $makeUser(2, 'protected', 0)],
            'protectedUserIds' => ['2'],
            'currentUserId' => 1,
            'magicLinksEnabled' => false,
            'pager' => $pager,
        ]);

        self::assertStringContainsString('name="q" value="person"', $html);
        self::assertStringContainsString('name="group"', $html);
        self::assertStringContainsString('disabled', $html);
        self::assertStringContainsString('bi-shield-lock', $html);
        self::assertStringContainsString('intershield.users.preferences', $html);
        self::assertStringContainsString('data-column-toggle="email"', $html);
        self::assertStringContainsString('id="bulk-users-form"', $html);
        self::assertStringContainsString('Importar usuários CSV', $html);
        self::assertStringContainsString('<nav data-group="users">Pages</nav>', $html);
        self::assertStringNotContainsString('href="http://example.com/admin/shield/users/2"', $html);
    }
}
