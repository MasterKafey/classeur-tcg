<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Infrastructure\Persistence\UniqueConstraint;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UniqueConstraintTest extends TestCase
{
    #[DataProvider('messages')]
    public function test_the_name_of_the_violated_constraint_is_read_from_the_error(string $message, ?string $expected): void
    {
        self::assertSame($expected, UniqueConstraint::nameOf(self::violation($message)));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function messages(): iterable
    {
        yield 'english server' => [
            "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"uniq_identity_user_email\"\nDETAIL:  Key (email)=(jean@exemple.fr) already exists.",
            'uniq_identity_user_email',
        ];
        yield 'french server' => [
            "SQLSTATE[23505]: Unique violation: 7 ERREUR:  la valeur d'une clé dupliquée rompt la contrainte unique « uniq_identity_user_email »\nDÉTAIL : La clé « (email)=(jean@exemple.fr) » existe déjà.",
            'uniq_identity_user_email',
        ];
        // A text search for "uniq_identity_user_email" would wrongly match these two.
        yield 'longer name sharing the prefix' => [
            'SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint "uniq_identity_user_email_old"',
            'uniq_identity_user_email_old',
        ];
        yield 'name only in the detail' => [
            "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"identity_user_pkey\"\nDETAIL:  Key (id)=(uniq_identity_user_email) already exists.",
            'identity_user_pkey',
        ];
        yield 'no constraint named' => ['SQLSTATE[23505]: Unique violation', null];
    }

    private static function violation(string $message): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException(new class($message, '23505') extends AbstractException {
        }, null);
    }
}
