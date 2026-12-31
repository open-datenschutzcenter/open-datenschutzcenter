<?php

namespace App\Tests\Functional;

use App\Entity\AuditTomStatus;
use App\Entity\Team;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates test objects. Mandatory fields that are not given are filled with neutral values,
 * so that a test only has to name what matters to it.
 */
class Fixtures
{
    private int $counter = 0;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function team(string $name): Team
    {
        return $this->create(Team::class, ['name' => $name, 'slug' => strtolower($name), 'activ' => true]);
    }

    public function user(string $email, ?Team $team, bool $admin = false, array $roles = [], Team|null|false $academy = false): User
    {
        $user = $this->create(User::class, [
            'email' => $email, 'username' => $email, 'keycloakId' => $email, 'roles' => $roles, 'akademieUser' => $academy === false ? $team : $academy,
        ]);
        if ($team) {
            $user->addTeam($team);
        }
        if ($admin) {
            $team->addAdmin($user);
        }
        $this->em->flush();

        return $user;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public function create(string $class, array $values = []): object
    {
        $meta = $this->em->getClassMetadata($class);
        $object = new $class();

        foreach ($meta->fieldMappings as $field => $mapping) {
            if (!empty($mapping['id']) || array_key_exists($field, $values)) {
                continue;
            }
            $property = $meta->getReflectionProperty($field);
            if (($mapping['nullable'] ?? false) || ($property->isInitialized($object) && $property->getValue($object) !== null)) {
                continue;
            }
            $property->setValue($object, $this->neutralValue($mapping['type'], $field));
        }
        foreach ($values as $field => $value) {
            if ($meta->isCollectionValuedAssociation($field)) {
                foreach ($value as $item) {
                    $meta->getReflectionProperty($field)->getValue($object)->add($item);
                }
                continue;
            }
            $meta->getReflectionProperty($field)->setValue($object, $value);
        }

        $this->em->persist($object);
        $this->em->flush();

        return $object;
    }

    /** The queries of the application expect the status ids 1 to 6. */
    public function auditStatus(int $id): AuditTomStatus
    {
        $this->em->getConnection()->executeStatement(
            'INSERT IGNORE INTO audit_tom_status (id, name, color) VALUES (?, ?, ?)', [$id, 'Status ' . $id, '#111111'],
        );

        return $this->em->find(AuditTomStatus::class, $id);
    }

    private function neutralValue(string $type, string $field): mixed
    {
        return match ($type) {
            Types::INTEGER, Types::SMALLINT, Types::BIGINT => 1,
            Types::FLOAT => 1.0,
            Types::DECIMAL => '1',
            Types::BOOLEAN => false,
            Types::JSON, Types::ARRAY, Types::SIMPLE_ARRAY => [],
            Types::DATE_MUTABLE, Types::DATETIME_MUTABLE, Types::TIME_MUTABLE => new \DateTime(),
            Types::DATE_IMMUTABLE, Types::DATETIME_IMMUTABLE, Types::TIME_IMMUTABLE => new \DateTimeImmutable(),
            default => $field . ' ' . ++$this->counter,
        };
    }
}
