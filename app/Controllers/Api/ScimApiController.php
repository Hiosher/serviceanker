<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use App\Exceptions\ScimException;
use App\Models\ScimApiToken;
use App\Services\ScimProvisioningService;
use Throwable;

final readonly class ScimApiController
{
    public function __construct(
        private ScimProvisioningService $scimService
    ) {}

    public function serviceProviderConfig(Request $request): void
    {
        try {
            $baseUrl = $this->getBaseUrl($request);
            $data = $this->scimService->getServiceProviderConfig($baseUrl);
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function schemas(Request $request): void
    {
        try {
            $data = $this->scimService->getSchemas();
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function schema(Request $request, string $id): void
    {
        try {
            $data = $this->scimService->getSchema($id);
            if ($data === null) {
                throw new ScimException(Translator::trans('admin_settings.scim.api.schema_not_found', ['id' => $id]), 404);
            }
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function resourceTypes(Request $request): void
    {
        try {
            $baseUrl = $this->getBaseUrl($request);
            $data = $this->scimService->getResourceTypes($baseUrl);
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function resourceType(Request $request, string $id): void
    {
        try {
            $baseUrl = $this->getBaseUrl($request);
            $data = $this->scimService->getResourceType($id, $baseUrl);
            if ($data === null) {
                throw new ScimException(Translator::trans('admin_settings.scim.api.resource_type_not_found', ['id' => $id]), 404);
            }
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function listUsers(Request $request): void
    {
        try {
            $this->authenticate($request);
            $baseUrl    = $this->getBaseUrl($request);
            $filter     = $request->query('filter');
            $startIndex = (int) $request->query('startIndex', 1);
            $count      = (int) $request->query('count', 20);

            $data = $this->scimService->listUsers(
                filter:     is_string($filter) ? $filter : null,
                startIndex: $startIndex,
                count:      $count,
                baseUrl:    $baseUrl
            );
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function getUser(Request $request, string|int $id): void
    {
        try {
            $this->authenticate($request);
            $baseUrl = $this->getBaseUrl($request);
            $data = $this->scimService->getUser((int) $id, $baseUrl);
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function createUser(Request $request): void
    {
        try {
            $token = $this->authenticate($request);
            $baseUrl = $this->getBaseUrl($request);
            $payload = $this->getRequestPayload($request);

            $data = $this->scimService->createUser($payload, $baseUrl, $token->createdByUserId, $request->ip(), $request->userAgent());
            $location = $data['meta']['location'] ?? "{$baseUrl}/api/scim/v2/Users/{$data['id']}";

            Response::scim($data, 201, ['Location' => (string) $location]);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function updateUser(Request $request, string|int $id): void
    {
        try {
            $token = $this->authenticate($request);
            $baseUrl = $this->getBaseUrl($request);
            $payload = $this->getRequestPayload($request);

            $data = $this->scimService->updateUser((int) $id, $payload, $baseUrl, $token->createdByUserId, $request->ip(), $request->userAgent());
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function patchUser(Request $request, string|int $id): void
    {
        try {
            $token = $this->authenticate($request);
            $baseUrl = $this->getBaseUrl($request);
            $payload = $this->getRequestPayload($request);

            $data = $this->scimService->patchUser((int) $id, $payload, $baseUrl, $token->createdByUserId, $request->ip(), $request->userAgent());
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function deleteUser(Request $request, string|int $id): void
    {
        try {
            $token = $this->authenticate($request);
            $this->scimService->deleteUser((int) $id, $token->createdByUserId, $request->ip(), $request->userAgent());
            Response::noContent();
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function listGroups(Request $request): void
    {
        try {
            $this->authenticate($request);
            $baseUrl    = $this->getBaseUrl($request);
            $filter     = $request->query('filter');
            $startIndex = (int) $request->query('startIndex', 1);
            $count      = (int) $request->query('count', 20);

            $data = $this->scimService->listGroups(
                filter:     is_string($filter) ? $filter : null,
                startIndex: $startIndex,
                count:      $count,
                baseUrl:    $baseUrl
            );
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    public function getGroup(Request $request, string|int $id): void
    {
        try {
            $this->authenticate($request);
            $baseUrl = $this->getBaseUrl($request);
            $data = $this->scimService->getGroup((int) $id, $baseUrl);
            Response::scim($data, 200);
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    private function authenticate(Request $request): ScimApiToken
    {
        $header = $request->header('Authorization')
            ?? $request->server('HTTP_AUTHORIZATION')
            ?? $request->server('REDIRECT_HTTP_AUTHORIZATION');

        if ($header === null && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            $header = $headers['Authorization'] ?? $headers['authorization'] ?? null;
        }

        return $this->scimService->authenticateBearer($header);
    }

    private function getBaseUrl(Request $request): string
    {
        $configured = rtrim((string) \App\Core\Env::get('APP_URL', ''), '/');
        if ($configured !== '') {
            return $configured;
        }

        return $request->scheme() . '://' . $request->host();
    }

    /**
     * @return array<string, mixed>
     */
    private function getRequestPayload(Request $request): array
    {
        $post = $request->post();
        if (is_array($post) && !empty($post)) {
            return $post;
        }

        $raw = file_get_contents('php://input');
        if ($raw !== false && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function handleException(Throwable $e): void
    {
        if ($e->getMessage() === 'SCIM_RESPONSE_EMITTED') {
            throw $e;
        }
        if ($e instanceof ScimException) {
            Response::scim($e->toScimError(), $e->getCode());
        }
        Response::scim([
            'schemas' => ['urn:ietf:params:scim:api:messages:2.0:Error'],
            'detail'  => Translator::trans('admin_settings.scim.api.internal_error'),
            'status'  => '500',
        ], 500);
    }
}
