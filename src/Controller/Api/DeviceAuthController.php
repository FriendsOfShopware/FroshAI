<?php declare(strict_types=1);

namespace Frosh\AI\Controller\Api;

use Frosh\AI\Auth\ChatGptAuthService;
use Frosh\AI\Exception\AiException;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class DeviceAuthController extends AbstractController
{
    public function __construct(
        private readonly ChatGptAuthService $chatGptAuth,
        private readonly SystemConfigService $systemConfigService,
    ) {
    }

    #[Route(
        path: '/api/_action/frosh-ai/device-auth/start',
        name: 'api.action.frosh_ai.device_auth.start',
        methods: ['POST'],
    )]
    public function start(): JsonResponse
    {
        try {
            $session = $this->chatGptAuth->startDeviceLogin();
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            ...$session,
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/device-auth/poll',
        name: 'api.action.frosh_ai.device_auth.poll',
        methods: ['POST'],
    )]
    public function poll(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();
        $deviceAuthId = (string) ($payload['deviceAuthId'] ?? '');
        $userCode = (string) ($payload['userCode'] ?? '');

        if ($deviceAuthId === '' || $userCode === '') {
            return new JsonResponse([
                'success' => false,
                'error' => 'deviceAuthId and userCode are required.',
            ], 400);
        }

        try {
            $result = $this->chatGptAuth->pollDeviceLogin($deviceAuthId, $userCode);
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        if ($result['status'] === 'complete') {
            // Prefer device auth after a successful ChatGPT login.
            $this->systemConfigService->set('FroshAI.config.openAiAuthMode', 'device');
        }

        return new JsonResponse([
            'success' => true,
            ...$result,
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/device-auth/status',
        name: 'api.action.frosh_ai.device_auth.status',
        methods: ['GET'],
    )]
    public function status(): JsonResponse
    {
        $summary = $this->chatGptAuth->getPublicStatus();

        return new JsonResponse([
            'connected' => $summary !== null,
            'credentials' => $summary,
            'authMode' => $this->systemConfigService->getString('FroshAI.config.openAiAuthMode') ?: 'auto',
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/device-auth/disconnect',
        name: 'api.action.frosh_ai.device_auth.disconnect',
        methods: ['POST'],
    )]
    public function disconnect(): JsonResponse
    {
        $this->chatGptAuth->disconnect();

        $mode = $this->systemConfigService->getString('FroshAI.config.openAiAuthMode');
        if ($mode === 'device') {
            $this->systemConfigService->set('FroshAI.config.openAiAuthMode', 'auto');
        }

        return new JsonResponse(['success' => true]);
    }
}
