<?php

namespace App\Controller;

use App\Entity\Fichier;
use App\Entity\Folder;
use App\Entity\User;
use App\Service\Taille;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class AdminController extends AbstractController
{
    private const PAR_PAGE = 8;
    private const FORMULES = ['1Mo', '10Mo', '100Mo'];

    /* ------------------------------------------------------------------
     * 5.11 - Page d'accueil de l'administrateur : liste paginée des comptes
     * ---------------------------------------------------------------- */
    #[Route('/admin', name: 'app_admin')]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        /** @var User $moi */
        $moi = $this->getUser();

        // Nombre de comptes (l'administrateur connecté n'est pas dans la liste)
        $total = (int) $em->createQueryBuilder()
            ->select('COUNT(u.id)')
            ->from(User::class, 'u')
            ->where('u.id != :moi')
            ->setParameter('moi', $moi->getId())
            ->getQuery()
            ->getSingleScalarResult();

        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $request->query->getInt('page', 1)), $pages);

        /** @var User[] $utilisateurs */
        $utilisateurs = $em->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->where('u.id != :moi')
            ->setParameter('moi', $moi->getId())
            ->orderBy('u.nom', 'ASC')
            ->addOrderBy('u.prenom', 'ASC')
            ->setFirstResult(($page - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE)
            ->getQuery()
            ->getResult();

        // Espace utilisé par chaque utilisateur de la page, en une seule requête
        $utilises = [];
        if ($utilisateurs) {
            $lignesSql = $em->createQueryBuilder()
                ->select('IDENTITY(d.user) AS uid', 'COALESCE(SUM(f.taille), 0) AS total')
                ->from(Fichier::class, 'f')
                ->join('f.folder', 'd')
                ->where('d.user IN (:users)')
                ->setParameter('users', $utilisateurs)
                ->groupBy('d.user')
                ->getQuery()
                ->getArrayResult();

            foreach ($lignesSql as $l) {
                $utilises[(int) $l['uid']] = (int) $l['total'];
            }
        }

        $lignes = [];
        foreach ($utilisateurs as $u) {
            $utilise = $utilises[$u->getId()] ?? 0;
            $quota = $u->getQuotaOctets();
            $pct = $quota > 0 ? min(100, (int) round($utilise / $quota * 100)) : 0;

            $lignes[] = [
                'user' => $u,
                'utilise_txt' => Taille::lisible($utilise),
                'quota_txt' => Taille::lisible($quota),
                'pourcentage' => $pct,
                'niveau' => $pct < 70 ? 'ok' : ($pct < 90 ? 'warn' : 'full'),
                'est_admin' => in_array('ROLE_ADMIN', $u->getRoles(), true),
            ];
        }

        return $this->render('admin/index.html.twig', [
            'lignes' => $lignes,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /* ------------------------------------------------------------------
     * 5.13 - Changer la formule d'un utilisateur
     * ---------------------------------------------------------------- */
    #[Route('/admin/utilisateur/{id}/formule', name: 'app_admin_formule', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function changerFormule(User $utilisateur, Request $request, EntityManagerInterface $em): Response
    {
        $this->verifierToken($request);

        $formule = (string) $request->request->get('formule');
        if (!in_array($formule, self::FORMULES, true)) {
            $this->addFlash('error', 'Formule inconnue.');

            return $this->retourListe($request);
        }

        $utilisateur->setFormule($formule);
        $em->flush();

        $this->addFlash('success', sprintf(
            'La formule de %s est maintenant %s.',
            trim($utilisateur->getPrenom() . ' ' . $utilisateur->getNom()),
            str_replace('Mo', ' Mo', $formule)
        ));

        return $this->retourListe($request);
    }

    /* ------------------------------------------------------------------
     * 5.12 - Supprimer un compte (fichiers et dossiers compris)
     * ---------------------------------------------------------------- */
    #[Route('/admin/utilisateur/{id}/supprimer', name: 'app_admin_supprimer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function supprimerCompte(User $utilisateur, Request $request, EntityManagerInterface $em): Response
    {
        $this->verifierToken($request);

        if ($utilisateur === $this->getUser() || in_array('ROLE_ADMIN', $utilisateur->getRoles(), true)) {
            $this->addFlash('error', 'Un compte administrateur ne peut pas être supprimé ici.');

            return $this->retourListe($request);
        }

        // À noter AVANT la suppression : Doctrine vide l'identifiant ensuite
        $id = $utilisateur->getId();
        $nom = trim($utilisateur->getPrenom() . ' ' . $utilisateur->getNom());

        // Les dossiers racine entraînent leurs sous-dossiers et leurs fichiers (cascade)
        $racines = $em->getRepository(Folder::class)->findBy(['user' => $utilisateur, 'parent' => null]);
        foreach ($racines as $racine) {
            $em->remove($racine);
        }
        $em->remove($utilisateur);
        $em->flush();

        // Les vrais fichiers sur le disque
        (new Filesystem())->remove($this->getParameter('kernel.project_dir') . '/var/uploads/' . $id);

        $this->addFlash('success', 'Le compte de ' . $nom . ' a été supprimé avec tout son contenu.');

        return $this->retourListe($request);
    }

    /* ==================================================================
     * Méthodes privées
     * ================================================================ */

    private function verifierToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('admin', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
    }

    /** Retour à la liste, sur la même page qu'avant l'action. */
    private function retourListe(Request $request): Response
    {
        return $this->redirectToRoute('app_admin', ['page' => max(1, (int) $request->request->get('page', 1))]);
    }
}