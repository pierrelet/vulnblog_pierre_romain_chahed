<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Services\Avatar;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class UserController extends AbstractController
{
    #[Route('/user', name: 'app_user')]
    public function index(
        #[CurrentUser] ?User $user,
    ): Response
    {
        return $this->render('user/index.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route('/user/password/{user}', name: 'app_user_password', methods: ['POST'])]
    public function changePassword(User $user, Request $request, UserRepository $userRepository): Response
    {
        // IDOR fix: verify user can only change their own password
        if ($user !== $this->getUser()) {
            $this->addFlash('error', 'You cannot change other users password');
            return $this->redirectToRoute('app_user');
        }

        $password = $request->get('newPassword');
        $confirmPassword = $request->get('confirmPassword');

        if ($password !== $confirmPassword) {
            $this->addFlash('error', 'Passwords do not match');
            return $this->redirectToRoute('app_user');
        }

        // Use password_hash with bcrypt instead of MD5
        $user->setPassword(password_hash($password, PASSWORD_BCRYPT));

        $userRepository->save($user, true);

        $this->addFlash('success', 'Password changed successfully');
        return $this->redirectToRoute('app_user');
    }

    #[Route('/user/email/{user}', name: 'app_user_email', methods: ['POST'])]
    public function changeEmail(User $user, Request $request, UserRepository $userRepository): Response
    {
        // IDOR fix: verify user can only change their own email
        if ($user !== $this->getUser()) {
            $this->addFlash('error', 'You cannot change other users email');
            return $this->redirectToRoute('app_user');
        }

        $email = $request->get('newEmail');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->addFlash('error', 'Emails is not valid');
            return $this->redirectToRoute('app_user');
        }

        $user->setEmail($email);
        $userRepository->save($user, true);

        $this->addFlash('success', 'Email changed successfully');
        return $this->redirectToRoute('app_user');
    }

    #[Route('/user/avatar/{user}', name: 'app_user_avatar', methods: ['POST'])]
    public function uploadAvatar(Request $request, UserRepository $userRepository, User $user): Response
    {
        if ($user !== $this->getUser()) {
            $this->addFlash('error', 'You cannot change other users avatar');
            return $this->redirectToRoute('app_user');
        }

        // If the avatar file already exists, delete it
        if (!empty($user->getAvatar()) && file_exists($this->getParameter('avatars_directory') . '/' . $user->getAvatar())) {
            unlink($this->getParameter('avatars_directory') . '/' . $user->getAvatar());
        }

        $avatar = $request->files->get('avatar');

        if (empty($avatar)) {
            $this->addFlash('error', 'Avatar cannot be empty');
            return $this->redirectToRoute('app_user');
        }

        // Secure file upload: verify MIME type and that it's actually an image
        $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $mimeType = $avatar->getMimeType();
        
        if (!in_array($mimeType, $allowedMimeTypes)) {
            $this->addFlash('error', 'Invalid file type. Only images are allowed.');
            return $this->redirectToRoute('app_user');
        }

        // Verify it's actually an image using getimagesize
        $imageInfo = @getimagesize($avatar->getPathname());
        if ($imageInfo === false) {
            $this->addFlash('error', 'File is not a valid image.');
            return $this->redirectToRoute('app_user');
        }

        // If the avatar directory does not exist, create it
        if (!file_exists($this->getParameter('avatars_directory'))) {
            mkdir($this->getParameter('avatars_directory'));
        }

        // Use hash instead of md5 for filename generation (md5 is fine for this use case, but using hash for consistency)
        $avatarName = hash('sha256', uniqid()) . '.' . $avatar->guessExtension();
        $avatar->move($this->getParameter('avatars_directory'), $avatarName);

        $user->setAvatar($avatarName);
        $userRepository->save($user, true);

        $this->addFlash('success', 'Avatar changed successfully');
        return $this->redirectToRoute('app_user');
    }

    #[Route('/user/avatar/url/{user}', name: 'app_user_url_avatar', methods: ['POST'])]
    public function getAvatarFromUrl(
        Request $request,
        UserRepository $userRepository,
        User $user,
        Avatar $avatarService
    ): Response {
        if ($user !== $this->getUser()) {
            $this->addFlash('error', 'You cannot change other users avatar');
            return $this->redirectToRoute('app_user');
        }

        $url = $request->get('url');

        if (empty($url)) {
            $this->addFlash('error', 'URL cannot be empty');
            return $this->redirectToRoute('app_user');
        }
        // Get the content of the URL
        $content = $avatarService->getFromUrl($url);

        if ($content === false) {
            $this->addFlash('error', 'URL is not valid or cannot be reached');
            return $this->redirectToRoute('app_user');
        }

        // Get the file extension
        $avatarName = md5(uniqid()) . '.png';
        file_put_contents($this->getParameter('avatars_directory') . '/' . $avatarName, $content);

        $user->setAvatar($avatarName);
        $userRepository->save($user, true);

        $this->addFlash('success', 'Avatar changed successfully');
        return $this->redirectToRoute('app_user');
    }

    #[Route('/user/avatar/delete/{user}', name: 'app_user_avatar_delete', methods: ['GET'])]
    public function deleteAvatar(User $user, UserRepository $userRepository): Response
    {
        if (empty($user->getAvatar())) {
            $this->addFlash('error', 'No avatar to delete');
            return $this->redirectToRoute('app_user');
        }

        unlink($this->getParameter('avatars_directory') . '/' . $user->getAvatar());

        $user->setAvatar(null);
        $userRepository->save($user, true);

        $this->addFlash('success', 'Avatar deleted successfully');
        return $this->redirectToRoute('app_user');
    }

    #[Route('/user/avatar/resize/{user}', name: 'app_user_avatar_resize', methods: ['GET'])]
    public function resizeAvatar(User $user): Response
    {
        if ($user !== $this->getUser()) {
            $this->addFlash('error', 'You cannot change other users avatar');
            return $this->redirectToRoute('app_user');
        }

        $avatar = $user->getAvatar();

        if (empty($avatar)) {
            $this->addFlash('error', 'No avatar to resize');
            return $this->redirectToRoute('app_user');
        }

        $avatarFile = $this->getParameter('avatars_directory') . '/' . $avatar;
        
        // Use GD library instead of shell_exec to prevent command injection
        if (!file_exists($avatarFile)) {
            $this->addFlash('error', 'Avatar file not found');
            return $this->redirectToRoute('app_user');
        }
        
        $imageInfo = @getimagesize($avatarFile);
        if ($imageInfo === false) {
            $this->addFlash('error', 'Invalid image file');
            return $this->redirectToRoute('app_user');
        }
        
        $mimeType = $imageInfo['mime'];
        $width = $imageInfo[0];
        $height = $imageInfo[1];
        
        // Create image resource based on type
        switch ($mimeType) {
            case 'image/jpeg':
                $source = imagecreatefromjpeg($avatarFile);
                break;
            case 'image/png':
                $source = imagecreatefrompng($avatarFile);
                break;
            case 'image/gif':
                $source = imagecreatefromgif($avatarFile);
                break;
            default:
                $this->addFlash('error', 'Unsupported image type');
                return $this->redirectToRoute('app_user');
        }
        
        if ($source === false) {
            $this->addFlash('error', 'Failed to process image');
            return $this->redirectToRoute('app_user');
        }
        
        // Create resized image
        $newWidth = 200;
        $newHeight = 200;
        $resized = imagecreatetruecolor($newWidth, $newHeight);
        
        // Preserve transparency for PNG and GIF
        if ($mimeType === 'image/png' || $mimeType === 'image/gif') {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
            imagefill($resized, 0, 0, $transparent);
        }
        
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        
        // Save resized image
        switch ($mimeType) {
            case 'image/jpeg':
                imagejpeg($resized, $avatarFile, 90);
                break;
            case 'image/png':
                imagepng($resized, $avatarFile);
                break;
            case 'image/gif':
                imagegif($resized, $avatarFile);
                break;
        }
        
        imagedestroy($source);
        imagedestroy($resized);

        $this->addFlash('success', 'Avatar resized successfully');
        return $this->redirectToRoute('app_user');
    }

    #[Route('/user/about/', name: 'app_user_about', methods: ['POST'])]
    public function about(
        Request $request,
        EntityManagerInterface $entityManager,
        #[CurrentUser] ?User $user
    ): Response
    {
        $about = $request->get('about');
        $user->setAboutMe($about);
        $entityManager->flush();

        $this->addFlash('success', 'About changed successfully');
        return $this->redirectToRoute('app_user');
    }

    #[Route('/user/edit/', name: 'app_user_edit_form', methods: ['GET'])]
    public function editForm(
        #[CurrentUser] ?User $user,
    ): Response
    {
        return $this->render('user/edit.html.twig', ['user' => $user]);
    }

    #[Route('/user/edit/', name: 'app_user_edit', methods: ['POST'])]
    public function edit(
        Request $request,
        EntityManagerInterface $entityManager,
        #[CurrentUser] ?User $user
    ): Response
    {
        $user->fromArray($request->request->all());

        $entityManager->flush();

        $this->addFlash('success', 'User changed successfully');
        return $this->redirectToRoute('app_user');
    }

}
