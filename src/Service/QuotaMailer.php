<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class QuotaMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private UserRepository $userRepository,
        #[Autowire('%env(MAILER_FROM)%')]
        private string $expediteur,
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

        foreach ($administrateurs as $admin) {
            $emailAdmin = (new Email())
                ->from($this->expediteur)
                ->to($admin->getEmail())
                ->subject('Nouvelle demande de modification de quota')
                ->text(
                    "Utilisateur : " . $user->getEmail() .
                    "\nFormule actuelle : " . $user->getFormule() .
                    "\nFormule demandée : " . $formule
                );

            $this->mailer->send($emailAdmin);
        }

        $emailUser = (new Email())
            ->from($this->expediteur)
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