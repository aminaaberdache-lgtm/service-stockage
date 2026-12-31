<?php

namespace App\Controller;

use App\Entity\Fichier;
use App\Entity\Folder;
use App\Entity\User;
use App\Repository\FichierRepository;
use App\Repository\FolderRepository;
use App\Service\QuotaMailer;
use App\Service\Taille;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class EspaceController extends AbstractController
{
    #[Route('/mon-espace', name: 'app_espace')]
    public function index(FolderRepository $folders, FichierRepository $fichiers, EntityManagerInterface $em): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $racine = $folders->findOneBy(['user' => $user, 'parent' => null]);

        if (!$racine) {
            $racine = (new Folder())->setNom('Racine')->setUser($user)->setParent(null);
            $em->persist($racine);
            $em->flush();
        }

        $utilise = $fichiers->tailleTotale($user);
        $quota = $user->getQuotaOctets();

        return $this->render('main/espace.html.twig', [
            'racine' => $racine,
            'utilise_txt' => Taille::lisible($utilise),
            'quota_txt' => Taille::lisible($quota),
            'restant_txt' => Taille::lisible(max(0, $quota - $utilise)),
            'restant_octets' => max(0, $quota - $utilise),
            'pourcentage' => $quota > 0 ? min(100, (int) round($utilise / $quota * 100)) : 0,
        ]);
    }

    #[Route('/dossier/nouveau', name: 'app_dossier_nouveau', methods: ['POST'])]
    public function nouveauDossier(Request $request, FolderRepository $folders, EntityManagerInterface $em): Response
    {
        $this->verifierToken($request);

        $parent = $this->dossierDeLUtilisateur($folders->find((int) $request->request->get('parent')));
        $nom = trim((string) $request->request->get('nom'));

        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._\-()]{0,49}$/u', $nom)) {
            $this->addFlash('error', 'Nom de dossier invalide : lettres, chiffres, espaces, . _ - ( ) uniquement (50 caractères max).');

            return $this->redirectToRoute('app_espace');
        }

        foreach ($parent->getFolders() as $existant) {
            if (mb_strtolower($existant->getNom()) === mb_strtolower($nom)) {
                $this->addFlash('error', 'Un dossier « ' . $nom . ' » existe déjà ici.');

                return $this->redirectToRoute('app_espace');
            }
        }

        $dossier = (new Folder())
            ->setNom($nom)
            ->setUser($this->getUser())
            ->setParent($parent);

        $em->persist($dossier);
        $em->flush();

        $this->addFlash('success', 'Dossier « ' . $nom . ' » créé.');

        return $this->redirectToRoute('app_espace');
    }

    #[Route('/fichier/upload', name: 'app_fichier_upload', methods: ['POST'])]
    public function upload(Request $request, FolderRepository $folders, FichierRepository $fichiers, EntityManagerInterface $em): Response
    {
        if ($request->request->count() === 0 && $request->files->count() === 0) {
            $this->addFlash('error', 'Fichier trop volumineux pour la configuration du serveur.');

            return $this->redirectToRoute('app_espace');
        }

        $this->verifierToken($request);

        /** @var User $user */
        $user = $this->getUser();

        $dossier = $this->dossierDeLUtilisateur($folders->find((int) $request->request->get('folder')));

        $upload = $request->files->get('fichier');

        if (!$upload instanceof UploadedFile || !$upload->isValid()) {
            $this->addFlash('error', 'Erreur pendant l\'envoi du fichier.');

            return $this->redirectToRoute('app_espace');
        }

        $taille = (int) $upload->getSize();
        $nomOriginal = mb_substr($upload->getClientOriginalName(), 0, 255);

        $utilise = $fichiers->tailleTotale($user);

        if ($utilise + $taille > $user->getQuotaOctets()) {
            $this->addFlash('error', 'Quota dépassé : « ' . $nomOriginal . ' » (' . Taille::lisible($taille) . ') ne rentre pas dans votre espace.');

            return $this->redirectToRoute('app_espace', ['quota' => 1]);
        }

        $dossierDisque = $this->getParameter('kernel.project_dir') . '/var/uploads/' . $user->getId();
        $nomDisque = bin2hex(random_bytes(16));

        $upload->move($dossierDisque, $nomDisque);

        $fichier = (new Fichier())
            ->setNom($nomOriginal)
            ->setTaille($taille)
            ->setDateUpload(new \DateTimeImmutable())
            ->setCheminStockage($nomDisque)
            ->setFolder($dossier);

        $em->persist($fichier);
        $em->flush();

        $this->addFlash('success', 'Fichier « ' . $nomOriginal . ' » ajouté.');

        return $this->redirectToRoute('app_espace');
    }

    #[Route('/fichier/{id}/telecharger', name: 'app_fichier_telecharger', requirements: ['id' => '\d+'])]
    public function telecharger(Fichier $fichier): Response
    {
        $this->dossierDeLUtilisateur($fichier->getFolder());

        $chemin = $this->cheminDisque($fichier);

        if (!is_file($chemin)) {
            throw $this->createNotFoundException('Fichier introuvable sur le disque.');
        }

        $reponse = new BinaryFileResponse($chemin);
        $reponse->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $fichier->getNom());

        return $reponse;
    }

    #[Route('/fichier/{id}/supprimer', name: 'app_fichier_supprimer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function supprimerFichier(Fichier $fichier, Request $request, EntityManagerInterface $em): Response
    {
        $this->verifierToken($request);
        $this->dossierDeLUtilisateur($fichier->getFolder());

        $nom = $fichier->getNom();

        $this->effacerDuDisque($fichier);

        $em->remove($fichier);
        $em->flush();

        $this->addFlash('success', 'Fichier « ' . $nom . ' » supprimé.');

        return $this->redirectToRoute('app_espace');
    }

    #[Route('/dossier/{id}/supprimer', name: 'app_dossier_supprimer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function supprimerDossier(Folder $dossier, Request $request, EntityManagerInterface $em): Response
    {
        $this->verifierToken($request);
        $this->dossierDeLUtilisateur($dossier);

        if ($dossier->getParent() === null) {
            $this->addFlash('error', 'Le dossier racine ne peut pas être supprimé.');

            return $this->redirectToRoute('app_espace');
        }

        $nom = $dossier->getNom();

        $this->effacerFichiersDuDossier($dossier);

        $em->remove($dossier);
        $em->flush();

        $this->addFlash('success', 'Dossier « ' . $nom . ' » supprimé avec son contenu.');

        return $this->redirectToRoute('app_espace');
    }

    // Demande de modification du quota (points 5.8 et 5.9)
    #[Route('/quota', name: 'app_quota', methods: ['POST'])]
    public function quota(Request $request, QuotaMailer $quotaMailer): Response
    {
        $this->verifierToken($request);

        /** @var User $user */
        $user = $this->getUser();

        $formule = (string) $request->request->get('formule');

        if (!in_array($formule, ['1Mo', '10Mo', '100Mo'], true)) {
            $this->addFlash('error', 'Formule inconnue.');
        } elseif ($formule === $user->getFormule()) {
            $this->addFlash('error', 'C\'est déjà votre formule actuelle.');
        } else {
            try {
                // Envoi des e-mails à l'administrateur et à l'utilisateur
                $quotaMailer->envoyerDemande($user, $formule);

                $this->addFlash(
                    'success',
                    'Votre demande pour la formule ' . $formule . ' a bien été transmise.'
                );
            } catch (TransportExceptionInterface | \RuntimeException $e) {
                $this->addFlash(
                    'error',
                    'L\'envoi des e-mails n\'a pas pu être terminé. Veuillez réessayer.'
                );
            }
        }

        return $this->redirectToRoute('app_espace');
    }

    private function verifierToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('espace', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
    }

    private function dossierDeLUtilisateur(?Folder $dossier): Folder
    {
        if (!$dossier || $dossier->getUser() !== $this->getUser()) {
            throw $this->createNotFoundException();
        }

        return $dossier;
    }

    private function cheminDisque(Fichier $fichier): string
    {
        return $this->getParameter('kernel.project_dir')
            . '/var/uploads/' . $fichier->getFolder()->getUser()->getId()
            . '/' . $fichier->getCheminStockage();
    }

    private function effacerDuDisque(Fichier $fichier): void
    {
        $chemin = $this->cheminDisque($fichier);

        if (is_file($chemin)) {
            @unlink($chemin);
        }
    }

    private function effacerFichiersDuDossier(Folder $dossier): void
    {
        foreach ($dossier->getFichiers() as $fichier) {
            $this->effacerDuDisque($fichier);
        }

        foreach ($dossier->getFolders() as $sousDossier) {
            $this->effacerFichiersDuDossier($sousDossier);
        }
    }
}
