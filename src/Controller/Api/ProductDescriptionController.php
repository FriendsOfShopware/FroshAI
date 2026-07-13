<?php declare(strict_types=1);

namespace Frosh\AI\Controller\Api;

use Frosh\AI\Exception\AiException;
use Frosh\AI\Exception\NoProviderAvailableException;
use Frosh\AI\Feature\ProductCopy\ProductSeoGenerator;
use Frosh\AI\Feature\ProductCopy\ProductTitleGenerator;
use Frosh\AI\Feature\ProductDescription\ProductDescriptionGenerator;
use Frosh\AI\Feature\ProductDescription\ProductDescriptionToneStore;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class ProductDescriptionController extends AbstractController
{
    public function __construct(
        private readonly ProductDescriptionGenerator $generator,
        private readonly ProductTitleGenerator $titleGenerator,
        private readonly ProductSeoGenerator $seoGenerator,
        private readonly ProductDescriptionToneStore $toneStore,
    ) {
    }

    #[Route(
        path: '/api/_action/frosh-ai/product/generate-description',
        name: 'api.action.frosh_ai.product.generate_description',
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
        path: '/api/_action/frosh-ai/product/generate-title',
        name: 'api.action.frosh_ai.product.generate_title',
        methods: ['POST'],
    )]
    public function generateTitle(Request $request, Context $context): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        try {
            $result = $this->titleGenerator->generate($payload, $context);
        } catch (NoProviderAvailableException $e) {
            return $this->providerError($e);
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            'title' => $result['title'],
            'provider' => $result['provider'],
            'model' => $result['model'],
            'language' => $result['language'],
            'languageName' => $result['languageName'],
            'tone' => $result['tone'],
            'toneLabel' => $result['toneLabel'] ?? null,
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/product/generate-seo',
        name: 'api.action.frosh_ai.product.generate_seo',
        methods: ['POST'],
    )]
    public function generateSeo(Request $request, Context $context): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();

        try {
            $result = $this->seoGenerator->generate($payload, $context);
        } catch (NoProviderAvailableException $e) {
            return $this->providerError($e);
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            'metaTitle' => $result['metaTitle'],
            'metaDescription' => $result['metaDescription'],
            'keywords' => $result['keywords'],
            'ogTitle' => $result['ogTitle'],
            'ogDescription' => $result['ogDescription'],
            'provider' => $result['provider'],
            'model' => $result['model'],
            'language' => $result['language'],
            'languageName' => $result['languageName'],
            'tone' => $result['tone'],
            'toneLabel' => $result['toneLabel'] ?? null,
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/product/description-status',
        name: 'api.action.frosh_ai.product.description_status',
        methods: ['GET'],
    )]
    public function status(): JsonResponse
    {
        return new JsonResponse([
            'enabled' => $this->generator->isEnabled(),
            'titleEnabled' => $this->titleGenerator->isEnabled(),
            'seoEnabled' => $this->seoGenerator->isEnabled(),
            'defaultTone' => $this->toneStore->defaultId(),
            'tones' => $this->toneStore->toPublicList(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/product/tones',
        name: 'api.action.frosh_ai.product.tones.get',
        methods: ['GET'],
    )]
    public function getTones(): JsonResponse
    {
        return new JsonResponse([
            'defaultTone' => $this->toneStore->defaultId(),
            'tones' => $this->toneStore->toPublicList(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/product/tones',
        name: 'api.action.frosh_ai.product.tones.save',
        methods: ['POST', 'PUT'],
    )]
    public function saveTones(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();
        $tones = $payload['tones'] ?? null;
        $defaultTone = isset($payload['defaultTone']) && \is_string($payload['defaultTone'])
            ? $payload['defaultTone']
            : null;

        if (!\is_array($tones)) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Field "tones" (array) is required.',
            ], 400);
        }

        try {
            $this->toneStore->save($tones, $defaultTone);
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            'defaultTone' => $this->toneStore->defaultId(),
            'tones' => $this->toneStore->toPublicList(),
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/product/tones/reset',
        name: 'api.action.frosh_ai.product.tones.reset',
        methods: ['POST'],
    )]
    public function resetTones(): JsonResponse
    {
        $this->toneStore->resetToBuiltIn();

        return new JsonResponse([
            'success' => true,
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
