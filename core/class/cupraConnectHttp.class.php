<?php

class cupraConnectHttp
{
    private $accountId;
    private $cookieFile;
    private $userAgent;

    public function __construct($accountId)
    {
        if (!is_string($accountId) || !preg_match('/^[a-f0-9]{24}$/', $accountId)) {
            throw new Exception('Identifiant de compte CUPRA invalide.');
        }

        $this->accountId = $accountId;

        $sessionDirectory = dirname(__FILE__) . '/../../data/sessions';
        $realDirectory = realpath($sessionDirectory);

        if ($realDirectory === false || !is_dir($realDirectory)) {
            throw new Exception('Répertoire des sessions CUPRA introuvable.');
        }

        if (!is_writable($realDirectory)) {
            throw new Exception('Répertoire des sessions CUPRA non accessible en écriture.');
        }

        $this->cookieFile = $realDirectory . '/' . $this->accountId . '.cookies';
        $this->userAgent = 'cupraConnect/1.0';

        if (!file_exists($this->cookieFile)) {
            $previousUmask = umask(0077);

            try {
                $created = file_put_contents($this->cookieFile, '', LOCK_EX);
            } finally {
                umask($previousUmask);
            }

            if ($created === false) {
                throw new Exception('Impossible de créer le fichier de session CUPRA.');
            }
        }

        clearstatcache(true, $this->cookieFile);

        $owner = fileowner($this->cookieFile);
        $effectiveUid = function_exists('posix_geteuid') ? posix_geteuid() : null;

        if ($owner === false || $effectiveUid === null || $owner !== $effectiveUid) {
            throw new Exception(
                'Fichier de session CUPRA appartenant à un autre utilisateur. ' .
                'Vérifie son propriétaire (utilisateur PHP/Apache).'
            );
        }

        if (!chmod($this->cookieFile, 0600)) {
            throw new Exception('Impossible de sécuriser les permissions du fichier de session CUPRA.');
        }

        if (!is_writable($this->cookieFile)) {
            throw new Exception('Fichier de session CUPRA non accessible en écriture.');
        }
    }

    /**
     * Vérifie qu'un hôte appartient aux domaines autorisés de Volkswagen.
     */
    private static function isAllowedHost($host)
    {
        if (!is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower($host);

        if ($host === 'identity.vwgroup.io') {
            return true;
        }

        $allowedDomains = array(
            'vwgroup-datahub.com',
            'drivesomethinggreater.com'
        );

        foreach ($allowedDomains as $domain) {
            if ($host === $domain ||
                substr($host, -strlen('.' . $domain)) === '.' . $domain) {
                return true;
            }
        }

        return false;
    }


    /**
     * Effectue une requête HTTP(S).
     *
     * Les redirections automatiques sont désactivées par défaut
     * afin de permettre le contrôle du parcours OIDC.
     */
    public function request($url, $options = array())
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new Exception('URL HTTP invalide.');
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if ($scheme !== 'https') {
            throw new Exception('Seules les connexions HTTPS sont autorisées.');
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (!self::isAllowedHost($host)) {
            throw new Exception('Domaine Volkswagen non autorisé.');
        }

        if (parse_url($url, PHP_URL_PORT) !== null) {
            throw new Exception('Les ports explicites dans une URL sont interdits.');
        }

        if (parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
            throw new Exception('Identifiants intégrés dans une URL interdits.');
        }

        $method = isset($options['method']) ? strtoupper($options['method']) : 'GET';
        $headers = array(
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: fr-FR,fr;q=0.9,en;q=0.8',
            'Upgrade-Insecure-Requests: 1'
        );

        if (isset($options['headers']) && is_array($options['headers'])) {
            $headers = array_merge($headers, $options['headers']);
        }
        $body = isset($options['body']) ? $options['body'] : null;
        $timeout = isset($options['timeout']) ? (int) $options['timeout'] : 30;

        $ch = curl_init();

        if ($ch === false) {
            throw new Exception('Impossible d’initialiser cURL.');
        }

        $responseHeaders = array();

        $curlOptions = array(
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => max(1, min($timeout, 120)),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => function ($curl, $header) use (&$responseHeaders) {
                $length = strlen($header);
                $line = trim($header);

                if ($line !== '' && strpos($line, ':') !== false) {
                    list($name, $value) = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))][] = trim($value);
                }

                return $length;
            }
        );

        if ($method === 'HEAD') {
            $curlOptions[CURLOPT_NOBODY] = true;
        } else {
            $curlOptions[CURLOPT_CUSTOMREQUEST] = $method;
        }

        if ($body !== null) {
            $curlOptions[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $curlOptions);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $curlErrno = curl_errno($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);

        curl_close($ch);

        if ($responseBody === false) {
            throw new Exception(
                'Erreur réseau CUPRA (cURL ' . $curlErrno . ').'
            );
        }

        return array(
            'status' => $httpCode,
            'headers' => $responseHeaders,
            'body' => $responseBody,
            'url' => $effectiveUrl,
            'error' => $curlError
        );
    }

    /**
     * Vérifie la présence d'un cookie dans la session du compte.
     *
     * La valeur du cookie n'est jamais retournée ni journalisée.
     */
    public function hasCookie($name)
    {
        if (!is_string($name) ||
            !preg_match('/^[A-Za-z0-9_~-]+$/', $name)) {
            return false;
        }

        if (!is_readable($this->cookieFile)) {
            return false;
        }

        $handle = fopen($this->cookieFile, 'rb');

        if ($handle === false) {
            return false;
        }

        try {
            while (($line = fgets($handle)) !== false) {
                if ($line === '') {
                    continue;
                }

                if (strpos($line, '#HttpOnly_') === 0) {
                    $line = substr($line, strlen('#HttpOnly_'));
                } elseif ($line[0] === '#') {
                    continue;
                }

                $fields = explode("\t", rtrim($line, "\r\n"));

                if (count($fields) >= 7 && $fields[5] === $name) {
                    return true;
                }
            }
        } finally {
            fclose($handle);
        }

        return false;
    }


    /**
     * Efface les cookies de ce compte uniquement.
     */
    public function clearCookies()
    {
        clearstatcache(true, $this->cookieFile);

        $owner = fileowner($this->cookieFile);
        $effectiveUid = function_exists('posix_geteuid') ? posix_geteuid() : null;

        if ($owner === false || $effectiveUid === null || $owner !== $effectiveUid) {
            throw new Exception('Impossible de réinitialiser la session CUPRA : propriétaire du fichier incorrect.');
        }

        if (file_put_contents($this->cookieFile, '', LOCK_EX) === false) {
            throw new Exception('Impossible de réinitialiser la session CUPRA.');
        }

        if (!chmod($this->cookieFile, 0600)) {
            throw new Exception('Impossible de sécuriser les permissions de la session CUPRA.');
        }

        return true;
    }
}
