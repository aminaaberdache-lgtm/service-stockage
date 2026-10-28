<?php

namespace App\Controller;

use App\Entity\Folder;
use App\Entity\User;
use App\Form\RegistrationFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(Request $request, UserPasswordHasherInterface $userPasswordHasher, EntityManagerInterface $entityManager): Response
    {
        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        // Vérification du captcha (avant de tester la validité du formulaire)
        if ($form->isSubmitted()) {
            $session = $request->getSession();
            $attendu = strtolower((string) $session->get('captcha_code'));
            $saisi   = strtolower(trim((string) $form->get('captcha')->getData()));

            if ($attendu === '' || $saisi !== $attendu) {
                $form->get('captcha')->addError(new FormError('Code incorrect, réessayez.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();

            // encode the plain password
            $user->setPassword($userPasswordHasher->hashPassword($user, $plainPassword));

            $entityManager->persist($user);

            // Dossier racine : il existe toujours, c'est le dossier sans parent
            $racine = new Folder();
            $racine->setNom('Racine');
            $racine->setUser($user);
            $racine->setParent(null);
            $entityManager->persist($racine);

            // Un seul flush : l'utilisateur et sa racine sont créés ensemble
            $entityManager->flush();

            // Le code du captcha ne doit servir qu'une fois
            $request->getSession()->remove('captcha_code');

            $this->addFlash('success', 'Votre compte a été créé. Vous pouvez vous connecter.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form,
        ]);
    }
}