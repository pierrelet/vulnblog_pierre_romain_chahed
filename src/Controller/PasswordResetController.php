<?php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Services\Mail;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PasswordResetController extends AbstractController
{
    #[Route('/reset', name: 'app_reset')]
    public function index(
        Request $request,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
        Mail $mail
    ): Response
    {

        if ($request->getMethod() === 'POST') {
            $email = $request->get('email');
            if (empty($email)) {
                $this->addFlash('error', 'Email is required');
                return $this->redirectToRoute('app_reset');
            }

            // Fix: use findOneBy instead of findBy, and $email is a string not an array
            $user = $userRepository->findOneBy(['email' => $email]);
            if (!$user) {
                $this->addFlash('error', 'Email not found');
                return $this->redirectToRoute('app_reset');
            }
            
            // Store reset token in database (hashed) instead of plain text
            $resetToken = bin2hex(random_bytes(32));
            $hashedToken = hash('sha256', $resetToken);
            $user->setReset($hashedToken);
            $entityManager->flush();

            // Send reset token via email (use the plain token for the link, but store hashed)
            $mail->sendReset([$email], $resetToken);

            $this->addFlash('success', 'Password reset link sent to your email');
        }

        return $this->render('login/reset.html.twig', [
        ]);
    }

    #[Route('/reset/{email}/{token}', name: 'app_reset_password', methods: ['GET'])]
    public function showResetForm(
        string $email,
        string $token,
        UserRepository $userRepository,
    ): Response
    {
        // Verify token before showing form
        $user = $userRepository->findOneBy(['email' => $email]);
        $hashedToken = hash('sha256', $token);
        
        if (!$user || $user->getReset() !== $hashedToken) {
            $this->addFlash('error', 'Invalid reset link');
            return $this->redirectToRoute('app_reset');
        }

        return $this->render('login/reset_password.html.twig', [
            'email' => $email,
            'token' => $token,
        ]);
    }

    #[Route('/reset/{email}/{token}', name: 'app_reset_password_submit', methods: ['POST'])]
    public function resetPassword(
        Request $request,
        string $email,
        string $token,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
    ): Response
    {
        $password = $request->get('password');
        $confirmPassword = $request->get('confirmPassword');

        $user = $userRepository->findOneBy(['email' => $email]);
        
        // Verify token hash instead of plain text comparison
        $hashedToken = hash('sha256', $token);
        if (!$user || $user->getReset() !== $hashedToken) {
            $this->addFlash('error', 'Invalid reset link');
            return $this->redirectToRoute('app_reset');
        }

        if (empty($password) || $password !== $confirmPassword) {
            $this->addFlash('error', 'Passwords do not match or are empty');
            return $this->redirectToRoute('app_reset_password', ['email' => $email, 'token' => $token]);
        }

        // Use password_hash with bcrypt instead of MD5
        $user->setPassword(password_hash($password, PASSWORD_BCRYPT));
        $user->setReset(null);
        $entityManager->flush();

        $this->addFlash('success', 'Password reset successfully');
        return $this->redirectToRoute('app_login');
    }
}