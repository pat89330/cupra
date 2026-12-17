<?php

require_once dirname(__FILE__) . '/cupraConnectHttp.class.php';

class cupraConnectApi
{
    const BASE_URL = 'https://eu-data-act.vwgroup-datahub.com';

    const VEHICLES_ENDPOINT =
        '/proxy_api/consent/me/vehicles?viewPosition=FRONT_LEFT';

    private $httpClient;
    private $accountId;

    /**
     * Initialise l'API avec un client HTTP déjà authentifié.
     *
     * Aucune connexion réseau n'est effectuée par le constructeur.
     */
    public function __construct($httpClient, $accountId)
    {
        if (!($httpClient instanceof cupraConnectHttp)) {
            throw new InvalidArgumentException(
                'Client HTTP CUPRA invalide.'
            );
        }

        if (!is_string($accountId) ||
            !preg_match('/^[a-f0-9]{24}$/', $accountId)) {
            throw new InvalidArgumentException(
                'Identifiant de compte CUPRA invalide.'
            );
        }

        $this->httpClient = $httpClient;
        $this->accountId = $accountId;
    }

    /**
     * Effectue une requête et, uniquement après un HTTP 401,
     * force une authentification puis retente une seule fois.
     */
    private function requestWithAuthRetry($url, $options)
    {
        $response = $this->httpClient->request($url, $options);
        $status = isset($response['status'])
            ? (int) $response['status']
            : 0;

        if ($status !== 401) {
            return $response;
        }

        $this->httpClient = cupraConnectAuth::getAuthenticatedHttpClient(
            $this->accountId,
            true
        );

        return $this->httpClient->request($url, $options);
    }

    /**
     * Effectue une requête GET et décode une réponse JSON.
     */
    private function getJson($endpoint, $headers = array())
    {
        if (!is_string($endpoint) ||
            $endpoint === '' ||
            strpos($endpoint, '/') !== 0 ||
            strpos($endpoint, '//') === 0) {
            throw new InvalidArgumentException(
                'Endpoint API CUPRA invalide.'
            );
        }

        $requestHeaders = array_merge(
            array(
                'Accept: application/json',
                'Content-Type: application/json'
            ),
            $headers
        );

        $response = $this->requestWithAuthRetry(
            self::BASE_URL . $endpoint,
            array(
                'method' => 'GET',
                'headers' => $requestHeaders,
                'timeout' => 30
            )
        );

        $status = isset($response['status'])
            ? (int) $response['status']
            : 0;

        if ($status === 401) {
            throw new Exception(
                'Session CUPRA expirée ou non autorisée.',
                401
            );
        }

        if ($status >= 300 && $status < 400) {
            throw new Exception(
                'Redirection API CUPRA refusée : contrôle nécessaire.'
            );
        }

        if ($status < 200 || $status >= 300) {
            throw new Exception(
                'Erreur API CUPRA : HTTP ' . $status . '.',
                $status
            );
        }

        $body = isset($response['body'])
            ? $response['body']
            : '';

        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE ||
            !is_array($data)) {
            throw new Exception(
                'Réponse JSON CUPRA invalide.'
            );
        }

