<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class WebsiteController extends AbstractController
{
    #[Route('/', name: 'website_home', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('website/index.html.twig');
    }

    #[Route('/login', name: 'website_login', methods: ['GET'])]
    public function login(): Response
    {
        return $this->render('auth/login.html.twig');
    }

    #[Route('/register', name: 'website_register', methods: ['GET'])]
    public function register(): Response
    {
        return $this->render('auth/register.html.twig');
    }

    #[Route('/forgot-password', name: 'website_forgot_password', methods: ['GET'])]
    public function forgotPassword(): Response
    {
        return $this->render('auth/forgot_password.html.twig');
    }

    #[Route('/reset-password', name: 'website_reset_password', methods: ['GET'])]
    public function resetPassword(): Response
    {
        return $this->render('auth/reset_password.html.twig');
    }

    #[Route('/admin', name: 'website_admin', methods: ['GET'])]
    public function admin(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    #[Route('/admin/hilfe', name: 'website_admin_help', methods: ['GET'])]
    public function adminHelp(): Response
    {
        return $this->render('admin/help.html.twig');
    }

    #[Route('/guest/reservation', name: 'website_guest_reservation', methods: ['GET'])]
    public function guestReservation(): Response
    {
        return $this->render('guest/reservation.html.twig');
    }

    #[Route('/impressum', name: 'website_impressum', methods: ['GET'])]
    public function impressum(): Response
    {
        return $this->render('website/impressum.html.twig');
    }

    #[Route('/datenschutz', name: 'website_datenschutz', methods: ['GET'])]
    public function datenschutz(): Response
    {
        return $this->render('website/datenschutz.html.twig');
    }

    #[Route('/agb', name: 'website_agb', methods: ['GET'])]
    public function agb(): Response
    {
        return $this->render('website/agb.html.twig');
    }
}
