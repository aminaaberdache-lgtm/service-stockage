<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CaptchaController extends AbstractController
{
    #[Route('/captcha', name: 'app_captcha')]
    public function image(Request $request): Response
    {
        // Caractères sans ambiguïté (pas de 0/O, 1/l/I)
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $code = '';
        for ($i = 0; $i < 5; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }

        // On garde le code en session pour le vérifier à l'inscription
        $request->getSession()->set('captcha_code', $code);

        $w = 160;
        $h = 48;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">';
        $svg .= '<rect width="100%" height="100%" fill="#eaf1fc"/>';

        // Lignes de bruit
        for ($i = 0; $i < 4; $i++) {
            $svg .= sprintf(
                '<path d="M0 %d C%d %d %d %d %d %d" stroke="#%s" stroke-width="1.5" fill="none" opacity="0.6"/>',
                random_int(5, 43), random_int(30, 60), random_int(0, 48), random_int(90, 120),
                random_int(0, 48), $w, random_int(5, 43), $i % 2 ? '2a7de1' : '1450b0'
            );
        }

        // Lettres inclinées
        for ($i = 0; $i < strlen($code); $i++) {
            $x = 14 + $i * 28;
            $rot = random_int(-14, 14);
            $size = random_int(25, 30);
            $svg .= sprintf(
                '<text x="%d" y="34" transform="rotate(%d %d 30)" font-size="%d" font-weight="700" fill="#0b2f6b" font-family="Arial, sans-serif">%s</text>',
                $x, $rot, $x, $size, htmlspecialchars($code[$i])
            );
        }
        $svg .= '</svg>';

        return new Response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}