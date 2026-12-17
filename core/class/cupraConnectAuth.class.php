<?php

require_once __DIR__ . '/cupraConnect.class.php';
require_once __DIR__ . '/cupraConnectHttp.class.php';

class cupraConnectAuth
{
    const IDENTITY_BASE = 'https://identity.vwgroup.io';
    const PORTAL_BASE = 'https://eu-data-act.vwgroup-datahub.com';

    const CLIENT_ID = 'f85e5b69-e3b2-43aa-9c0d-1b7d0e0b576f@apps_vw-dilab_com';
    const SCOPE = 'openid cars profile';
    const STATE = 'fr__fr__CUPRA';

    const LEGACY_PORTAL_HOSTS = array(
        'eu-data-act.drivesomethinggreater.com'
    );

    const PORTAL_DOMAINS = array(
        'vwgroup-datahub.com',
        'drivesomethinggreater.com'
    );

    const PORTAL_MOVE_STATUSES = array(301, 308);
    const CALLBACK_LOGIN_PATH = '/services/callbacklogin';

    const MARKETING_CALLBACK_PATHS = array(
        '/oidc/v1/oauth/client/callback',
        '/oidc/v1/oauth/client/callback/success'
    );

    const LOGIN_REDIRECT_STATUSES = array(301, 302, 303, 308);
    const MAX_LOGIN_REDIRECTS = 10;
    const MAX_LOGIN_FORMS = 3;


    /**
     * Construit l'URL OIDC d'autorisation CUPRA.
     *
     * Cette méthode ne réalise aucune connexion réseau.
     */
    public static function buildAuthorizeUrl($portalBase = self::PORTAL_BASE)
    {
        if (!is_string($portalBase) ||
            !filter_var($portalBase, FILTER_VALIDATE_URL)) {
            throw new Exception('Adresse du portail CUPRA invalide.');
        }

        $parts = parse_url($portalBase);

        if (!is_array($parts) ||
            strtolower($parts['scheme'] ?? '') !== 'https' ||
            !isset($parts['host']) ||
            !self::isPortalDomain($parts['host']) ||
            isset($parts['port']) ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') ||
            isset($parts['query']) ||
            isset($parts['fragment'])) {
            throw new Exception('Adresse du portail CUPRA non autorisée.');
        }

        $portalBase = 'https://' . strtolower(rtrim($parts['host'], '.'));

        $parameters = array(
            'client_id' => self::CLIENT_ID,
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'state' => self::STATE,
            'redirect_uri' => $portalBase . '/login',
            'prompt' => 'login'
        );

        return self::IDENTITY_BASE . '/oidc/v1/authorize?' .
            http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Analyse le premier formulaire HTML d'une page de connexion.
     *
     * Aucun JavaScript n'est exécuté.
     */
    public static function parseFirstForm($html)
    {
        if (!is_string($html) || $html === '') {
            return array(
                'found' => false,
                'action' => null,
                'fields' => array()
            );
        }

        $previousState = libxml_use_internal_errors(true);

        $dom = new DOMDocument();

        $loaded = $dom->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previousState);

        if (!$loaded) {
            return array(
                'found' => false,
                'action' => null,
                'fields' => array()
            );
        }

        $forms = $dom->getElementsByTagName('form');

        if ($forms->length === 0) {
            return array(
                'found' => false,
                'action' => null,
                'fields' => array()
            );
        }

        $form = $forms->item(0);
        $action = $form->hasAttribute('action')
            ? $form->getAttribute('action')
            : null;

        $fields = array();
        $inputs = $form->getElementsByTagName('input');

        foreach ($inputs as $input) {
            if (!$input->hasAttribute('name')) {
                continue;
            }

            $name = $input->getAttribute('name');

            if ($name === '') {
                continue;
            }

            $fields[$name] = $input->getAttribute('value');
        }

        return array(
            'found' => true,
            'action' => $action,
            'fields' => $fields
        );
    }


    /**
     * Extrait le premier objet JSON associé à templateModel.
     *
     * Respecte les chaînes JSON, les guillemets et les caractères échappés.
     */
    public static function extractTemplateModel($html)
    {
        if (!is_string($html) || $html === '') {
            return array();
        }

        $position = strpos($html, 'templateModel');

        if ($position === false) {
            return array();
        }

        $start = strpos($html, '{', $position);

        if ($start === false) {
            return array();
        }

        $depth = 0;
        $inString = false;
        $escaped = false;
        $length = strlen($html);

        for ($i = $start; $i < $length; $i++) {
            $char = $html[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;

                if ($depth === 0) {
                    $json = substr($html, $start, $i - $start + 1);
                    $decoded = json_decode($json, true);

                    return is_array($decoded) ? $decoded : array();
                }
            }
        }

        return array();
    }

    /**
     * Extrait le jeton csrf_token intégré dans la page.
     */
    public static function extractCsrf($html)
    {
        if (!is_string($html) || $html === '') {
            return null;
        }

        if (preg_match(
            '/csrf_token\s*[:=]\s*([\'"])(.*?)\1/s',
            $html,
            $matches
        )) {
            return $matches[2];
        }

        return null;
    }


