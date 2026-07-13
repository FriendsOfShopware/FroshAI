<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Request;

use Frosh\AI\Request\ImageInput;
use Frosh\AI\Request\ImageRequest;
use PHPUnit\Framework\TestCase;

final class ImageInputTest extends TestCase
{
    public function testFromDataUri(): void
    {
        $input = ImageInput::fromDataUri('data:image/jpeg;base64,abc123');
        static::assertSame('abc123', $input->b64);
        static::assertSame('image/jpeg', $input->mimeType);
        static::assertSame('jpg', $input->extension());
    }

    public function testImageRequestIsEditWhenSourcesPresent(): void
    {
        $generate = new ImageRequest(prompt: 'a cat');
        static::assertFalse($generate->isEdit());
        static::assertSame(ImageRequest::MODE_GENERATE, $generate->mode());

        $edit = new ImageRequest(
            prompt: 'fix background',
            sourceImages: [ImageInput::fromBase64('eA==')],
        );
        static::assertTrue($edit->isEdit());
        static::assertSame(ImageRequest::MODE_EDIT, $edit->mode());
    }
}
