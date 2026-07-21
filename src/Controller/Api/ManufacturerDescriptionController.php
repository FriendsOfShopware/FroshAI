<?php declare(strict_types=1);

namespace Frosh\AI\Controller\Api;

use Frosh\AI\Exception\AiException;
use Frosh\AI\Exception\NoProviderAvailableException;
use Frosh\AI\Feature\ManufacturerDescription\ManufacturerDescriptionGenerator;
use Frosh\AI\Feature\ProductDescription\ProductDescriptionToneStore;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class ManufacturerDescriptionController extends AbstractController
{
    public function __construct(
        private readonly ManufacturerDescriptionGenerator $generator,
        private readonly ProductDescriptionToneStore $toneStore,
    ) {
    }

    #[Route(
        path: '/api/_action/frosh-ai/manufacturer/generate-description',
        name: 'api.action.frosh_ai.manufacturer.generate_description',
        methods: ['POST'],
    )]
    public function generate(Request $request, Context $context): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        try {
            $result = $this->generator->generate($payload, $context);
        } catch (NoProviderAvailableException $e) {
            return $this->providerError($e);
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            'description' => $result['description'],
            'provider' => $result['provider'],
            'model' => $result['model'],
            'language' => $result['language'],
            'languageName' => $result['languageName'],
            'tone' => $result['tone'],
            'toneLabel' => $result['toneLabel'] ?? null,
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/manufacturer/description-status',
        name: 'api.action.frosh_ai.manufacturer.description_status',
        methods: ['GET'],
    )]
    public function status(): JsonResponse
    {
        return new JsonResponse([
            'enabled' => $this->generator->isEnabled(),
            'defaultTone' => $this->toneStore->defaultId(),
            'tones' => $this->toneStore->toPublicList(),
        ]);
    }

    private function providerError(NoProviderAvailableException $e): JsonResponse
    {
        return new JsonResponse([
            'success' => false,
            'error' => $e->getMessage() !== ''
                ? $e->getMessage()
                : 'No AI provider is configured. Open Settings → Frosh AI.',
        ], 400);
    }
}
