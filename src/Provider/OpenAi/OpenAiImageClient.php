<?php declare(strict_types=1);

namespace Frosh\AI\Provider\OpenAi;

use Frosh\AI\Exception\ImageEditNotSupportedException;
use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Request\ImageInput;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\GeneratedImage;
use Frosh\AI\Response\ImageResponse;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * OpenAI Images API:
 * - POST /v1/images/generations (text → image)
 * - POST /v1/images/edits (image + prompt → image)
 *
 * @see https://platform.openai.com/docs/api-reference/images/create
 * @see https://platform.openai.com/docs/api-reference/images/createEdit
 */
final class OpenAiImageClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://api.openai.com/v1',
        private readonly ?string $organization = null,
        private readonly string $defaultModel = 'gpt-image-1',
        private readonly string $providerId = OpenAiProvider::ID,
    ) {
    }

    public function generateImage(ImageRequest $request): ImageResponse
    {
        if ($request->isEdit()) {
            return $this->editImage($request);
        }

        $model = $request->resolvedModel() ?? $this->defaultModel;
        $body = $this->buildBody($request, $model);

        $headers = $this->jsonHeaders();
        $url = rtrim($this->baseUrl, '/') . '/images/generations';

        $response = $this->httpClient->request('POST', $url, [
            'headers' => $headers,
            'json' => $body,
            'timeout' => 180,
        ]);

        $status = $response->getStatusCode();
        $rawBody = $response->getContent(false);

        if ($status < 200 || $status >= 300) {
            throw new ProviderHttpException($this->providerId, $status, $rawBody);
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->toArray(false);

        return $this->mapResponse($payload, $model);
    }

    private function editImage(ImageRequest $request): ImageResponse
    {
        $model = $request->resolvedModel() ?? $this->defaultModel;
        $sources = $request->sourceImages;
        if ($sources === []) {
            throw new ImageEditNotSupportedException($this->providerId, 'No source images provided.');
        }

        // Images edits: multipart form. Primary source is the first image; optional mask.
        // Multi-image blend is Gemini-first; OpenAI path uses the first source for reliability.
        $source = $sources[0];
        $fields = [
            'model' => $model,
            'prompt' => $request->prompt,
            'n' => (string) max(1, min(4, $request->count)),
        ];

        if ($request->size !== '') {
            $fields['size'] = $request->size;
        }
        if ($request->quality !== null && $request->quality !== '') {
            $fields['quality'] = $request->quality;
        }

        $tempFiles = [];
        try {
            $binary = $this->sourceBinary($source);
            $tmp = tempnam(sys_get_temp_dir(), 'frosh_ai_img_');
            if ($tmp === false) {
                throw new ProviderHttpException($this->providerId, 500, 'Could not create temp file for image edit.');
            }
            file_put_contents($tmp, $binary);
            $tempFiles[] = $tmp;
            $fields['image'] = DataPart::fromPath(
                $tmp,
                'image.' . $source->extension(),
                $source->mimeType,
            );

            if ($request->mask !== null) {
                $maskBinary = $this->sourceBinary($request->mask);
                $maskTmp = tempnam(sys_get_temp_dir(), 'frosh_ai_mask_');
                if ($maskTmp === false) {
                    throw new ProviderHttpException($this->providerId, 500, 'Could not create temp file for mask.');
                }
                file_put_contents($maskTmp, $maskBinary);
                $tempFiles[] = $maskTmp;
                $fields['mask'] = DataPart::fromPath(
                    $maskTmp,
                    'mask.' . $request->mask->extension(),
                    $request->mask->mimeType,
                );
            }

            $form = new FormDataPart($fields);
            $headers = $form->getPreparedHeaders()->toArray();
            if ($this->apiKey !== '' && $this->apiKey !== 'not-needed') {
                $headers['Authorization'] = 'Bearer ' . $this->apiKey;
            }
            if ($this->organization !== null && $this->organization !== '') {
                $headers['OpenAI-Organization'] = $this->organization;
            }

            $url = rtrim($this->baseUrl, '/') . '/images/edits';
            $response = $this->httpClient->request('POST', $url, [
                'headers' => $headers,
                'body' => $form->bodyToIterable(),
                'timeout' => 180,
            ]);

            $status = $response->getStatusCode();
            $rawBody = $response->getContent(false);

            if ($status < 200 || $status >= 300) {
                throw new ProviderHttpException($this->providerId, $status, $rawBody);
            }

            /** @var array<string, mixed> $payload */
            $payload = $response->toArray(false);

            return $this->mapResponse($payload, $model);
        } finally {
            foreach ($tempFiles as $file) {
                if (\is_string($file) && is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }

    private function sourceBinary(ImageInput $source): string
    {
        if ($source->hasBase64()) {
            $decoded = base64_decode((string) $source->b64, true);
            if ($decoded === false || $decoded === '') {
                throw new ProviderHttpException($this->providerId, 400, 'Invalid base64 source image.');
            }

            return $decoded;
        }

        if ($source->hasUrl()) {
            $response = $this->httpClient->request('GET', (string) $source->url, ['timeout' => 60]);
            $status = $response->getStatusCode();
            $binary = $response->getContent(false);
            if ($status < 200 || $status >= 300 || $binary === '') {
                throw new ProviderHttpException($this->providerId, $status, 'Could not download source image for edit.');
            }

            return $binary;
        }

        throw new ProviderHttpException($this->providerId, 400, 'Source image has no b64 or url.');
    }

    /**
     * @return array<string, string>
     */
    private function jsonHeaders(): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        if ($this->apiKey !== '' && $this->apiKey !== 'not-needed') {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }

        if ($this->organization !== null && $this->organization !== '') {
            $headers['OpenAI-Organization'] = $this->organization;
        }

        return $headers;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBody(ImageRequest $request, string $model): array
    {
        $n = max(1, min(10, $request->count));

        // dall-e-3 only allows n=1
        if (str_starts_with(strtolower($model), 'dall-e-3')) {
            $n = 1;
        }

        $body = [
            'model' => $model,
            'prompt' => $request->prompt,
            'n' => $n,
            'size' => $request->size !== '' ? $request->size : '1024x1024',
        ];

        // gpt-image-* often returns b64 by default and may reject response_format.
        $isGptImage = str_starts_with(strtolower($model), 'gpt-image');
        if (!$isGptImage) {
            $format = $request->responseFormat === ImageRequest::FORMAT_URL
                ? ImageRequest::FORMAT_URL
                : ImageRequest::FORMAT_B64;
            $body['response_format'] = $format;
        }

        if ($request->quality !== null && $request->quality !== '') {
            $body['quality'] = $request->quality;
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function mapResponse(array $payload, string $fallbackModel): ImageResponse
    {
        $data = \is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $images = [];

        foreach ($data as $item) {
            if (!\is_array($item)) {
                continue;
            }

            $url = isset($item['url']) && \is_string($item['url']) && $item['url'] !== ''
                ? $item['url']
                : null;
            $b64 = isset($item['b64_json']) && \is_string($item['b64_json']) && $item['b64_json'] !== ''
                ? $item['b64_json']
                : null;
            $revised = isset($item['revised_prompt']) && \is_string($item['revised_prompt'])
                ? $item['revised_prompt']
                : null;

            if ($url === null && $b64 === null) {
                continue;
            }

            $images[] = new GeneratedImage(
                url: $url,
                b64Json: $b64,
                revisedPrompt: $revised,
            );
        }

        $model = (string) ($payload['model'] ?? $fallbackModel);

        return new ImageResponse(
            images: $images,
            providerId: $this->providerId,
            model: $model,
            raw: $payload,
        );
    }
}