    /**
     * Fusionne les champs du formulaire HTML, de templateModel et du CSRF.
     */
    public static function loginFields($html)
    {
        $form = self::parseFirstForm($html);
        $fields = $form['fields'];

        $model = self::extractTemplateModel($html);

        foreach (array('hmac', 'relayState') as $key) {
            if (
                isset($model[$key]) &&
                is_string($model[$key]) &&
                $model[$key] !== ''
            ) {
                $fields[$key] = $model[$key];
            }
        }

        if (
            !isset($fields['email']) &&
            isset($model['emailPasswordForm']['email']) &&
            is_string($model['emailPasswordForm']['email']) &&
            $model['emailPasswordForm']['email'] !== ''
        ) {
            $fields['email'] = $model['emailPasswordForm']['email'];
        }

        $csrf = self::extractCsrf($html);

        if ($csrf !== null && $csrf !== '' && !isset($fields['_csrf'])) {
            $fields['_csrf'] = $csrf;
        }

        return array(
            'found' => $form['found'],
            'action' => $form['action'],
            'fields' => $fields
        );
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
     * Résout une URL relative et contrôle strictement sa destination.
     */
    public static function resolveUrl($baseUrl, $target)
    {
        if (!is_string($baseUrl) || !is_string($target) ||
            $baseUrl === '' || $target === '') {
            throw new InvalidArgumentException('URL vide ou invalide.');
        }

        $base = parse_url($baseUrl);

        if (!is_array($base) || empty($base['scheme']) ||
            strtolower($base['scheme']) !== 'https' ||
            empty($base['host'])) {
            throw new InvalidArgumentException('URL de base HTTPS invalide.');
        }

        $baseHost = strtolower($base['host']);

        if (!self::isAllowedHost($baseHost)) {
            throw new InvalidArgumentException('Hôte de base non autorisé.');
        }

        if (isset($base['user']) || isset($base['pass']) ||
            isset($base['port'])) {
            throw new InvalidArgumentException('URL de base non autorisée.');
        }

        $targetParts = parse_url($target);

        if ($targetParts === false) {
            throw new InvalidArgumentException('URL cible invalide.');
        }

        if (isset($targetParts['user']) || isset($targetParts['pass'])) {
            throw new InvalidArgumentException('Identifiants URL interdits.');
        }

        if (isset($targetParts['scheme']) &&
            strtolower($targetParts['scheme']) !== 'https') {
            throw new InvalidArgumentException('Seules les URL HTTPS sont autorisées.');
        }

        if (isset($targetParts['port'])) {
            throw new InvalidArgumentException('Port URL non autorisé.');
        }

        if (!empty($targetParts['host'])) {
            $scheme = strtolower($targetParts['scheme'] ?? '');

            if ($scheme !== 'https') {
                throw new InvalidArgumentException('URL absolue non HTTPS.');
            }

            $host = strtolower($targetParts['host']);

            if (!self::isAllowedHost($host)) {
                throw new InvalidArgumentException('Hôte cible non autorisé.');
            }

            return $target;
        }

        $scheme = 'https';
        $host = $baseHost;
        $port = isset($base['port']) ? ':' . $base['port'] : '';
        $authority = $scheme . '://' . $host . $port;

        if (isset($targetParts['path']) && $targetParts['path'] !== '') {
            $path = $targetParts['path'];

            if (substr($path, 0, 1) !== '/') {
                $basePath = $base['path'] ?? '/';
                $directory = substr($basePath, 0, strrpos($basePath, '/') + 1);
                $path = $directory . $path;
            }

            $segments = array();

            foreach (explode('/', $path) as $segment) {
                if ($segment === '' || $segment === '.') {
                    continue;
                }

                if ($segment === '..') {
                    array_pop($segments);
                } else {
                    $segments[] = $segment;
                }
            }

            $path = '/' . implode('/', $segments);

            if (substr($targetParts['path'], -1) === '/' && substr($path, -1) !== '/') {
                $path .= '/';
            }
        } else {
            $path = $base['path'] ?? '/';
        }

        $query = array_key_exists('query', $targetParts)
            ? '?' . $targetParts['query']
            : (empty($targetParts['path']) && isset($base['query'])
                ? '?' . $base['query']
                : '');

        $fragment = isset($targetParts['fragment'])
            ? '#' . $targetParts['fragment']
            : '';

        return $authority . $path . $query . $fragment;
    }


    /**
     * Analyse et valide la destination d'une redirection HTTP.
     *
     * Ne réalise aucune requête réseau.
     * Retourne la destination autorisée ou null.
     * Un déplacement permanent du portail déclenche une exception dédiée.
     */
    public static function getRedirectTarget($response, $portalBase = self::PORTAL_BASE)
    {
        if (!is_array($response)) {
            return null;
        }

        $status = $response['status'] ?? null;
        $status = is_numeric($status) ? (int) $status : null;

        if (!in_array($status, self::LOGIN_REDIRECT_STATUSES, true)) {
            return null;
        }

        $sourceUrl = $response['url'] ?? '';

        if (!is_string($sourceUrl) || $sourceUrl === '') {
            return null;
        }

        $headers = $response['headers'] ?? array();

        if (!is_array($headers)) {
            return null;
        }

        $location = null;

        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'location') {
                $location = is_array($value) ? end($value) : $value;
                break;
            }
        }

