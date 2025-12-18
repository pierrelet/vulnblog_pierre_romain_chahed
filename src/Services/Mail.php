<?php

namespace App\Services;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class Mail
{
    public function __construct(
        private string $sender,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $router,
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
    ) {}

    public function sendReset(array $emails, string $token): void
    {
        foreach ($emails as $emailAddress) {
            // Note: Token is already hashed in PasswordResetController, but we send plain token in email
            // The controller will hash it again for comparison
            $url = $this->router->generate('app_reset_password', [
                'email' => $emailAddress,
                'token' => $token
            ], UrlGeneratorInterface::ABSOLUTE_URL);

            $email = (new Email())
                ->from($this->sender)
                ->to($emailAddress)
                ->subject('Reset your password')
                ->html('<p>Click <a href="'.$url.'">here</a> to reset your password</p>');

            $this->mailer->send($email);
            
            // Note: Reset token is already set in PasswordResetController, no need to set it here
        }

    }
}