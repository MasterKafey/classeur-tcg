<?php

declare(strict_types=1);

namespace App\Tests\Functional\Collection;

use App\Catalog\Application\Command\SyncRegionalCodes;
use App\Catalog\Application\Port\ImageStorage;
use App\Catalog\Domain\GameCode;
use App\Catalog\Domain\Port\SetRepository;
use App\Catalog\Domain\Set;
use App\Catalog\Domain\SetId;
use App\Collection\Domain\FollowedSet;
use App\Collection\Domain\Port\FollowedSetRepository;
use App\Identity\Domain\Email;
use App\Identity\Domain\Port\UserRepository;
use App\Identity\Domain\User;
use App\Pricing\Domain\DailyPrice;
use App\Pricing\Domain\MarketProduct;
use App\Pricing\Domain\Port\MarketProductRepository;
use App\Pricing\Domain\Port\PriceMappingRepository;
use App\Pricing\Domain\Port\PriceRepository;
use App\Pricing\Domain\Price;
use App\Pricing\Domain\PriceMapping;
use App\Pricing\Domain\PriceVariant;
use App\Pricing\Domain\ProductId;
use App\Shared\Application\CommandBus;

/**
 * The anonymous, read-only views of a profile: GET /api/profiles/{handle}, /api/profiles/{handle}/sets/{setId} and
 * its prices, /api/profiles/{handle}/sets/{setId}/prices.
 */
final class PublicProfilesTest extends CollectionApiTestCase
{
    private const FOLLOWED_SETS = '/api/collection/followed-sets';

    public function test_public_profile_is_readable_without_session(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->postJson(self::FOLLOWED_SETS, ['setId' => $demo1]);
        // 001 twice and 003: two distinct cards.
        $this->quickEntry($demo1, '001*2+003');
        $this->patchJson('/api/me', ['handle' => 'jean-public', 'profilePublic' => true, 'cardLanguage' => 'en']);
        self::assertResponseStatusCodeSame(200);
        $this->logout();

        $this->client->request('GET', '/api/profiles/jean-public');

        self::assertResponseStatusCodeSame(200);
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'), 'a visitor is never given a session');
        $profile = $this->responseJson();
        self::assertSame(['handle', 'displayName', 'cardLanguage', 'followedSets'], array_keys($profile));
        self::assertSame('jean-public', $profile['handle']);
        self::assertSame('Jean', $profile['displayName']);
        self::assertSame('en', $profile['cardLanguage']);
        self::assertIsArray($profile['followedSets']);
        self::assertCount(1, $profile['followedSets']);
        $set = $profile['followedSets'][0];
        self::assertIsArray($set);
        self::assertSame(['id', 'game', 'code', 'name', 'releaseDate', 'declaredCardCount', 'status', 'regionalCodes', 'region', 'cardCount', 'ownedCardCount', 'cover'], array_keys($set));
        self::assertSame($demo1, $set['id']);
        self::assertSame('DEMO1', $set['code']);
        self::assertSame('ready', $set['status']);
        self::assertSame(12, $set['cardCount']);
        self::assertSame(2, $set['ownedCardCount']);
        self::assertIsArray($set['cover']);

        $content = strtolower((string) $this->client->getResponse()->getContent());
        foreach (['email', 'jean@exemple.fr', '"value"', 'price', 'followedat'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $content);
        }
    }

    public function test_a_french_owner_s_public_profile_counts_the_french_edition(): void
    {
        $demo1 = $this->loadDemoSets();
        // The fixture's French edition of DEMO1 (DMF): 3 of its 12 cards, 001, 002 and 003 (see ProgressTest).
        static::getContainer()->get(CommandBus::class)->dispatch(new SyncRegionalCodes('yugioh'));
        $this->loginAsMember();
        $this->postJson(self::FOLLOWED_SETS, ['setId' => $demo1]);
        // 001 is in the French edition, 005 is not.
        $this->quickEntry($demo1, '001+005', 'fr');
        $this->patchJson('/api/me', ['handle' => 'jean-fr', 'profilePublic' => true, 'cardLanguage' => 'fr']);
        self::assertResponseStatusCodeSame(200);
        $this->logout();

        $this->client->request('GET', '/api/profiles/jean-fr');

        self::assertResponseStatusCodeSame(200);
        $profile = $this->responseJson();
        self::assertSame('fr', $profile['cardLanguage']);
        self::assertIsArray($profile['followedSets']);
        $set = $profile['followedSets'][0];
        self::assertIsArray($set);
        self::assertSame(3, $set['cardCount'], 'the French edition, as the owner sees it');
        self::assertSame(1, $set['ownedCardCount'], '005 is not in the French edition');
    }

