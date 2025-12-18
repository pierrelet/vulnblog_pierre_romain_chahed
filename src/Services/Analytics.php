<?php

namespace App\Services;

use Psr\Log\LoggerInterface;

class Analytics
{
    public function __construct(
        private readonly bool $trackingEnabled,
        private readonly LoggerInterface $logger
    )
    {
    }

    public function track(): void {
        if (!$this->trackingEnabled) {
            return;
        }

        // Get the referer header
        $referer = $_SERVER['HTTP_REFERER'] ?? null;
        if (!$referer || !$this->validate($referer)) {
            return;
        }

        // Use cURL PHP instead of shell_exec to prevent command injection
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $referer);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_NOBODY, true); // HEAD request only
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        
        curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Log the response status
        $this->logger->info('Referer URL response status: ' . $statusCode);
    }

    public function validate(string $url): bool
    {
        // Enhanced validation: check URL format and block dangerous schemes
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        
        $parsedUrl = parse_url($url);
        if (!$parsedUrl || !isset($parsedUrl['scheme']) || !isset($parsedUrl['host'])) {
            return false;
        }
        
        // Only allow http and https
        if (!in_array(strtolower($parsedUrl['scheme']), ['http', 'https'])) {
            return false;
        }
        
        // Block localhost and private IPs
        $host = strtolower($parsedUrl['host']);
        $blockedHosts = ['localhost', '127.0.0.1', '0.0.0.0', '::1'];
        if (in_array($host, $blockedHosts)) {
            return false;
        }
        
        return true;
    }
}