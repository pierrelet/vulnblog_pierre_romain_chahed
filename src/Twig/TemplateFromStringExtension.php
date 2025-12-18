<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 *
 */
class TemplateFromStringExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        // Remove 'is_safe' => ['html'] to enable auto-escaping
        return [
            new TwigFunction('template_from_string', [$this, 'templateFromString'], ['needs_environment' => true]),
        ];
    }

    public function templateFromString($environment, $templateCode)
    {
        // Escape the input to prevent XSS
        $templateCode = htmlspecialchars($templateCode, ENT_QUOTES, 'UTF-8');
        $template = $environment->createTemplate($templateCode);
        return $template->render();
    }
}
