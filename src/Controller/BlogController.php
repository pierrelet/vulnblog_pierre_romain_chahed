<?php

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\Post;
use App\Repository\CommentRepository;
use App\Repository\PostRepository;
use App\Services\Analytics;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class BlogController extends AbstractController
{
    #[Route('/', name: 'app_blog')]
    public function index(PostRepository $postRepository, Analytics $analytics): Response
    {
        $analytics->track();
        return $this->render('blog/index.html.twig', [
            'posts' => $postRepository->findAllOrdered(),
        ]);
    }

    #[Route('/post/{post}', name: 'app_blog_post')]
    public function post(Post $post, CommentRepository $commentRepository, Analytics $analytics): Response
    {
        $analytics->track();
        return $this->render('blog/post.html.twig', [
            'post' => $post,
            'comments' => $commentRepository->findByPostOrdered($post->getId()),
        ]);
    }

    #[Route('/post/{post}/comment', name: 'app_blog_post_comment', methods: ['POST'])]
    public function comment(Post $post, Request $request, CommentRepository $commentRepository): Response
    {
        // If the user is not logged in, redirect to the login page
        if (!$this->getUser()) {
            return $this->redirectToRoute('app_login');
        }

        $comment = new Comment();
        $comment->setPost($post);
        $comment->setAuthor($this->getUser());
        $comment->setContent($request->get('comment'));
        $comment->setDate(new \DateTime());
        $commentRepository->save($comment, true);

        return $this->redirectToRoute('app_blog_post', ['post' => $post->getId()]);
    }

    #[Route('/search', name: 'app_blog_post_search', methods: ['GET'])]
    public function search(Request $request, PostRepository $postRepository): Response
    {
        $search = $request->get('s');
        $posts = $postRepository->search($search);

        return $this->render('blog/index.html.twig', [
            'search' => $search,
            'posts' => $posts,
        ]);
    }

    #[Route('/legal', name: 'app_legal')]
    public function legal(): Response
    {
        return $this->render('blog/legal.html.twig');
    }

    #[Route('/legal/content', name: 'app_legal_content', methods: ['GET'])]
    public function legalContent(Request $request): Response
    {
        $filename = $request->get('p');
        
        // Path traversal protection: validate filename (only alphanumeric, hyphens, underscores, dots)
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $filename)) {
            throw $this->createNotFoundException('Invalid filename');
        }
        
        $basePath = __DIR__ . '/../../templates/legal/';
        $contentPath = $basePath . $filename;
        
        // Use realpath to prevent path traversal
        $realPath = realpath($contentPath);
        $realBasePath = realpath($basePath);
        
        // Verify the file is within the legal directory
        if ($realPath === false || $realBasePath === false || strpos($realPath, $realBasePath) !== 0) {
            throw $this->createNotFoundException('File not found');
        }
        
        if (is_dir($realPath) || !file_exists($realPath)) {
            throw $this->createNotFoundException('File not found');
        }

        return new Response(file_get_contents($realPath));
    }
}
