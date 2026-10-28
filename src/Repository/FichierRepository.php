<?php

namespace App\Repository;

use App\Entity\Fichier;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Fichier>
 */
class FichierRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Fichier::class);
    }

    /**
     * Espace déjà utilisé par un utilisateur (somme des tailles, en octets).
     */
    public function tailleTotale(User $user): int
    {
        return (int) $this->createQueryBuilder('f')
            ->select('COALESCE(SUM(f.taille), 0)')
            ->join('f.folder', 'd')
            ->where('d.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }
}