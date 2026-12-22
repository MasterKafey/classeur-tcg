<?php

declare(strict_types=1);

namespace App\LegacyImport\Infrastructure\Dbal;

use App\LegacyImport\Application\Port\LegacyCard;
use App\LegacyImport\Application\Port\LegacyHolding;
use App\LegacyImport\Application\Port\LegacyPrice;
use App\LegacyImport\Application\Port\LegacySet;
use App\LegacyImport\Application\Port\LegacySource;
use App\Shared\Infrastructure\Persistence\SafeRollback;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Reads the tables of the old site (schema in site/base.py) with SELECT only, each inside a READ ONLY transaction.
 */
final readonly class DbalLegacySource implements LegacySource
{
    public function __construct(private LegacyConnectionFactory $connections, private LoggerInterface $logger)
    {
    }

    #[\Override]
    public function users(): array
    {
        return $this->readOnly(static function (Connection $connection): array {
            $identifiers = [];
            foreach ($connection->fetchFirstColumn('SELECT identifiant FROM utilisateurs ORDER BY identifiant') as $identifier) {
                $identifiers[] = self::string($identifier);
            }

            return $identifiers;
        });
    }

    #[\Override]
    public function sets(): array
    {
        /** @var list<LegacySet> $sets */
        $sets = $this->readOnly(static function (Connection $connection): array {
            $sets = [];
            foreach ($connection->fetchAllAssociative('SELECT code, nom, langue FROM extensions ORDER BY code') as $row) {
                $sets[] = new LegacySet(
                    self::string($row['code']),
                    self::string($row['nom']),
                    self::string($row['langue']),
                );
            }

            return $sets;
        });

        foreach ($sets as $set) {
            if ('fr' !== $set->language) {
                // The language of a set is not read by the import: every holding comes in French.
                $this->logger->warning('Legacy set not in French, its holdings are imported as French', ['code' => $set->code, 'language' => $set->language]);
            }
        }

        return $sets;
    }

    #[\Override]
    public function cards(): array
    {
        return $this->readOnly(static function (Connection $connection): array {
            $cards = [];
            $rows = $connection->fetchAllAssociative(
                'SELECT extension, numero, nom_en, nom_fr, array_to_json(raretes) AS raretes FROM cartes ORDER BY extension, numero',
            );
            foreach ($rows as $row) {
                $nameFr = null === $row['nom_fr'] ? '' : trim(self::string($row['nom_fr']));
                $cards[] = new LegacyCard(
                    self::string($row['extension']),
                    self::string($row['numero']),
                    self::string($row['nom_en']),
                    '' === $nameFr ? null : $nameFr,
                    self::rarities($row['raretes']),
                );
            }

            return $cards;
        });
    }

    #[\Override]
    public function holdings(string $legacyUser): array
    {
        return $this->readOnly(static function (Connection $connection) use ($legacyUser): array {
            $holdings = [];
            $rows = $connection->fetchAllAssociative(
                'SELECT p.extension, p.numero, p.rarete, p.quantite
                 FROM possessions p JOIN utilisateurs u ON u.id = p.utilisateur_id
                 WHERE u.identifiant = :user AND p.quantite > 0
                 ORDER BY p.extension, p.numero, p.rarete',
                ['user' => $legacyUser],
            );
            foreach ($rows as $row) {
                $holdings[] = new LegacyHolding(
                    self::string($row['extension']),
                    self::string($row['numero']),
                    self::string($row['rarete']),
                    self::int($row['quantite']),
                );
            }

            return $holdings;
        });
    }

    #[\Override]
    public function prices(): array
    {
        return $this->readOnly(static function (Connection $connection): array {
            $prices = [];
            $rows = $connection->fetchAllAssociative(
                "SELECT to_char(date, 'YYYY-MM-DD') AS date, extension, numero, rarete, avg, low, trend, avg1, avg7, avg30
                 FROM cotes ORDER BY date, extension, numero, rarete",
            );
            foreach ($rows as $row) {
                $prices[] = new LegacyPrice(
                    self::string($row['date']),
                    self::string($row['extension']),
                    self::string($row['numero']),
                    self::string($row['rarete']),
                    self::amount($row['avg']),
                    self::amount($row['low']),
                    self::amount($row['trend']),
                    self::amount($row['avg1']),
                    self::amount($row['avg7']),
                    self::amount($row['avg30']),
                );
            }

            return $prices;
        });
    }

    /**
     * Runs $read inside a READ ONLY transaction (on top of the read-only session), always rolled back (a failing
     * rollback is logged).
     * Public so that the refusal of writes can be checked; the import itself only goes through the port.
     *
     * @template T
     *
     * @param \Closure(Connection): T $read
     *
     * @return T
     */
    public function readOnly(\Closure $read): mixed
    {
        $connection = $this->connections->connection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement('SET TRANSACTION READ ONLY');

            return $read($connection);
        } finally {
            // Never hides the error of the read (a lost connection fails the rollback too); nothing was written anyway.
            SafeRollback::rollBack($connection, $this->logger);
        }
    }

    private static function string(mixed $value): string
    {
        if (!\is_string($value)) {
            throw new \UnexpectedValueException('Unexpected value in the old database.');
        }

        return $value;
    }

    private static function int(mixed $value): int
    {
        if (\is_int($value)) {
            return $value;
        }
        if (\is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        throw new \UnexpectedValueException('Unexpected value in the old database.');
    }

    private static function amount(mixed $value): ?float
    {
        if (null === $value) {
            return null;
        }
        if (\is_float($value) || \is_int($value)) {
            return (float) $value;
        }
        if (\is_string($value) && is_numeric($value)) {
            return (float) $value;
        }

        throw new \UnexpectedValueException('Unexpected value in the old database.');
    }

    /**
     * @return list<string>
     */
    private static function rarities(mixed $json): array
    {
        $decoded = json_decode(self::string($json), true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($decoded)) {
            return [];
        }

        return array_values(array_map(self::string(...), $decoded));
    }
}
