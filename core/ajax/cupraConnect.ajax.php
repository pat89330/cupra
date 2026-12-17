<?php

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new Exception('Méthode HTTP non autorisée.');
    }

    // Vérification de l'origine de la requête.
    $originHeader = $_SERVER['HTTP_ORIGIN'] ?? '';
    $refererHeader = $_SERVER['HTTP_REFERER'] ?? '';
    $sourceHeader = ($originHeader !== '') ? $originHeader : $refererHeader;
    $hostHeader = $_SERVER['HTTP_HOST'] ?? '';

    $source = is_string($sourceHeader) ? parse_url($sourceHeader) : false;
    $target = is_string($hostHeader) ? parse_url('//' . $hostHeader) : false;

    $expectedScheme = (
        isset($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== '' &&
        strtolower($_SERVER['HTTPS']) !== 'off'
    ) ? 'https' : 'http';

    if (
        $sourceHeader === '' ||
        !is_array($source) ||
        !is_array($target) ||
        !isset($source['scheme'], $source['host'], $target['host']) ||
        isset($source['user']) ||
        isset($source['pass']) ||
        isset($target['user']) ||
        isset($target['pass']) ||
        isset($target['path']) ||
        isset($target['query']) ||
        isset($target['fragment'])
    ) {
        throw new Exception('Origine de requête invalide.');
    }

    $sourceScheme = strtolower($source['scheme']);
    $sourceHost = strtolower($source['host']);
    $targetHost = strtolower($target['host']);

    $sourcePort = $source['port'] ?? (($sourceScheme === 'https') ? 443 : 80);
    $targetPort = $target['port'] ?? (($expectedScheme === 'https') ? 443 : 80);

    if (
        !in_array($sourceScheme, array('http', 'https'), true) ||
        $sourceScheme !== $expectedScheme ||
        $sourceHost !== $targetHost ||
        $sourcePort !== $targetPort ||
        ($originHeader !== '' && (
            isset($source['path']) ||
            isset($source['query']) ||
            isset($source['fragment'])
        ))
    ) {
        throw new Exception('Origine de requête non autorisée.');
    }

    ajax::init();

    $action = $_POST['action'] ?? null;

    if (!is_string($action) || !in_array(
        $action,
        array('getAccountStatus', 'getCommandDate', 'saveAccount', 'deleteAccount', 'testConnection', 'discoverVehicles'),
        true
    )) {
        throw new Exception('Aucune méthode correspondante.');
    }

    require_once dirname(__FILE__) . '/../class/cupraConnect.class.php';
    require_once dirname(__FILE__) . '/../class/cupraConnectHttp.class.php';
    require_once dirname(__FILE__) . '/../class/cupraConnectAuth.class.php';
    require_once dirname(__FILE__) . '/../class/cupraConnectApi.class.php';

    // Lecture de la date de valeur d'une commande du plugin.
    // Cette action ne déclenche aucune synchronisation CUPRA.
    if ($action === 'getCommandDate') {
        $commandId = $_POST['command_id'] ?? '';

        if (!is_string($commandId) || !ctype_digit($commandId)) {
            throw new Exception('Identifiant de commande invalide.');
        }

        $cmd = cmd::byId((int) $commandId);

        if (!is_object($cmd) || $cmd->getType() !== 'info') {
            throw new Exception('Commande information introuvable.');
        }

        $eqLogic = $cmd->getEqLogic();

        if (!is_object($eqLogic) || $eqLogic->getEqType_name() !== 'cupraConnect') {
            throw new Exception('Commande non autorisée.');
        }

        ajax::success(array(
            'valueDate' => $cmd->getValueDate()
        ));
        return;
    }

    // Lecture du statut : aucun mot de passe n'est renvoyé.
    if ($action === 'getAccountStatus') {
        $accounts = cupraConnect::getAccounts();

        if (count($accounts) > 1) {
            throw new Exception('Configuration CUPRA invalide : plusieurs comptes sont enregistrés.');
        }

        if (count($accounts) === 0) {
            ajax::success(array(
                'configured' => false,
                'email' => ''
            ));
            return;
        }

        ajax::success(array(
            'configured' => true,
            'email' => $accounts[0]['email'] ?? '',
            'hasPassword' => true
        ));
        return;
    }

    // Enregistrement ou modification de l'unique compte.
    if ($action === 'saveAccount') {
        $email = $_POST['email'] ?? null;
        $password = $_POST['password'] ?? '';

        // Ne pas conserver le mot de passe dans les tableaux de requête.
        unset($_POST['password'], $_REQUEST['password']);

        try {
            if (!is_string($email) || !is_string($password)) {
                throw new Exception('Données du compte invalides.');
            }

            $accounts = cupraConnect::getAccounts();

            if (count($accounts) > 1) {
                throw new Exception('Configuration CUPRA invalide : plusieurs comptes sont enregistrés.');
            }

            $data = array(
                'email' => $email,
                'password' => $password
            );

            if (count($accounts) === 1) {
                $data['id'] = $accounts[0]['id'];
            }

            cupraConnect::saveAccount($data);

            // Récupération de l'identifiant du compte enregistré.
            $savedAccounts = cupraConnect::getAccounts();
            if (count($savedAccounts) !== 1 ||
                !isset($savedAccounts[0]['id']) ||
                !is_string($savedAccounts[0]['id'])) {
                throw new Exception('Impossible de retrouver le compte CUPRA enregistré.');
            }

            $accountId = $savedAccounts[0]['id'];

            // Authentification forcée : un ancien cookie ne doit pas valider
            // des identifiants incorrects nouvellement saisis.
            try {
                cupraConnectAuth::getAuthenticatedHttpClient($accountId, true);
            } catch (Throwable $authException) {
                log::add('cupraConnect', 'error',
                    'Échec de l’authentification CUPRA après saisie des identifiants (détail masqué).');

                // Même nettoyage que lors d'une suppression manuelle.
                try {
                    $http = new cupraConnectHttp($accountId);
                    $http->clearCookies();
                } catch (Throwable $cleanupException) {
                    log::add('cupraConnect', 'error',
                        'Échec du nettoyage de la session CUPRA (détail masqué).');
                }

                try {
                    cupraConnect::deleteAccount($accountId);
                } catch (Throwable $deleteException) {
                    log::add('cupraConnect', 'error',
                        'Échec de la suppression du compte après erreur de connexion (détail masqué).');
                }

                ajax::error('Erreur de connexion. Vérifiez votre adresse e-mail et votre mot de passe.');
                return;
            }

            // Les identifiants sont valides : la synchronisation peut commencer.
            $syncResult = null;
            $syncError = false;

            try {
                $syncResult = cupraConnect::synchronize();
            } catch (Throwable $syncException) {
                log::add('cupraConnect', 'error',
                    'Échec de la synchronisation initiale après authentification (détail masqué).');
                $syncError = true;
            }

            unset(
                $password, $data, $accounts, $savedAccounts,
                $accountId, $http, $authException,
                $cleanupException, $deleteException, $syncException
            );

            ajax::success(array(
                'configured' => true,
                'syncResult' => $syncResult,
                'syncError' => $syncError
            ));
            return;

        } finally {
            unset($password, $data);
        }
    }

    // Suppression de l'unique compte et de sa session locale.
    if ($action === 'deleteAccount') {
        $accounts = cupraConnect::getAccounts();

        if (count($accounts) > 1) {
            throw new Exception('Configuration CUPRA invalide : plusieurs comptes sont enregistrés.');
        }

        if (count($accounts) === 0) {
            ajax::success(array('configured' => false));
            return;
        }

        $accountId = $accounts[0]['id'] ?? '';

        if (!is_string($accountId) || !preg_match('/^[a-f0-9]{24}$/', $accountId)) {
            throw new Exception('Identifiant du compte CUPRA invalide.');
        }

        $http = new cupraConnectHttp($accountId);
        $http->clearCookies();

        cupraConnect::deleteAccount($accountId);

        unset($http, $accounts, $accountId);

        ajax::success(array('configured' => false));
        return;
    }


    // Test volontaire de la connexion au portail CUPRA.
    if ($action === 'testConnection') {
        $accounts = cupraConnect::getAccounts();

        if (count($accounts) !== 1) {
            throw new Exception(
                count($accounts) === 0
                    ? 'Aucun compte CUPRA enregistré.'
                    : 'Configuration CUPRA invalide : plusieurs comptes sont enregistrés.'
            );
        }

        $accountId = $accounts[0]['id'] ?? '';

        if (!is_string($accountId) || !preg_match('/^[a-f0-9]{24}$/', $accountId)) {
            throw new Exception('Identifiant du compte CUPRA invalide.');
        }

        $connected = cupraConnectAuth::loginAccount($accountId);

        unset($accounts, $accountId);

        if ($connected !== true) {
            ajax::success(array(
                'connected' => false,
                'message' => 'La connexion CUPRA n’a pas pu être confirmée.'
            ));
            return;
        }

        ajax::success(array(
            'connected' => true,
            'message' => 'Connexion CUPRA réussie.'
        ));
        return;
    }

    // Découverte et synchronisation via la méthode commune (AJAX et cron).
    if ($action === 'discoverVehicles') {
        try {
            $result = cupraConnect::synchronize();
            ajax::success($result);
        } catch (Throwable $syncException) {
            log::add('cupraConnect', 'error',
                'Échec de la synchronisation demandée (détail masqué).');
            ajax::error('La synchronisation CUPRA a échoué. Consultez le journal du plugin.');
        }
        return;
    }

} catch (Throwable $e) {
    log::add('cupraConnect', 'error',
        'Erreur lors du traitement AJAX (détail masqué pour protéger les informations du compte).');
    ajax::error('Une erreur est survenue lors du traitement de la demande.');
}