        if (!is_string($location) || trim($location) === '') {
            return null;
        }

        $source = parse_url($sourceUrl);

        if (!is_array($source) ||
            ($source['scheme'] ?? '') !== 'https' ||
            isset($source['user']) ||
            isset($source['pass']) ||
            isset($source['port'])) {
            throw new Exception('URL source de redirection invalide.');
        }

        $sourceHost = strtolower($source['host'] ?? '');
        $identityHost = 'identity.vwgroup.io';

        if ($sourceHost !== $identityHost &&
            !self::isPortalDomain($sourceHost)) {
            throw new Exception('Hôte source de redirection non autorisé.');
        }

        try {
            $targetUrl = self::resolveUrl($sourceUrl, trim($location));
        } catch (Throwable $e) {
            $movedTo = self::portalMoveTarget($response);

            if ($movedTo !== null) {
                throw new Exception('PORTAL_MOVED:' . $movedTo);
            }

            throw new Exception('Destination de redirection non autorisée.');
        }

        $target = parse_url($targetUrl);

        if (!is_array($target) ||
            ($target['scheme'] ?? '') !== 'https') {
            throw new Exception('Redirection HTTPS obligatoire.');
        }

        $targetHost = strtolower($target['host'] ?? '');

        if ($targetHost !== $identityHost &&
            !self::isPortalDomain($targetHost)) {
            throw new Exception('Hôte de redirection non autorisé.');
        }

        $portalParts = parse_url($portalBase);
        $portalHost = is_array($portalParts)
            ? strtolower($portalParts['host'] ?? '')
            : '';

        if ($targetHost !== $identityHost &&
            self::isPortalDomain($targetHost) &&
            $targetHost !== $portalHost &&
            !in_array($targetHost, self::LEGACY_PORTAL_HOSTS, true)) {
            $movedTo = self::portalMoveTarget($response);

            if ($movedTo !== null) {
                throw new Exception('PORTAL_MOVED:' . $movedTo);
            }

            throw new Exception('Redirection vers un portail inattendu.');
        }

        if ($targetHost !== $identityHost &&
            $targetHost !== $portalHost &&
            !in_array($targetHost, self::LEGACY_PORTAL_HOSTS, true)) {
            throw new Exception('Redirection vers un portail inattendu.');
        }

