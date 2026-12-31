<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class QuotaMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private UserRepository $userRepository,
    ) {
    }

    public function envoyerDemande(User $user, string $formule): void
    {
        $administrateurs = array_filter(
            $this->userRepository->findAll(),
            fn (User $u) => in_array('ROLE_ADMIN', $u->getRoles(), true)
        );

        if (empty($administrateurs)) {
            throw new \RuntimeException('Aucun administrateur trouvé.');
        }

        // Notification aux administrateurs
        foreach ($administrateurs as $admin) {
            $emailAdmin = (new Email())
                ->from('no-reply@a-storage.test')
                ->to($admin->getEmail())
                ->subject('Nouvelle demande de modification de quota')
                ->text(
                    "Utilisateur : " . $user->getEmail() .
                    "\nFormule actuelle : " . $user->getFormule() .
                    "\nFormule demandée : " . $formule
                );

            $this->mailer->send($emailAdmin);
        }

        // Confirmation envoyée à l'utilisateur
        $emailUser = (new Email())
            ->from('no-reply@a-storage.test')
            ->to($user->getEmail())
            ->subject('Confirmation de votre demande de quota')
            ->text(
                "Bonjour " . $user->getPrenom() . ",\n\n" .
                "Votre demande pour la formule " . $formule .
                " a été transmise à l'administrateur.\n\n" .
                "L'équipe A-STORAGE"
            );

        $this->mailer->send($emailUser);
    }
}