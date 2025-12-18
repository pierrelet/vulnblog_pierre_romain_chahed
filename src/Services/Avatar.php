<?php

namespace App\Services;

use Psr\Log\LoggerInterface;

class Avatar
{

    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    public function getFromUrl(string $url): string|false
    {
        // SSRF protection: validate URL and block dangerous schemes
        $parsedUrl = parse_url($url);
        
        if (!$parsedUrl || !isset($parsedUrl['scheme']) || !isset($parsedUrl['host'])) {
            $this->logger->error('Invalid URL format: ' . $url);
            return false;
        }
        
        // Only allow http and https schemes
        if (!in_array(strtolower($parsedUrl['scheme']), ['http', 'https'])) {
            $this->logger->error('Invalid URL scheme: ' . $parsedUrl['scheme']);
            return false;
        }
        
        // Block localhost and private IPs
        $host = strtolower($parsedUrl['host']);
        $blockedHosts = ['localhost', '127.0.0.1', '0.0.0.0', '::1'];
        if (in_array($host, $blockedHosts)) {
            $this->logger->error('Blocked localhost/private IP: ' . $host);
            return false;
        }
        
        // Block private IP ranges
        $ip = gethostbyname($host);
        if ($ip && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $this->logger->error('Blocked private/reserved IP: ' . $ip);
            return false;
        }
        
        // Use cURL with restrictions instead of file_get_contents
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // Don't follow redirects
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        
        $content = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($content === false || $httpCode !== 200 || !empty($error)) {
            $this->logger->error('Error fetching URL: ' . $error . ' (HTTP ' . $httpCode . ')');
            return false;
        }
        
        // Verify it's actually an image
        $imageInfo = @getimagesizefromstring($content);
        if ($imageInfo === false) {
            $this->logger->error('URL does not point to a valid image');
            return false;
        }
        
        return $content;
    }
}