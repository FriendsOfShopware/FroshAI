<?php declare(strict_types=1);

namespace Frosh\AI\Controller\Api;

use Frosh\AI\Exception\AiException;
use Frosh\AI\Exception\NoProviderAvailableException;
use Frosh\AI\Feature\ReviewSummary\ReviewSummaryGenerator;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
class ReviewSummaryController extends AbstractController
{
    public function __construct(
        private readonly ReviewSummaryGenerator $generator,
    ) {
    }

    #[Route(
        path: '/api/_action/frosh-ai/product/review-summary',
        name: 'api.action.frosh_ai.product.review_summary',
        methods: ['POST'],
    )]
    public function summarize(Request $request, Context $context): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->toArray();
        $productId = trim((string) ($payload['productId'] ?? ''));

        if ($productId === '') {
            return new JsonResponse(['success' => false, 'error' => 'productId is required.'], 400);
        }

        try {
            $result = $this->generator->summarize($productId, $context);
        } catch (NoProviderAvailableException $e) {
            return $this->providerError($e);
        } catch (AiException $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse([
            'success' => true,
            'summary' => $result['summary'],
            'pros' => $result['pros'],
            'cons' => $result['cons'],
            'themes' => $result['themes'],
            'reviewCount' => $result['reviewCount'],
            'averageRating' => $result['averageRating'],
            'provider' => $result['provider'],
            'model' => $result['model'],
        ]);
    }

    #[Route(
        path: '/api/_action/frosh-ai/product/review-summary-status',
        name: 'api.action.frosh_ai.product.review_summary_status',
        methods: ['GET'],
    )]
    public function status(): JsonResponse
    {
        return new JsonResponse([
            'enabled' => $this->generator->isEnabled(),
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