        return $targetUrl;
    }


    /**
     * Détecte un formulaire de connexion signin-service ou Auth0.
     *
     * Les pages d'inscription ne sont jamais considérées comme des connexions.
     */
    public static function detectLoginForm($url, $html)
    {
        $login = self::loginFields($html);
        $fields = $login['fields'];
        $model = self::extractTemplateModel($html);

        $hints = array(
            $login['action'] ?? '',
            parse_url($url, PHP_URL_PATH) ?: '',
            is_string($model['postAction'] ?? null) ? $model['postAction'] : '',
            is_string($model['template'] ?? null) ? $model['template'] : ''
        );

        $hints = array_map('strtolower', $hints);

        foreach ($hints as $hint) {
            if (strpos($hint, 'register') !== false ||
                strpos($hint, 'signup') !== false) {
                return null;
            }
        }

        $isSigninService = isset($fields['hmac']) &&
            $fields['hmac'] !== '' &&
            isset($fields['_csrf']) &&
            $fields['_csrf'] !== '';

        if ($isSigninService) {
            $asksPassword = false;

            foreach ($hints as $hint) {
                if (strpos($hint, 'authenticate') !== false) {
                    $asksPassword = true;
                    break;
                }
            }

            $action = $login['action'];

            if (is_string($action) && $action !== '') {
                $postUrl = self::resolveUrl($url, $action);
            } elseif ($asksPassword) {
                $postUrl = strtok($url, '?');
            } else {
                $postUrl = $url;
            }

            return array(
                'kind' => 'signin-service',
                'fields' => $fields,
                'post_url' => $postUrl,
                'identifier_fields' => array('email'),
                'asks_password' => $asksPassword
            );
        }

        $identifierFields = array();

        foreach (array('username', 'email') as $name) {
            if (array_key_exists($name, $fields)) {
                $identifierFields[] = $name;
            }
        }

        $asksPassword = array_key_exists('password', $fields);

        if (count($identifierFields) === 0 && !$asksPassword) {
            return null;
        }

        $action = $login['action'];
        $postUrl = is_string($action) && $action !== ''
            ? self::resolveUrl($url, $action)
            : $url;

        return array(
            'kind' => 'form',
            'fields' => $fields,
            'post_url' => $postUrl,
            'identifier_fields' => $identifierFields,
            'asks_password' => $asksPassword
        );
    }


    /**
     * Prépare les champs d'un formulaire avec les identifiants du compte.
     */
    public static function filledLoginForm($loginForm, $email, $password)
    {
        if (!is_array($loginForm) ||
            !isset($loginForm['fields']) ||
            !is_array($loginForm['fields']) ||
            !isset($loginForm['identifier_fields']) ||
            !is_array($loginForm['identifier_fields'])) {
            throw new InvalidArgumentException('Formulaire de connexion invalide.');
        }

        if (!is_string($email) || $email === '') {
            throw new InvalidArgumentException('Adresse e-mail manquante.');
        }

        $data = $loginForm['fields'];

        foreach ($loginForm['identifier_fields'] as $name) {
            if (!is_string($name) || $name === '') {
                throw new InvalidArgumentException('Champ d’identification invalide.');
            }

            $data[$name] = $email;
        }

        if (!empty($loginForm['asks_password'])) {
            if (!is_string($password) || $password === '') {
                throw new InvalidArgumentException('Mot de passe manquant.');
            }

            $data['password'] = $password;
        }

        return $data;
    }


    /**
     * Extrait le callback OIDC d'une page de consentement marketing facultatif.
     *
     * Ne donne aucun consentement : retourne uniquement un callback
     * Identity HTTPS dont le chemin est explicitement autorisé.
     */
    public static function marketingConsentCallback($url)
    {
        if (!is_string($url) || $url === '') {
            return null;
        }

        $parsed = parse_url($url);

        if (!is_array($parsed) ||
            ($parsed['scheme'] ?? '') !== 'https' ||
            strtolower($parsed['host'] ?? '') !== 'identity.vwgroup.io' ||
            isset($parsed['port']) ||
            isset($parsed['user']) ||
            isset($parsed['pass']) ||
            strpos($parsed['path'] ?? '', '/consent/marketing/') === false) {
            return null;
        }

        $query = array();
        parse_str($parsed['query'] ?? '', $query);

        $callback = $query['callback'] ?? '';

        if (!is_string($callback) || $callback === '') {
            return null;
        }

        $target = parse_url($callback);

        if (!is_array($target) ||
            ($target['scheme'] ?? '') !== 'https' ||
            strtolower($target['host'] ?? '') !== 'identity.vwgroup.io' ||
            isset($target['port']) ||
            isset($target['user']) ||
            isset($target['pass']) ||
            !in_array($target['path'] ?? '', self::MARKETING_CALLBACK_PATHS, true)) {
            return null;
        }

        $callbackQuery = array();
        parse_str($target['query'] ?? '', $callbackQuery);

        $encodedQuery = http_build_query(
            $callbackQuery,
            '',
            '&',
            PHP_QUERY_RFC3986
        );

        return 'https://identity.vwgroup.io' . $target['path'] .
            ($encodedQuery !== '' ? '?' . $encodedQuery : '');
    }


    /**
     * Prépare le saut de la page facultative de consentement marketing v2.
     *
     * Retourne l'URL POST /skip et les champs relayState/state.
     * Aucun consentement n'est donné et aucune requête n'est envoyée ici.
     */
    public static function marketingConsentV2Skip($url)
    {
        if (!is_string($url) || $url === '') {
            return null;
        }

        $parsed = parse_url($url);

        if (!is_array($parsed) ||
            ($parsed['scheme'] ?? '') !== 'https' ||
            strtolower($parsed['host'] ?? '') !== 'identity.vwgroup.io' ||
            isset($parsed['port']) ||
            isset($parsed['user']) ||
            isset($parsed['pass'])) {
            return null;
        }

        $path = rtrim($parsed['path'] ?? '', '/');

        if ($path !== '/v2/login/ui/marketing-consent') {
            return null;
        }

        $rawQuery = $parsed['query'] ?? '';
        $parameterCounts = array(
            'relayState' => 0,
            'state' => 0
        );

        foreach (explode('&', $rawQuery) as $parameter) {
            $parts = explode('=', $parameter, 2);
            $name = urldecode($parts[0]);

            if (array_key_exists($name, $parameterCounts)) {
                $parameterCounts[$name]++;
            }
        }

        if ($parameterCounts['relayState'] !== 1 ||
            $parameterCounts['state'] !== 1) {
            return null;
        }

        $query = array();
        parse_str($rawQuery, $query);

        $relayState = $query['relayState'] ?? '';
        $state = $query['state'] ?? '';

        if (!is_string($relayState) || $relayState === '' ||
            !is_string($state) || $state === '') {
            return null;
        }

        return array(
            'skip_url' => 'https://identity.vwgroup.io' . $path . '/skip',
            'form' => array(
                'relayState' => $relayState,
                'state' => $state
            )
        );
    }


    /**
     * Vérifie si une URL correspond au callback OIDC du portail.
     */
    public static function isPortalCallback($url)
    {
        if (!is_string($url) || $url === '') {
            return false;
        }

        $parsed = parse_url($url);

        if (!is_array($parsed) ||
            ($parsed['scheme'] ?? '') !== 'https' ||
            !self::isPortalDomain($parsed['host'] ?? '') ||
            isset($parsed['user']) ||
            isset($parsed['pass']) ||
            isset($parsed['port'])) {
            return false;
        }

        $path = $parsed['path'] ?? '';

        return $path === self::CALLBACK_LOGIN_PATH;
    }


    /**
     * Vérifie si un hôte appartient aux domaines des portails VW.
     */
    public static function isPortalDomain($host)
    {
        if (!is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower(rtrim($host, '.'));

        foreach (self::PORTAL_DOMAINS as $domain) {
            if ($host === $domain ||
                substr($host, -strlen('.' . $domain)) === '.' . $domain) {
                return true;
            }
        }

        return false;
    }


    /**
     * Détecte un déplacement permanent du portail VW.
     *
     * Retourne uniquement la nouvelle URL de base, ou null.
     */
    public static function portalMoveTarget($response)
    {
        if (!is_array($response)) {
            return null;
        }

        $status = $response['status'] ?? null;

        if (!in_array($status, self::PORTAL_MOVE_STATUSES, true)) {
            return null;
        }

        $sourceUrl = $response['url'] ?? '';

        if (!is_string($sourceUrl) || $sourceUrl === '') {
            return null;
        }

        $source = parse_url($sourceUrl);

        if (!is_array($source) ||
            ($source['scheme'] ?? '') !== 'https' ||
            isset($source['user']) ||
            isset($source['pass']) ||
            isset($source['port'])) {
            return null;
        }

        $sourceHost = strtolower(rtrim($source['host'] ?? '', '.'));

        if (!self::isPortalDomain($sourceHost)) {
            return null;
        }

        $headers = $response['headers'] ?? array();

        if (!is_array($headers)) {
            return null;
        }

        $location = null;

        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'location') {
                $location = is_array($value) ? end($value) : $value;
                break;
            }
        }

        if (!is_string($location) || $location === '') {
            return null;
        }

        $locationParts = parse_url($location);

        if ($locationParts === false ||
            isset($locationParts['user']) ||
            isset($locationParts['pass'])) {
            return null;
        }

        if (!empty($locationParts['host'])) {
            if (isset($locationParts['scheme'])) {
                if (strtolower($locationParts['scheme']) !== 'https') {
                    return null;
                }
                $targetUrl = $location;
            } elseif (substr($location, 0, 2) === '//') {
                $targetUrl = 'https:' . $location;
            } else {
                return null;
            }
        } else {
            try {
                $targetUrl = self::resolveUrl($sourceUrl, $location);
            } catch (Throwable $e) {
                return null;
            }
        }

        $target = parse_url($targetUrl);

        if (!is_array($target) ||
            ($target['scheme'] ?? '') !== 'https' ||
            isset($target['user']) ||
            isset($target['pass']) ||
            isset($target['port'])) {
            return null;
        }

        $targetHost = strtolower(rtrim($target['host'] ?? '', '.'));

        if ($targetHost === $sourceHost ||
            in_array($targetHost, self::LEGACY_PORTAL_HOSTS, true) ||
            !self::isPortalDomain($targetHost)) {
            return null;
        }

        return 'https://' . $targetHost;
    }

    /**
     * Vérifie la structure d'une réponse du client HTTP.
     */
    private static function isValidHttpResponse($response)
    {
        if (!is_array($response)) {
            return false;
        }

        $status = $response['status'] ?? null;

        return is_numeric($status) &&
            (int) $status >= 100 &&
            (int) $status <= 599 &&
            isset($response['url']) &&
            is_string($response['url']) &&
            $response['url'] !== '' &&
            isset($response['headers']) &&
            is_array($response['headers']) &&
            isset($response['body']) &&
            is_string($response['body']);
    }


    /**
     * Suit manuellement les redirections après la connexion.
     *
     * Les redirections automatiques cURL restent désactivées.
     * Le consentement marketing facultatif n'est jamais accepté.
     */
    public static function followLoginRedirects(
        $response,
        $httpClient,
        $portalBase = self::PORTAL_BASE
    ) {
        if (!($httpClient instanceof cupraConnectHttp)) {
            throw new InvalidArgumentException('Client HTTP invalide.');
        }

        if (!self::isValidHttpResponse($response)) {
            throw new InvalidArgumentException('Réponse HTTP initiale invalide.');
        }

        self::checkLoginAvailability($response, 'le suivi des redirections');

        $skippedV2 = false;

        for ($hop = 0; $hop < self::MAX_LOGIN_REDIRECTS; $hop++) {
            $responseUrl = $response['url'] ?? '';

            if (!is_string($responseUrl) || $responseUrl === '') {
                throw new Exception('URL de réponse manquante pendant la connexion.');
            }

            $currentUrl = self::resolveUrl($portalBase, $responseUrl);

            // Le callback final pose le cookie de session : ne pas le dépasser.
            if (self::isPortalCallback($currentUrl)) {
                return $response;
            }

            $status = $response['status'] ?? 0;
            $status = is_numeric($status) ? (int) $status : 0;

            // Consentement marketing v2 : utiliser Skip une seule fois.
            $skip = null;

            if (!$skippedV2 && $status >= 100 && $status < 400) {
                $skip = self::marketingConsentV2Skip($currentUrl);
            }

            if ($skip !== null) {
                if (!isset($skip['skip_url'], $skip['form']) ||
                    !is_string($skip['skip_url']) ||
                    !is_array($skip['form'])) {
                    throw new Exception('Formulaire de saut du consentement invalide.');
                }

                $skipUrl = self::resolveUrl($currentUrl, $skip['skip_url']);

                $response = $httpClient->request($skipUrl, array(
                    'method' => 'POST',
                    'headers' => array(
                        'Referer: ' . $currentUrl,
                        'Origin: ' . self::IDENTITY_BASE,
                        'Content-Type: application/x-www-form-urlencoded'
                    ),
                    'body' => http_build_query(
                        $skip['form'],
                        '',
                        '&',
                        PHP_QUERY_RFC3986
                    )
                ));

                if (!self::isValidHttpResponse($response)) {
                    throw new Exception('Réponse HTTP invalide après le saut du consentement.');
                }

                self::checkLoginAvailability($response, 'le saut du consentement marketing');

                $skippedV2 = true;
                continue;
            }

            if (!in_array($status, self::LOGIN_REDIRECT_STATUSES, true)) {
                return $response;
            }

            $targetUrl = self::getRedirectTarget($response, $portalBase);

            if ($targetUrl === null) {
                return $response;
            }

            // Consentement marketing classique : suivre uniquement le callback.
            $marketingCallback = self::marketingConsentCallback($targetUrl);

            if ($marketingCallback !== null) {
                $targetUrl = self::resolveUrl($currentUrl, $marketingCallback);
            }

            $response = $httpClient->request($targetUrl, array(
                'headers' => array(
                    'Referer: ' . $currentUrl
                )
            ));

            if (!self::isValidHttpResponse($response)) {
                throw new Exception('Réponse HTTP invalide après une redirection.');
            }

            self::checkLoginAvailability($response, 'le suivi d’une redirection');

        }

        throw new Exception(
            'La chaîne de redirections CUPRA a dépassé ' .
            self::MAX_LOGIN_REDIRECTS . ' étapes.'
        );
    }


    /**
     * Détecte les indisponibilités du service d'identité Volkswagen.
     *
     * Les erreurs 429, 404 et 5xx ne doivent pas être confondues
     * avec un refus des identifiants.
     */
    private static function checkLoginAvailability($response, $step)
    {
        if (!self::isValidHttpResponse($response)) {
            throw new Exception('Réponse HTTP invalide pendant ' . $step . '.');
        }

        $status = (int) $response['status'];

        if ($status === 429) {
            $retryAfter = null;
            $headers = $response['headers'];
            $header = $headers['retry-after'] ?? null;

            if (is_array($header)) {
                $header = end($header);
            }

            if (is_string($header) && trim($header) !== '') {
                $header = trim($header);

                if (ctype_digit($header)) {
                    $retryAfter = (int) $header;
                } else {
                    $timestamp = strtotime($header);

                    if ($timestamp !== false) {
                        $retryAfter = max(0, $timestamp - time());
                    }
                }
            }

            $message = 'Connexion CUPRA limitée par le service Volkswagen (HTTP 429).';

            if ($retryAfter !== null) {
                $message .= ' Réessayer dans ' . $retryAfter . ' seconde(s).';
            }

            throw new Exception($message);
        }

        if ($status === 404 || $status >= 500) {
            $path = strtolower((string) parse_url($response['url'], PHP_URL_PATH));

            if (strpos($path, 'terms-and-conditions') !== false ||
                strpos($path, 'marketing-consent') !== false ||
                preg_match('~/signin-service/.*/consent(?:/|$)~', $path)) {
                throw new Exception(
                    'Une intervention est nécessaire sur le portail Volkswagen ' .
                    '(conditions ou consentement). Ouvre le portail dans un navigateur ' .
                    'et réponds aux pages demandées. Si « Pas maintenant » est proposé, ' .
                    'tu peux le choisir. Aucun consentement n’a été donné automatiquement.'
                );
            }         
            throw new Exception(
                'Service d’identité Volkswagen indisponible pendant ' .
                $step . ' (HTTP ' . $status . '). Ce problème ne signifie ' .
                'pas que les identifiants sont incorrects.'
            );
        }
    }


    /**
     * Détecte le retour à une page de connexion après l'envoi du mot de passe.
     */
    private static function isSignInPageAgain($url, $html)
    {
        if (!is_string($url) || !is_string($html)) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === 'identity.vwgroup.io' &&
            self::detectLoginForm($url, $html) !== null;
    }

    /**
     * Extrait un message d'erreur du templateModel VW, si présent.
     */
    private static function loginError($html)
    {
        $model = self::extractTemplateModel($html);
        $error = $model['error'] ?? ($model['errorCode'] ?? null);

        if (is_array($error)) {
            $message = $error['text'] ?? ($error['errorCode'] ?? null);
            if (is_string($message) && trim($message) !== '') {
                return trim($message);
            }

            return 'Une erreur de connexion a été signalée par Volkswagen.';
        }

        return is_string($error) && trim($error) !== ''
            ? trim($error)
            : null;
    }


    /**
     * Envoie un formulaire d'authentification uniquement au serveur Identity VW.
     */
    private static function postLoginForm($httpClient, $postUrl, $referer, $fields)
    {
        if (!($httpClient instanceof cupraConnectHttp)) {
            throw new InvalidArgumentException('Client HTTP invalide.');
        }

        foreach (array($postUrl, $referer) as $url) {
            if (!is_string($url) ||
                strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https' ||
                strtolower((string) parse_url($url, PHP_URL_HOST)) !== 'identity.vwgroup.io' ||
                parse_url($url, PHP_URL_PORT) !== null ||
                parse_url($url, PHP_URL_USER) !== null ||
                parse_url($url, PHP_URL_PASS) !== null) {
                throw new Exception('URL de formulaire Identity Volkswagen non autorisée.');
            }
        }

        if (!is_array($fields)) {
            throw new InvalidArgumentException('Champs de formulaire invalides.');
        }

        foreach ($fields as $name => $value) {
            if (!is_string($name) ||
                !(is_string($value) || is_numeric($value) || is_bool($value) || $value === null)) {
                throw new InvalidArgumentException('Champ de formulaire non valide.');
            }
        }

        $response = $httpClient->request($postUrl, array(
            'method' => 'POST',
            'headers' => array(
                'Referer: ' . $referer,
                'Origin: ' . self::IDENTITY_BASE,
                'Content-Type: application/x-www-form-urlencoded'
            ),
            'body' => http_build_query($fields, '', '&', PHP_QUERY_RFC3986)
        ));

        self::checkLoginAvailability($response, 'l’envoi du formulaire de connexion');

        return $response;
    }


    /**
     * Orchestre le parcours OIDC complet d'un compte CUPRA.
     *
     * Ne retourne true qu'après le callback du portail et la présence
     * du cookie access_token. Aucune acceptation de conditions ou
     * de consentement marketing n'est effectuée.
     */
    private static function runLoginFlow($httpClient, $credentials)
    {
        if (!($httpClient instanceof cupraConnectHttp)) {
            throw new InvalidArgumentException('Client HTTP invalide.');
        }

        if (!is_array($credentials) ||
            !isset($credentials['email'], $credentials['password']) ||
            !is_string($credentials['email']) ||
            !is_string($credentials['password']) ||
            $credentials['email'] === '' ||
            $credentials['password'] === '') {
            throw new InvalidArgumentException('Identifiants CUPRA invalides.');
        }

        $portalBase = self::PORTAL_BASE;
        $portalMoveRetried = false;
        $emailSubmitted = false;
        $passwordSubmitted = false;
        $formCount = 0;

        $response = self::startLogin($httpClient, $portalBase);

        while (true) {
            try {
                $response = self::followLoginRedirects(
                    $response,
                    $httpClient,
                    $portalBase
                );
            } catch (Exception $e) {
                $message = $e->getMessage();

                if (strpos($message, 'PORTAL_MOVED:') === 0 &&
                    !$portalMoveRetried) {
                    $newPortalBase = substr($message, strlen('PORTAL_MOVED:'));

                    // Revalider strictement la nouvelle base avant toute requête.
                    self::buildAuthorizeUrl($newPortalBase);

                    $portalBase = $newPortalBase;
                    $portalMoveRetried = true;
                    $emailSubmitted = false;
                    $passwordSubmitted = false;
                    $formCount = 0;

                    $response = self::startLogin($httpClient, $portalBase);
                    continue;
                }

                throw $e;
            }

            if (self::finishLogin($response, $httpClient)) {
                return true;
            }

            $url = $response['url'] ?? '';
            $html = $response['body'] ?? '';
            $status = (int) ($response['status'] ?? 0);

            if (!is_string($url) || !is_string($html)) {
                throw new Exception('Réponse de connexion CUPRA invalide.');
            }

            $path = strtolower((string) parse_url($url, PHP_URL_PATH));

            if (strpos($path, 'terms-and-conditions') !== false ||
                strpos($path, 'marketing-consent') !== false ||
                preg_match('~/signin-service/.*/consent(?:/|$)~', $path)) {
                throw new Exception(
                    'Une intervention est nécessaire sur le portail Volkswagen ' .
                    '(conditions ou consentement). Ouvre le portail dans un navigateur ' .
                    'et réponds aux pages demandées. Si « Pas maintenant » est proposé, ' .
                    'tu peux le choisir. Aucun consentement n’a été donné automatiquement.'
                );
            }

            if ($status >= 400 && self::isSignInPageAgain($url, $html)) {
                throw new Exception(
                    $passwordSubmitted
                        ? 'Connexion CUPRA refusée : vérifie ton adresse e-mail et ton mot de passe.'
                        : 'Le portail Volkswagen a refusé la première étape de connexion.'
                );
            }

            if ($status >= 400) {
                $error = self::loginError($html);

                throw new Exception(
                    $error !== null
                        ? 'Connexion CUPRA refusée : ' . $error
                        : 'Connexion CUPRA refusée par le portail (HTTP ' . $status . ').'
                );
            }

            if (self::isSignInPageAgain($url, $html) && $passwordSubmitted) {
                throw new Exception(
                    'Connexion CUPRA refusée : vérifie ton adresse e-mail et ton mot de passe.'
                );
            }

            $host = strtolower((string) parse_url($url, PHP_URL_HOST));

            if ($host !== 'identity.vwgroup.io') {
                throw new Exception(
                    'La connexion CUPRA n’a pas abouti au callback attendu du portail.'
                );
            }

            $loginForm = self::detectLoginForm($url, $html);

            if ($loginForm === null) {
                $error = self::loginError($html);

                throw new Exception(
                    $error !== null
                        ? 'Le portail Volkswagen n’a pas présenté de formulaire de connexion : ' . $error
                        : 'Aucun formulaire de connexion CUPRA reconnu. Une intervention peut être nécessaire.'
                );
            }

            if (++$formCount > self::MAX_LOGIN_FORMS) {
                throw new Exception(
                    'Le parcours de connexion CUPRA a dépassé le nombre maximal de formulaires.'
                );
            }

            $asksPassword = !empty($loginForm['asks_password']);

            if (!$asksPassword && $emailSubmitted) {
                throw new Exception(
                    'Le portail Volkswagen n’a pas progressé après l’envoi de l’adresse e-mail.'
                );
            }

            if ($asksPassword && $passwordSubmitted) {
                throw new Exception(
                    'Le portail Volkswagen redemande le mot de passe. Connexion interrompue.'
                );
            }

            $fields = self::filledLoginForm(
                $loginForm,
                $credentials['email'],
                $credentials['password']
            );

            $referer = $url;
            $postUrl = $loginForm['post_url'] ?? '';

            $response = self::postLoginForm(
                $httpClient,
                $postUrl,
                $referer,
                $fields
            );

            if ($asksPassword) {
                $passwordSubmitted = true;
            } else {
                $emailSubmitted = true;
            }
        }
    }


    /**
     * Lance l'authentification d'un compte CUPRA.
     *
     * Les cookies sont conservés entre les appels pour préserver
     * une éventuelle session déjà valide.
     */
    public static function loginAccount($accountId)
    {
        $credentials = self::getValidatedAccountCredentials($accountId);

        $httpClient = new cupraConnectHttp($accountId);

        return self::runLoginFlow($httpClient, $credentials);
    }


    /**
     * Retourne un client HTTP disposant d'une session CUPRA initialisée.
     *
     * La présence du cookie access_token permet de réutiliser la session,
     * mais ne garantit pas à elle seule que le jeton soit encore valide.
     * Une réponse HTTP 401 devra être traitée par l'appelant.
     */
    public static function getAuthenticatedHttpClient($accountId, $forceLogin = false)
    {
        $credentials = self::getValidatedAccountCredentials($accountId);
        $httpClient = new cupraConnectHttp($accountId);

        if ($forceLogin || !$httpClient->hasCookie('access_token')) {
            if (!self::runLoginFlow($httpClient, $credentials)) {
                throw new Exception('La connexion CUPRA n’a pas pu être confirmée.');
            }
        }

        return $httpClient;
    }


    /**
     * Récupère et valide les identifiants d'un compte CUPRA activé.
     */
    private static function getValidatedAccountCredentials($accountId)
    {
        if (!is_string($accountId) ||
            !preg_match('/^[a-f0-9]{24}$/', $accountId)) {
            throw new InvalidArgumentException('Identifiant de compte CUPRA invalide.');
        }

        $account = cupraConnect::getAccountCredentials($accountId);

        if (!is_array($account)) {
            throw new Exception('Compte CUPRA introuvable.');
        }

        if (empty($account['enabled'])) {
            throw new Exception('Ce compte CUPRA est désactivé.');
        }

        $email = $account['email'] ?? '';
        $password = $account['password'] ?? '';

        if (!is_string($email) ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Adresse e-mail CUPRA invalide.');
        }

        if (!is_string($password) || $password === '') {
            throw new Exception('Mot de passe CUPRA manquant.');
        }

        return array(
            'id' => $accountId,
            'email' => $email,
            'password' => $password
        );
    }


    /**
     * Démarre le parcours OIDC CUPRA sans soumettre de formulaire.
     */
    private static function startLogin($httpClient, $portalBase = self::PORTAL_BASE)
    {
        if (!($httpClient instanceof cupraConnectHttp)) {
            throw new InvalidArgumentException('Client HTTP invalide.');
        }

        $authorizeUrl = self::buildAuthorizeUrl($portalBase);

        $response = $httpClient->request($authorizeUrl);

        self::checkLoginAvailability($response, 'le démarrage de la connexion');

        return $response;
    }


    /**
     * Valide la fin de l'authentification CUPRA.
     *
     * La connexion est réussie uniquement après le callback du portail
     * et la présence du cookie access_token dans la session du compte.
     */
    public static function finishLogin($response, $httpClient)
    {
        if (!is_array($response) ||
            !($httpClient instanceof cupraConnectHttp)) {
            return false;
        }

        $status = $response['status'] ?? null;
        $landingUrl = $response['url'] ?? '';

        if (!is_int($status) || $status >= 400) {
            return false;
        }

        if (!is_string($landingUrl) ||
            !self::isPortalCallback($landingUrl)) {
            return false;
        }

        return $httpClient->hasCookie('access_token');
    }


}
