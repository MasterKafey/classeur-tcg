<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Catalog\Application\Port\ImageStorage;

final class ImagesTest extends CatalogApiTestCase
{
    private const KEY = 'yugioh/TESTIMG/001.jpg';

    private string $bytes;

    protected function setUp(): void
    {
        parent::setUp();
        // The synthetic placeholder of the fixtures (never a card image).
        $this->bytes = (string) file_get_contents(self::getContainer()->getParameter('kernel.project_dir').'/fixtures/catalog/yugioh/placeholder.jpg');
        static::getContainer()->get(ImageStorage::class)->put(self::KEY, $this->bytes);
    }

    protected function tearDown(): void
    {
        $path = static::getContainer()->get(ImageStorage::class)->absolutePath(self::KEY);
        if (null !== $path) {
            @unlink($path);
            @rmdir(\dirname($path));
        }
        parent::tearDown();
    }

    public function test_image_is_served_with_cache_headers(): void
    {
        $this->loginAsMember();

        $this->client->request('GET', '/api/catalog/images/'.self::KEY);

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('max-age=604800', $cacheControl);
        self::assertSame($this->bytes, $this->client->getInternalResponse()->getContent());
    }

    public function test_a_printing_image_is_served(): void
    {
        $key = 'yugioh/TESTIMG/001-EA.jpg';
        $storage = static::getContainer()->get(ImageStorage::class);
        $storage->put($key, $this->bytes);
        $this->loginAsMember();

        try {
            $this->client->request('GET', '/api/catalog/images/'.$key);

            self::assertResponseStatusCodeSame(200);
            self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
            self::assertSame($this->bytes, $this->client->getInternalResponse()->getContent());
        } finally {
            $path = $storage->absolutePath($key);
            if (null !== $path) {
                @unlink($path);
            }
        }
    }

    public function test_tampered_image_paths_are_404(): void
    {
        $this->loginAsMember();

        foreach ([
            '/api/catalog/images/yugioh/TESTIMG/..%2F001.jpg',
            '/api/catalog/images/yugioh/%2e%2e/001.jpg',
            '/api/catalog/images/yugioh/..%2FTESTIMG/001.jpg',
            '/api/catalog/images/yugioh/testimg/001.jpg',
            '/api/catalog/images/yugioh/TESTIMG/001.png',
            '/api/catalog/images/yugioh/TESTIMG/999.jpg',
            '/api/catalog/images/yugioh/TESTIMG/001.jpg/extra',
            '/api/catalog/images/%2e%2e/%2e%2e/.env',
        ] as $uri) {
            $this->client->request('GET', $uri);
            $this->assertProblem(404, 'not_found');
        }
    }

    public function test_images_are_public_but_a_tampered_path_is_still_404(): void
    {
        $this->client->request('GET', '/api/catalog/images/'.self::KEY);
        self::assertResponseStatusCodeSame(200);

        $this->client->request('GET', '/api/catalog/images/yugioh/testimg/001.png');
        $this->assertProblem(404, 'not_found');
    }
}