        return $data;
    }

    /**
     * Récupère la réponse brute de la liste des véhicules.
     *
     * Cette méthode contacte CUPRA uniquement lorsqu'elle est appelée.
     */
    public function getVehicles()
    {
        return $this->getJson(self::VEHICLES_ENDPOINT);
    }

    /**
     * Récupère les informations de relation d'un véhicule.
     */
    public function getVehicleRelation($vin)
    {
        if (!is_string($vin) ||
            !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/i', $vin)) {
            throw new InvalidArgumentException('VIN CUPRA invalide.');
        }

        $uuid = random_bytes(16);
        $uuid[6] = chr((ord($uuid[6]) & 0x0f) | 0x40);
        $uuid[8] = chr((ord($uuid[8]) & 0x3f) | 0x80);

        $hex = bin2hex($uuid);
        $traceId = sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );

        $endpoint = '/proxy_api/vum/v2/users/me/relations/' . rawurlencode($vin);

        return $this->getJson(
            $endpoint,
            array('traceid: vehicle-relation-fetch-' . $traceId)
        );
    }

    /**
     * Récupère les métadonnées du flux continu (partial).
     */
    public function getVehicleMetadata($vin)
    {
        if (!is_string($vin) ||
            !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/i', $vin)) {
            throw new InvalidArgumentException('VIN CUPRA invalide.');
        }

        $endpoint = '/proxy_api/euda-apim/datarequest/vehicles/'
            . rawurlencode($vin)
            . '/metadata/partial';

        return $this->getJson($endpoint);
    }


    /**
     * Récupère la liste des jeux de données disponibles (partial).
     */
    public function getAvailableDatasets($vin, $identifier)
    {
        if (!is_string($vin) ||
            !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/i', $vin)) {
            throw new InvalidArgumentException('VIN CUPRA invalide.');
        }

        if (!is_string($identifier) ||
            trim($identifier) === '' ||
            strlen($identifier) > 512) {
            throw new InvalidArgumentException('Identifiant de données CUPRA invalide.');
        }

        $endpoint = '/proxy_api/euda-apim/datadelivery/vehicles/'
            . rawurlencode($vin) . '/'
            . rawurlencode($identifier)
            . '/list';

        $data = $this->getJson(
            $endpoint,
            array('type: partial')
        );

        if (isset($data['files']) && is_array($data['files'])) {
            return $data['files'];
        }

        return $data;
    }


    /**
     * Télécharge un jeu de données partial sous forme binaire, en mémoire.
     * Aucun fichier temporaire n'est créé.
     */
    public function downloadDataset($vin, $identifier, $filename)
    {
        if (!is_string($vin) ||
            !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/i', $vin)) {
            throw new InvalidArgumentException('VIN CUPRA invalide.');
        }

        if (!is_string($identifier) ||
            trim($identifier) === '' ||
            strlen($identifier) > 512) {
            throw new InvalidArgumentException('Identifiant de données CUPRA invalide.');
        }

        if (!is_string($filename) ||
            trim($filename) === '' ||
            strlen($filename) > 255 ||
            preg_match('/[\x00-\x1F\x7F]/', $filename)) {
            throw new InvalidArgumentException('Nom de fichier CUPRA invalide.');
        }

        $endpoint = '/proxy_api/euda-apim/datadelivery/vehicles/'
            . rawurlencode($vin) . '/'
            . rawurlencode($identifier)
            . '/download';

        $response = $this->requestWithAuthRetry(
            self::BASE_URL . $endpoint,
            array(
                'method' => 'GET',
                'headers' => array(
                    'Accept: application/zip, application/octet-stream',
                    'filename: ' . $filename,
                    'type: partial'
                ),
                'timeout' => 60
            )
        );

        if (!isset($response['status'])) {
            throw new RuntimeException('Réponse HTTP CUPRA incomplète.');
        }

        $status = (int) $response['status'];

        if ($status === 401) {
            throw new RuntimeException(
                'Session CUPRA toujours non autorisée après reconnexion.'
            );
        }

        if ($status === 403) {
            throw new RuntimeException(
                'Accès CUPRA refusé (HTTP 403).'
            );
        }

        if ($status >= 300 && $status < 400) {
            throw new RuntimeException('Redirection CUPRA refusée pour des raisons de sécurité.');
        }

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Échec du téléchargement CUPRA (HTTP ' . $status . ').');
        }

        if (!isset($response['body']) || !is_string($response['body']) ||
            $response['body'] === '') {
            throw new RuntimeException('Le téléchargement CUPRA est vide.');
        }

        if (strlen($response['body']) > 5 * 1024 * 1024) {
            throw new RuntimeException('Le ZIP CUPRA dépasse la taille maximale autorisée.');
        }

        return $this->extractJsonFromZip($response['body']);
    }


    /**
     * Extrait le premier fichier JSON d'un ZIP directement en mémoire.
     * Supporte les méthodes ZIP Stored (0) et Deflate (8).
     */
    private function extractJsonFromZip($raw)
    {
        if (!is_string($raw) || strlen($raw) < 22) {
            throw new RuntimeException('Archive ZIP CUPRA invalide ou trop courte.');
        }

        $eocdPosition = strrpos($raw, "PK\x05\x06");
        if ($eocdPosition === false ||
            $eocdPosition < strlen($raw) - 65557) {
            throw new RuntimeException('Fin de structure ZIP introuvable.');
        }

        $eocd = unpack(
            'vdisk/vcdisk/ventriesDisk/ventries/VcdSize/VcdOffset/vcommentLength',
            substr($raw, $eocdPosition + 4, 18)
        );

        if (!$eocd ||
            $eocd['disk'] !== 0 ||
            $eocd['cdisk'] !== 0 ||
            $eocd['entriesDisk'] !== $eocd['entries'] ||
            $eocd['entries'] < 1 ||
            $eocd['entries'] > 100 ||
            $eocd['cdSize'] === 0xFFFFFFFF ||
            $eocd['cdOffset'] === 0xFFFFFFFF ||
            $eocdPosition + 22 + $eocd['commentLength'] > strlen($raw) ||
            $eocd['cdOffset'] + $eocd['cdSize'] > $eocdPosition) {
            throw new RuntimeException('Structure ZIP non prise en charge ou incohérente.');
        }

        $offset = $eocd['cdOffset'];

        for ($i = 0; $i < $eocd['entries']; $i++) {
            if (substr($raw, $offset, 4) !== "PK\x01\x02" ||
                $offset + 46 > strlen($raw)) {
                throw new RuntimeException('Entrée ZIP invalide.');
            }

            $entry = unpack(
                'vversionMade/vversionNeeded/vflags/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnameLen/vextraLen/vcommentLen/vdiskStart/vintAttr/VextAttr/VlocalOffset',
                substr($raw, $offset + 4, 42)
            );

            if (!$entry) {
                throw new RuntimeException('En-tête ZIP illisible.');
            }

            $nameStart = $offset + 46;
            $name = substr($raw, $nameStart, $entry['nameLen']);
            $nextOffset = $nameStart + $entry['nameLen']
                + $entry['extraLen'] + $entry['commentLen'];

            if ($nextOffset > strlen($raw)) {
                throw new RuntimeException('Entrée ZIP tronquée.');
            }

            if (preg_match('/\.json$/i', $name)) {
                if (($entry['flags'] & 1) !== 0 ||
                    $entry['diskStart'] !== 0 ||
                    !in_array($entry['method'], array(0, 8), true) ||
                    $entry['usize'] > 10 * 1024 * 1024 ||
                    $entry['csize'] > 5 * 1024 * 1024) {
                    throw new RuntimeException('Format ou taille du JSON ZIP non autorisé.');
                }

                $localOffset = $entry['localOffset'];

                if (substr($raw, $localOffset, 4) !== "PK\x03\x04" ||
                    $localOffset + 30 > strlen($raw)) {
                    throw new RuntimeException('En-tête local ZIP invalide.');
                }

                $local = unpack(
                    'vversion/vflags/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnameLen/vextraLen',
                    substr($raw, $localOffset + 4, 26)
                );

                if (!$local ||
                    $local['method'] !== $entry['method'] ||
                    $local['nameLen'] > 4096 ||
                    $local['extraLen'] > 65535) {
                    throw new RuntimeException('En-tête local ZIP incohérent.');
                }

                $dataOffset = $localOffset + 30
                    + $local['nameLen'] + $local['extraLen'];

                if ($dataOffset + $entry['csize'] > strlen($raw)) {
                    throw new RuntimeException('Données ZIP tronquées.');
                }

                $compressed = substr($raw, $dataOffset, $entry['csize']);

                if ($entry['method'] === 0) {
                    $json = $compressed;
                } else {
                    $json = @gzinflate($compressed);
                }

                if (!is_string($json) ||
                    strlen($json) !== $entry['usize'] ||
                    sprintf('%u', crc32($json)) !== sprintf('%u', $entry['crc'])) {
                    throw new RuntimeException('Vérification d’intégrité du JSON ZIP échouée.');
                }

                $decoded = json_decode($json, true);

                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                    throw new RuntimeException('Le contenu JSON CUPRA est invalide.');
                }

                return $decoded;
            }

            $offset = $nextOffset;
        }

        throw new RuntimeException('Aucun fichier JSON trouvé dans le ZIP CUPRA.');
    }

}
