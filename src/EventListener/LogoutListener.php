<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final class LogoutListener
{
    #[AsEventListener(
        event: LogoutEvent::class,
        priority: 100,
        dispatcher: 'security.event_dispatcher.main'
    )]
    public function onLogout(LogoutEvent $event): void
    {
        $event->setResponse(new RedirectResponse('/'));
    }
}