    public function test_the_cover_is_the_one_the_owner_sees(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->postJson(self::FOLLOWED_SETS, ['setId' => $demo1]);
        $this->quickEntry($demo1, '006 scr');
        $this->client->request('GET', self::FOLLOWED_SETS);
        $owned = $this->responseList();
        self::assertIsArray($owned[0]);
        $this->patchJson('/api/me', ['handle' => 'jean-public', 'profilePublic' => true]);
        $this->logout();

        $this->client->request('GET', '/api/profiles/jean-public');

        $followedSets = $this->responseJson()['followedSets'];
        self::assertIsArray($followedSets);
        self::assertIsArray($followedSets[0]);
        self::assertSame($owned[0]['cover'], $followedSets[0]['cover']);
    }

    public function test_private_unknown_blocked_and_unconfirmed_answer_the_same_404(): void
    {
        $this->registerAndConfirm('prive@exemple.fr');
        $this->login('prive@exemple.fr');
        $this->patchJson('/api/me', ['handle' => 'prive']);
        self::assertResponseStatusCodeSame(200);
        $this->logout();
        // Public, then blocked by an administrator.
        $this->registerAndConfirm('bloque@exemple.fr');
        $blocked = $this->user('bloque@exemple.fr');
        $blocked->makeProfilePublic();
        $blocked->block();
        $this->users()->save($blocked);
        // Public, but the e-mail address was never confirmed.
        $this->register('attente@exemple.fr', 'Pas Confirme');
        $pending = $this->user('attente@exemple.fr');
        $pending->makeProfilePublic();
        $this->users()->save($pending);

        $answers = [];
        foreach (['prive', 'inconnu', $blocked->handle()->toString(), $pending->handle()->toString(), 'Pas-Valide!'] as $handle) {
            foreach (['/api/profiles/'.$handle, '/api/profiles/'.$handle.'/sets/0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f'] as $uri) {
                $this->client->getCookieJar()->clear();
                $this->client->request('GET', $uri);
                $this->assertProblem(404, 'not_found');
                $response = $this->client->getResponse();
                // A visitor is never given a session, whatever the case.
                self::assertFalse($response->headers->has('Set-Cookie'), $uri.' sets a cookie');
                $headers = $response->headers->all();
                // "date" and "expires" (set by Symfony to the current time) may cross a second boundary between two cases.
                unset($headers['date'], $headers['expires']);
                ksort($headers);
                $answers[] = json_encode([$headers, (string) $response->getContent()], \JSON_THROW_ON_ERROR);
            }
        }

        self::assertCount(1, array_unique($answers), 'every case answers the very same headers and body');
    }

    public function test_owner_sees_own_private_profile(): void
    {
        $this->loginAsMember();
        $this->patchJson('/api/me', ['handle' => 'jean-prive']);

        $this->client->request('GET', '/api/profiles/jean-prive');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('jean-prive', $this->responseJson()['handle']);
        self::assertSame([], $this->responseJson()['followedSets']);

        // Another signed-in user does not see it.
        $this->logout();
        $this->registerAndConfirm('autre@exemple.fr');
        $this->login('autre@exemple.fr');
        $this->client->request('GET', '/api/profiles/jean-prive');
        $this->assertProblem(404, 'not_found');
    }

    public function test_public_set_returns_detail_and_holdings(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->postJson(self::FOLLOWED_SETS, ['setId' => $demo1]);
        $this->quickEntry($demo1, '001*2');
        $common = $this->printingOf($demo1, '001');
        $this->client->request('GET', '/api/catalog/sets/'.$demo1);
        $catalogue = $this->responseJson();
        $this->patchJson('/api/me', ['handle' => 'jean-public', 'profilePublic' => true]);
        $this->logout();

        $this->client->request('GET', '/api/profiles/jean-public/sets/'.strtoupper($demo1));

        self::assertResponseStatusCodeSame(200);
        $body = $this->responseJson();
        self::assertSame(['set', 'holdings'], array_keys($body));
        // The same detail as the catalogue route, which stays closed to visitors.
        self::assertSame($catalogue, $body['set']);
        self::assertSame([['printingId' => $common, 'language' => 'fr', 'quantity' => 2]], $body['holdings']);
    }

