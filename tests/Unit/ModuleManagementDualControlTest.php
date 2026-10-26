<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\Module\ModuleStatusInfoDto;
use App\DTOs\Module\RequestModuleStateChangeDto;
use App\DTOs\Module\ReviewModuleStateChangeDto;
use App\Enums\ModuleRequestStatus;
use App\Enums\SystemModule;
use App\Models\ModuleActivationRequest;
use DateTimeImmutable;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test-Suite für Phase 1: Modulverwaltung & Technisches Vier-Augen-Prinzip (F-019)
 */
final class ModuleManagementDualControlTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testSystemModuleEnumProperties();
        $this->testModuleRequestStatusEnumProperties();
        $this->testModuleDtosAndModel();
        $this->testMigrationDialectsExistAndMatch();

        echo "[OK] ModuleManagementDualControlTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testSystemModuleEnumProperties(): void
    {
        $modules = SystemModule::cases();
        $this->assert(count($modules) === 7, 'Exakt 7 SystemModule definiert.');

        $expectedKeys = [
            'ticketing',
            'change_management',
            'cmdb',
            'irm',
            'knowledge_base',
            'reporting_csat',
            'status_page',
        ];

        foreach ($modules as $module) {
            $this->assert(in_array($module->value, $expectedKeys, true), "Modul-Key '{$module->value}' ist erwartet.");
            $this->assert(!empty($module->label()), "Label für '{$module->value}' darf nicht leer sein.");
            $this->assert(!empty($module->description()), "Description für '{$module->value}' darf nicht leer sein.");
            $this->assert(!empty($module->icon()), "Icon für '{$module->value}' darf nicht leer sein.");
            $this->assert($module->settingKey() === 'module.' . $module->value . '.enabled', "SettingKey für '{$module->value}' korrekt.");
            $this->assert($module->envKey() === 'MODULE_' . strtoupper($module->value) . '_ENABLED', "EnvKey für '{$module->value}' korrekt.");
        }
    }

    private function testModuleRequestStatusEnumProperties(): void
    {
        $pending = ModuleRequestStatus::PENDING;
        $approved = ModuleRequestStatus::APPROVED;
        $rejected = ModuleRequestStatus::REJECTED;

        $this->assert($pending->label() === 'Ausstehend (Vier-Augen-Prüfung)', 'Label für PENDING');
        $this->assert($pending->badgeClass() === 'badge-warning', 'Badge für PENDING');
        $this->assert($approved->label() === 'Genehmigt', 'Label für APPROVED');
        $this->assert($approved->badgeClass() === 'badge-success', 'Badge für APPROVED');
        $this->assert($rejected->label() === 'Abgelehnt', 'Label für REJECTED');
        $this->assert($rejected->badgeClass() === 'badge-danger', 'Badge für REJECTED');
    }

    private function testModuleDtosAndModel(): void
    {
        // 1. Request DTO
        $reqDto = new RequestModuleStateChangeDto(
            module: SystemModule::IRM,
            requestedState: true,
            reason: 'Einführung des Berechtigungsmanagements',
            requestedByUserId: 42,
            ipAddress: '127.0.0.1',
            userAgent: 'Mozilla/5.0'
        );
        $this->assert($reqDto->module === SystemModule::IRM, 'RequestDto Module stimmt');
        $this->assert($reqDto->requestedState === true, 'RequestDto requestedState stimmt');
        $this->assert($reqDto->requestedByUserId === 42, 'RequestDto requestedByUserId stimmt');

        // 2. Review DTO
        $revDto = new ReviewModuleStateChangeDto(
            requestId: 10,
            reviewerUserId: 99,
            decision: ModuleRequestStatus::APPROVED,
            comment: 'Freigabe erteilt',
            ipAddress: '127.0.0.1',
            userAgent: 'Mozilla/5.0'
        );
        $this->assert($revDto->requestId === 10, 'ReviewDto requestId stimmt');
        $this->assert($revDto->reviewerUserId === 99, 'ReviewDto reviewerUserId stimmt');
        $this->assert($revDto->decision === ModuleRequestStatus::APPROVED, 'ReviewDto decision stimmt');

        // 3. Status Info DTO
        $infoDto = new ModuleStatusInfoDto(
            module: SystemModule::TICKETING,
            isEnabled: false,
            isEnvOverridden: true,
            envValue: false,
            dbValue: true,
            hasPendingRequest: false
        );
        $this->assert($infoDto->isEnabled === false, 'StatusInfoDto isEnabled stimmt');
        $this->assert($infoDto->isEnvOverridden === true, 'StatusInfoDto isEnvOverridden stimmt');
        $this->assert($infoDto->envValue === false, 'StatusInfoDto envValue stimmt');

        // 4. Model
        $now = new DateTimeImmutable();
        $model = new ModuleActivationRequest(
            id: 1,
            module: SystemModule::IRM,
            requestedState: true,
            reason: 'Schrittweise Einführung',
            requestedByUserId: 42,
            status: ModuleRequestStatus::PENDING,
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: $now,
            updatedAt: $now,
            requesterName: 'Admin Alpha',
            reviewerName: null
        );
        $this->assert($model->id === 1, 'Model ID stimmt');
        $this->assert($model->module === SystemModule::IRM, 'Model Modul stimmt');
        $this->assert($model->status === ModuleRequestStatus::PENDING, 'Model Status stimmt');
        $this->assert($model->requesterName === 'Admin Alpha', 'Model RequesterName stimmt');
    }

    private function testMigrationDialectsExistAndMatch(): void
    {
        $rootDir = dirname(__DIR__, 2);
        $mysqlFile  = $rootDir . '/database/migrations/mysql/035_create_module_management_and_dual_control.sql';
        $pgsqlFile  = $rootDir . '/database/migrations/pgsql/035_create_module_management_and_dual_control.sql';
        $sqlsrvFile = $rootDir . '/database/migrations/sqlsrv/035_create_module_management_and_dual_control.sql';
        $rootFile   = $rootDir . '/database/migrations/035_create_module_management_and_dual_control.sql';

        $this->assert(file_exists($rootFile), 'Root migration 035 existiert');
        $this->assert(file_exists($mysqlFile), 'MySQL migration 035 existiert');
        $this->assert(file_exists($pgsqlFile), 'PgSQL migration 035 existiert');
        $this->assert(file_exists($sqlsrvFile), 'SQLServer migration 035 existiert');

        $rootContent = (string) file_get_contents($rootFile);
        $this->assert(str_contains($rootContent, 'module_activation_requests'), 'Root migration enthält module_activation_requests');
        $this->assert(str_contains($rootContent, 'system.modules.manage'), 'Root migration enthält Berechtigung');
        $this->assert(str_contains($rootContent, 'module.ticketing.enabled'), 'Root migration enthält Standard-Setting');
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: $message");
        }
    }
}