    public function test_unfollowed_or_not_ready_set_is_404(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        // Cards held in DEMO1, but the set is not followed.
        $this->quickEntry($demo1, '001');
        // A followed set that was never synchronised.
        $listed = Set::list(SetId::generate(), GameCode::fromString('yugioh'), 'NOTREADY', 'Not ready yet', null, 5, 'ref', new \DateTimeImmutable());
        static::getContainer()->get(SetRepository::class)->save($listed);
        static::getContainer()->get(FollowedSetRepository::class)->add(new FollowedSet($this->currentUserId(), $listed->id()->toString(), new \DateTimeImmutable()));
        $this->patchJson('/api/me', ['handle' => 'jean-public', 'profilePublic' => true]);
        $this->logout();

        // The profile shows the set with its status...
        $this->client->request('GET', '/api/profiles/jean-public');
        self::assertResponseStatusCodeSame(200);
        $followedSets = $this->responseJson()['followedSets'];
        self::assertIsArray($followedSets);
        self::assertCount(1, $followedSets);
        self::assertIsArray($followedSets[0]);
        self::assertSame('listed', $followedSets[0]['status']);
        self::assertSame(0, $followedSets[0]['cardCount']);
        self::assertSame([], $followedSets[0]['cover']);

        // ...but neither it nor an unfollowed, unknown or malformed set can be opened.
        foreach ([$listed->id()->toString(), $demo1, '0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f', 'pas-un-uuid'] as $setId) {
            $this->client->request('GET', '/api/profiles/jean-public/sets/'.$setId);
            $this->assertProblem(404, 'not_found');
        }
    }

    public function test_old_handle_is_404_after_change(): void
    {
        $this->loginAsMember();
        $this->patchJson('/api/me', ['handle' => 'ancien', 'profilePublic' => true]);
        $this->patchJson('/api/me', ['handle' => 'nouveau']);
        self::assertResponseStatusCodeSame(200);
        $this->logout();

        $this->client->request('GET', '/api/profiles/ancien');
        $this->assertProblem(404, 'not_found');

        $this->client->request('GET', '/api/profiles/nouveau');
        self::assertResponseStatusCodeSame(200);
    }

    public function test_card_images_are_served_without_session(): void
    {
        $key = 'yugioh/TESTIMG/001.jpg';
        $bytes = (string) file_get_contents(self::getContainer()->getParameter('kernel.project_dir').'/fixtures/catalog/yugioh/placeholder.jpg');
        $storage = static::getContainer()->get(ImageStorage::class);
        $storage->put($key, $bytes);

        try {
            $this->client->request('GET', '/api/catalog/images/'.$key);

            self::assertResponseStatusCodeSame(200);
            self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
            self::assertSame($bytes, $this->client->getInternalResponse()->getContent());
        } finally {
            $path = $storage->absolutePath($key);
            if (null !== $path) {
                @unlink($path);
                @rmdir(\dirname($path));
            }
        }
    }

    public function test_public_profile_rate_limit(): void
    {
        $this->client->setServerParameter('REMOTE_ADDR', '203.0.113.7');
        // Both routes share the budget of the IP address, whatever the answer.
        for ($request = 1; $request <= 120; ++$request) {
            $this->client->request('GET', 0 === $request % 2 ? '/api/profiles/inconnu' : '/api/profiles/inconnu/sets/0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f');
            self::assertResponseStatusCodeSame(404);
        }

        $this->client->request('GET', '/api/profiles/inconnu');
        $this->assertProblem(429, 'too_many_requests');

        // Another address keeps its own budget.
        $this->client->setServerParameter('REMOTE_ADDR', '203.0.113.8');
        $this->client->request('GET', '/api/profiles/inconnu');
        $this->assertProblem(404, 'not_found');
    }

    public function test_public_set_prices_give_the_price_of_each_printing_and_nothing_valued(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        $this->postJson(self::FOLLOWED_SETS, ['setId' => $demo1]);
        $this->quickEntry($demo1, '001*3');
        $common = $this->printingOf($demo1, '001');
        $this->priced($demo1, $common, new Price(120, 80, 150, 110, 115, 130));
        $this->client->request('GET', '/api/pricing/sets/'.$demo1.'/prices');
        $owner = $this->responseJson();
        $this->patchJson('/api/me', ['handle' => 'jean-public', 'profilePublic' => true]);
        $this->logout();

        $this->client->request('GET', '/api/profiles/jean-public/sets/'.strtoupper($demo1).'/prices');

        self::assertResponseStatusCodeSame(200);
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'), 'a visitor is never given a session');
        $body = $this->responseJson();
        self::assertSame(['priceDate', 'prices'], array_keys($body));
        // The very prices the owner sees, printing by printing.
        self::assertSame($owner, $body);
        self::assertIsArray($body['prices']);
        self::assertSame([$common], array_keys($body['prices']));
        self::assertIsArray($body['prices'][$common]);
        self::assertSame(150, $body['prices'][$common]['reference']);
        // Held three times: never multiplied, summed nor dated over time.
        $content = strtolower((string) $this->client->getResponse()->getContent());
        self::assertNotContains(450, $body['prices'][$common], 'no quantity × price');
        foreach (['total', 'value', 'quantity', 'history', 'copies'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $content);
        }
    }

    public function test_public_set_prices_answer_the_same_404_as_the_set_for_a_hidden_profile_or_set(): void
    {
        $demo1 = $this->loadDemoSets();
        $this->loginAsMember();
        // Priced and held, but not followed.
        $this->quickEntry($demo1, '001');
        $this->priced($demo1, $this->printingOf($demo1, '001'), new Price(120, 80, 150, 110, 115, 130));
        $this->patchJson('/api/me', ['handle' => 'jean-public', 'profilePublic' => true]);
        $this->logout();
        $this->registerAndConfirm('prive@exemple.fr');
        $this->login('prive@exemple.fr');
        $this->postJson(self::FOLLOWED_SETS, ['setId' => $demo1]);
        $this->patchJson('/api/me', ['handle' => 'prive']);
        self::assertResponseStatusCodeSame(200);
        $this->logout();

        $answers = [];
        $uris = [
            '/api/profiles/inconnu/sets/'.$demo1,
            '/api/profiles/inconnu/sets/'.$demo1.'/prices',
            '/api/profiles/prive/sets/'.$demo1.'/prices',
            '/api/profiles/jean-public/sets/'.$demo1.'/prices',
            '/api/profiles/jean-public/sets/0197c4e0-5f3a-7b2c-9d1e-8a4b6c2d1e0f/prices',
            '/api/profiles/jean-public/sets/pas-un-uuid/prices',
        ];
        foreach ($uris as $uri) {
            $this->client->getCookieJar()->clear();
            $this->client->request('GET', $uri);
            $this->assertProblem(404, 'not_found');
            $response = $this->client->getResponse();
            self::assertFalse($response->headers->has('Set-Cookie'), $uri.' sets a cookie');
            $headers = $response->headers->all();
            unset($headers['date'], $headers['expires']);
            ksort($headers);
            $answers[] = json_encode([$headers, (string) $response->getContent()], \JSON_THROW_ON_ERROR);
        }

        self::assertCount(1, array_unique($answers), 'private, unknown and unfollowed answer the very same headers and body');
    }

    /** One Cardmarket price, yesterday, for a printing mapped as the daily refresh would have done. */
    private function priced(string $setId, string $printingId, Price $price): void
    {
        static::getContainer()->get(MarketProductRepository::class)->replaceAll('yugioh', [new MarketProduct('yugioh', ProductId::fromInt(990001), 'Some card', 9901)]);
        static::getContainer()->get(PriceMappingRepository::class)->saveManual(PriceMapping::manual($printingId, $setId, 'yugioh', ProductId::fromInt(990001), PriceVariant::Normal, new \DateTimeImmutable()));
        static::getContainer()->get(PriceRepository::class)->upsertMany([new DailyPrice($printingId, new \DateTimeImmutable('-1 day'), $price)]);
    }

    private function logout(): void
    {
        $this->postJson('/api/auth/logout');
        $this->client->getCookieJar()->clear();
    }

    private function users(): UserRepository
    {
        return static::getContainer()->get(UserRepository::class);
    }

    private function user(string $email): User
    {
        $user = $this->users()->findByEmail(Email::fromString($email));
        self::assertNotNull($user);

        return $user;
    }
}
