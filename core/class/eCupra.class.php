<?php

require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';

class eCupra extends eqLogic
{
    /**
     * Configuration contenant les comptes CUPRA.
     * Jeedom chiffre automatiquement cette clé.
     */
    public static $_encryptConfigKey = array('accounts');

    /**
     * Charge les comptes enregistrés.
     */
    private static function loadAccounts()
    {
        $accounts = config::byKey('accounts', 'eCupra', array());

        return is_array($accounts) ? $accounts : array();
    }

    /**
     * Retourne la liste des comptes sans les mots de passe.
     */
    public static function getAccounts()
    {
        $accounts = self::loadAccounts();
        $result = array();

        foreach ($accounts as $account) {
            unset($account['password']);
            $account['hasPassword'] = true;
            $result[] = $account;
        }

        return $result;
    }

    /**
     * Retourne les identifiants d'un compte pour les traitements internes.
     */
    public static function getAccountCredentials($accountId)
    {
        foreach (self::loadAccounts() as $account) {
            if (isset($account['id']) && $account['id'] === $accountId) {
                return $account;
            }
        }

        return null;
    }

    /**
     * Ajoute ou modifie un compte CUPRA.
     *
     * Pour modifier un compte, laisser password vide conserve
     * le mot de passe déjà enregistré.
     */
    public static function saveAccount($data)
    {
        if (!is_array($data)) {
            throw new Exception('Données du compte invalides.');
        }

        $email = isset($data['email']) ? trim($data['email']) : '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Adresse e-mail invalide.');
        }

        $accounts = self::loadAccounts();
        $accountId = isset($data['id']) ? trim($data['id']) : '';
        $existingIndex = null;

        foreach ($accounts as $index => $account) {
            if ($accountId !== '' && isset($account['id']) && $account['id'] === $accountId) {
                $existingIndex = $index;
            }

            if (
                isset($account['email']) &&
                strtolower($account['email']) === strtolower($email) &&
                (!isset($account['id']) || $account['id'] !== $accountId)
            ) {
                throw new Exception('Ce compte e-mail existe déjà.');
            }
        }

        if ($existingIndex === null) {
            if ($accountId !== '') {
                throw new Exception('Compte CUPRA introuvable.');
            }

            if (count($accounts) > 0) {
                throw new Exception('Un seul compte CUPRA peut être enregistré. Modifiez le compte existant.');
            }

            $accountId = bin2hex(random_bytes(12));
            $password = isset($data['password']) ? $data['password'] : '';

            if ($password === '') {
                throw new Exception('Le mot de passe est obligatoire pour un nouveau compte.');
            }

            $account = array(
                'id' => $accountId,
                'email' => $email,
                'password' => $password,
                'country' => 'fr',
                'language' => 'fr',
                'enabled' => 1
            );
        } else {
            $account = $accounts[$existingIndex];

            if (isset($data['password']) && $data['password'] !== '') {
                $account['password'] = $data['password'];
            }

            if (empty($account['password'])) {
                throw new Exception('Mot de passe manquant pour ce compte.');
            }

            $account['email'] = $email;
        }

        if (isset($data['country'])) {
            $account['country'] = strtolower(trim($data['country']));
        }

        if (isset($data['language'])) {
            $account['language'] = strtolower(trim($data['language']));
        }

        if (isset($data['enabled'])) {
            $account['enabled'] = (int) ((bool) $data['enabled']);
        }

        if ($existingIndex === null) {
            $accounts[] = $account;
        } else {
            $accounts[$existingIndex] = $account;
        }

        if (!config::save('accounts', $accounts, 'eCupra')) {
            throw new Exception('Impossible d’enregistrer la configuration des comptes.');
        }

        return $accountId;
    }

    /**
     * Supprime un compte CUPRA.
     */
    public static function deleteAccount($accountId)
    {
        $accounts = self::loadAccounts();
        $found = false;

        foreach ($accounts as $index => $account) {
            if (isset($account['id']) && $account['id'] === $accountId) {
                unset($accounts[$index]);
                $found = true;
                break;
            }
        }

        if (!$found) {
            throw new Exception('Compte CUPRA introuvable.');
        }

        $accounts = array_values($accounts);

        if (!config::save('accounts', $accounts, 'eCupra')) {
            throw new Exception('Impossible d’enregistrer la suppression du compte.');
        }

        return true;
    }

    /**
     * Création ou récupération d'une commande d'information.
     * Les commandes CUPRA sont exclusivement en lecture seule.
     */
    public function createInfoCmd($logicalId, $name, $subType = 'string', $unit = '', $historized = 0, $configuration = array())
    {
        $cmd = $this->getCmd('info', $logicalId);

        $isNew = !is_object($cmd);

        if ($isNew) {
            $cmd = new cmd();
            $cmd->setLogicalId($logicalId);
            $cmd->setEqLogic_id($this->getId());
            $cmd->setType('info');
            $cmd->setIsVisible(0);
            $cmd->setIsHistorized($historized);
        }

        $cmd->setName($name);
        $cmd->setSubType($subType);

        if ($unit !== '') {
            $cmd->setUnite($unit);
        }

        if (!is_array($configuration)) {
            throw new InvalidArgumentException('Configuration de commande invalide.');
        }

        foreach ($configuration as $key => $value) {
            $cmd->setConfiguration($key, $value);
        }

        $cmd->save();

        return $cmd;
    }

    /**
     * Crée ou met à jour un équipement CUPRA.
     * Le VIN reste interne ; son empreinte SHA-256 sert de logicalId.
     */
    /**
     * Crée ou met à jour les commandes d'information à partir du dataset CUPRA.
     * Les noms Volkswagen sont conservés sans traduction.
     */
    /**
     * Crée ou récupère la commande de forçage manuel de synchronisation.
     */
    public function createForceSyncCmd()
    {
        $cmd = $this->getCmd('action', 'force_sync');

        if (!is_object($cmd)) {
            $cmd = new cmd();
            $cmd->setLogicalId('force_sync');
            $cmd->setEqLogic_id($this->getId());
            $cmd->setType('action');
            $cmd->setSubType('other');
        }

        $cmd->setName('Forçage synchronisation');
        $cmd->setIsVisible(1);
        $cmd->setIsHistorized(0);
        $cmd->save();

        return $cmd;
    }

    /**
     * Retourne le nom français d'une commande CUPRA.
     * Les dataFieldName inconnus restent affichés tels quels.
     */
    public static function getFrenchCommandName($dataFieldName)
    {
        $names = array(
            'bem_level' => 'Niveau BEM',
            'charging_mode' => 'Mode de recharge',
            'charging_reason_trigger' => 'Motif de déclenchement de la recharge',
            'charging_state' => 'État de la recharge',
            'charging_state_error_code' => 'Code erreur de recharge',
            'climatisation_reason_trigger' => 'Motif de déclenchement de la climatisation',
            'climatisation_state' => 'État de la climatisation',
            'climatisation_state_error_code' => 'Code erreur de climatisation',
            'cruising_range_primary_engine' => 'Autonomie du moteur principal',
            'cruising_range_secondary_engine' => 'Autonomie du moteur secondaire',
            'cycle_data_mileage' => 'Kilométrage du trajet',
            'echo' => 'Écho',
            'energy_flow' => 'Flux énergétique',
            'external_power_supply_state' => 'État de l’alimentation électrique externe',
            'fuel_level__accuracy' => 'Précision de mesure du niveau de carburant',
            'fuel_level_current_level' => 'Niveau de carburant',
            'last_battery_charger_update_trigger' => 'Dernier déclencheur de mise à jour du chargeur',
            'led_color' => 'Couleur de la LED',
            'led_state' => 'État de la LED',
            'lock_state' => 'État du verrouillage',
            'locked_state__rear_left_door' => 'Porte arrière gauche – Verrouillage',
            'locked_state_front_engine_bonnet' => 'Capot – Verrouillage',
            'locked_state_front_left_door' => 'Porte avant gauche – Verrouillage',
            'locked_state_front_right_door' => 'Porte avant droite – Verrouillage',
            'locked_state_rear_right_door' => 'Porte arrière droite – Verrouillage',
            'locked_state_tailgate' => 'Coffre – Verrouillage',
            'maintenance_interval__time_until_inspection' => 'Temps avant prochaine révision',
            'maintenance_interval__time_until_oil_change' => 'Temps avant prochaine vidange',
            'maintenance_interval_distance_until_inspection' => 'Distance avant prochaine révision',
            'maintenance_interval_distance_until_oil_change' => 'Distance avant prochaine vidange',
            'mileage' => 'Kilométrage',
            'oil_level_actual_level' => 'Niveau d’huile mesuré',
            'oil_level_additional_oil_level' => 'Niveau d’huile complémentaire',
            'oil_level_dipstick_indicator_function' => 'Fonction de l’indicateur de jauge d’huile',
            'oil_level_total_max' => 'Niveau maximal d’huile',
            'open_state_front_engine_bonnet' => 'Capot – Ouverture',
            'open_state_front_left_door' => 'Porte avant gauche – Ouverture',
            'open_state_front_right_door' => 'Porte avant droite – Ouverture',
            'open_state_rear_left_door' => 'Porte arrière gauche – Ouverture',
            'open_state_rear_right_door' => 'Porte arrière droite – Ouverture',
            'open_state_tailgate' => 'Coffre – Ouverture',
            'outside_temperature' => 'Température extérieure',
            'parking_brake' => 'Frein de stationnement',
            'parking_lights' => 'Feux de stationnement',
            'plug_state' => 'État de la prise de recharge',
            'position_front_left_door_window_lifter' => 'Position de la vitre avant gauche',
            'position_front_right_door_window_lifter' => 'Position de la vitre avant droite',
            'position_rear_left_door_window_lifter' => 'Position de la vitre arrière gauche',
            'position_rear_right_door_window_lifter' => 'Position de la vitre arrière droite',
            'remaining_charging_time' => 'Temps de recharge restant',
            'remaining_charging_time_target_soc' => 'Temps restant pour atteindre le niveau de charge cible',
            'remaining_climatisation_time' => 'Durée de climatisation restante',
            'safe_state_front_engine_bonnet' => 'Capot – État de sécurité',
            'safe_state_front_right_door' => 'Porte avant droite – État de sécurité',
            'safe_state_rear_left_door' => 'Porte arrière gauche – État de sécurité',
            'safe_state_rear_right_door' => 'Porte arrière droite – État de sécurité',
            'safe_state_tailgate' => 'Coffre – État de sécurité',
            'scr_range' => 'Autonomie du système SCR',
            'state_front_left_door_window_lifter' => 'État de la vitre avant gauche',
            'state_front_right_door_window_lifter' => 'État de la vitre avant droite',
            'state_of_charge' => 'Niveau de charge de la batterie',
            'state_of_hood' => 'État du capot',
            'state_rear_left_door_window_lifter' => 'État de la vitre arrière gauche',
            'state_rear_right_door_window_lifter' => 'État de la vitre arrière droite',
            'state_service_hatch' => 'État de la trappe de service',
            'state_spoiler' => 'État du becquet',
            'state_sunroof_motor_hood_1' => 'État du moteur de toit ouvrant 1',
            'state_sunroof_motor_hood_3' => 'État du moteur de toit ouvrant 3',
            'tyre_pressure_actual_front_left' => 'Pneu avant gauche – Pression mesurée',
            'tyre_pressure_actual_front_right' => 'Pneu avant droit – Pression mesurée',
            'tyre_pressure_actual_rear_left' => 'Pneu arrière gauche – Pression mesurée',
            'tyre_pressure_actual_rear_right' => 'Pneu arrière droit – Pression mesurée',
            'tyre_pressure_actual_spare_tyre' => 'Roue de secours – Pression mesurée',
            'tyre_pressure_differential_front_left' => 'Pneu avant gauche – Écart de pression',
            'tyre_pressure_differential_front_right' => 'Pneu avant droit – Écart de pression',
            'tyre_pressure_differential_rear_left' => 'Pneu arrière gauche – Écart de pression',
            'tyre_pressure_differential_rear_right' => 'Pneu arrière droit – Écart de pression',
            'tyre_pressure_differential_spare_tyre' => 'Roue de secours – Écart de pression',
            'tyre_pressure_required_front_left' => 'Pneu avant gauche – Pression recommandée',
            'tyre_pressure_required_front_right' => 'Pneu avant droit – Pression recommandée',
            'tyre_pressure_required_rear_left' => 'Pneu arrière gauche – Pression recommandée',
            'tyre_pressure_required_rear_right' => 'Pneu arrière droit – Pression recommandée',
            'tyre_pressure_required_spare_tyre' => 'Roue de secours – Pression recommandée',
            'window_heating_error_code' => 'Code erreur du chauffage des vitres',
            'window_heating_state_front' => 'État du chauffage des vitres avant',
            'window_heating_state_rear' => 'État du chauffage de la lunette arrière'
        );

        return isset($names[$dataFieldName])
            ? $names[$dataFieldName]
            : $dataFieldName;
    }

    public function createVehicleCommands($dataset)
    {
        if (!is_array($dataset) ||
            !isset($dataset['Data']) ||
            !is_array($dataset['Data'])) {
            throw new InvalidArgumentException('Dataset CUPRA invalide : tableau Data absent.');
        }

        /*
         * Vérifie tous les logicalId avant toute création ou mise à jour.
         * En cas de doublon, aucune commande du dataset ne sera modifiée.
         */
        $seenLogicalIds = array();

        foreach ($dataset['Data'] as $entryKey => $entry) {
            if (!is_array($entry) ||
                !isset($entry['dataFieldName']) ||
                !is_string($entry['dataFieldName']) ||
                trim($entry['dataFieldName']) === '' ||
                !array_key_exists('value', $entry)) {
                continue;
            }

            $dataFieldName = trim($entry['dataFieldName']);
            $key = isset($entry['key']) ? (string) $entry['key'] : '';

            $logicalId = 'data_' . substr(
                hash('sha256', $key . '|' . $dataFieldName),
                0,
                40
            );

            if (isset($seenLogicalIds[$logicalId])) {
                throw new UnexpectedValueException(
                    'Dataset CUPRA invalide : doublon détecté pour le champ "' .
                    $dataFieldName .
                    '". Aucune commande n’a été créée ou mise à jour.'
                );
            }

            $seenLogicalIds[$logicalId] = true;
        }

        $numericFields = array_flip(array(
            'cruising_range_primary_engine',
            'cruising_range_secondary_engine',
            'cycle_data_mileage',
            'fuel_level_current_level',
            'maintenance_interval_distance_until_inspection',
            'maintenance_interval_distance_until_oil_change',
            'maintenance_interval__time_until_inspection',
            'maintenance_interval__time_until_oil_change',
            'mileage',
            'oil_level_actual_level',
            'oil_level_additional_oil_level',
            'oil_level_total_max',
            'outside_temperature',
            'remaining_climatisation_time',
            'state_of_charge'
        ));

        $count = 0;

        foreach ($dataset['Data'] as $entry) {
            if (!is_array($entry) ||
                !isset($entry['dataFieldName']) ||
                !is_string($entry['dataFieldName']) ||
                trim($entry['dataFieldName']) === '' ||
                !array_key_exists('value', $entry)) {
                continue;
            }

            $dataFieldName = trim($entry['dataFieldName']);
            $key = isset($entry['key']) ? (string) $entry['key'] : '';

            $logicalId = 'data_' . substr(
                hash('sha256', $key . '|' . $dataFieldName),
                0,
                40
            );

            $value = $entry['value'];

            if (isset($numericFields[$dataFieldName]) &&
                (is_int($value) || is_float($value) || is_string($value)) &&
                is_numeric(trim((string) $value))) {
                $numericValue = trim((string) $value);
                $subType = 'numeric';
                $commandValue = preg_match('/^[+-]?\\d+$/', $numericValue)
                    ? (int) $numericValue
                    : (float) $numericValue;
            } else {
                $subType = 'string';

                if (is_array($value)) {
                    $commandValue = json_encode(
                        $value,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    );
                } elseif ($value === null) {
                    $commandValue = '';
                } else {
                    $commandValue = (string) $value;
                }
            }

            // Conversion de la température extérieure VW : décikelvins vers °C.
            // Les valeurs déjà exprimées en °C restent inchangées.
            if ($dataFieldName === 'outside_temperature' &&
                $subType === 'numeric' &&
                is_numeric($commandValue) &&
                $commandValue > 200) {
                $commandValue = round(((float) $commandValue / 10) - 273.15, 1);
            }

            $timestampUtc = isset($entry['timestampUtc']) &&
                is_string($entry['timestampUtc'])
                ? trim($entry['timestampUtc'])
                : '';

            $sourceTimestampValid = 0;
            $jeedomDate = null;

            if ($timestampUtc !== '' &&
                preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z$/', $timestampUtc)) {
                try {
                    $date = new DateTimeImmutable(
                        $timestampUtc,
                        new DateTimeZone('UTC')
                    );

                    $errors = DateTimeImmutable::getLastErrors();
                    if ($errors !== false &&
                        ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                        throw new RuntimeException('Horodatage CUPRA invalide.');
                    }

                    $jeedomDate = $date
                        ->setTimezone(new DateTimeZone(config::byKey('timezone')))
                        ->format('Y-m-d H:i:s');

                    $sourceTimestampValid = 1;
                } catch (Exception $e) {
                    $jeedomDate = null;
                }
            }

            $configuration = array(
                'dataFieldName' => $dataFieldName,
                'key' => $key,
                'timestampUtc' => $timestampUtc,
                'sourceTimestampValid' => $sourceTimestampValid
            );

            $cmd = $this->createInfoCmd(
                $logicalId,
                self::getFrenchCommandName($dataFieldName) . ($subType === 'numeric' ? ' (num)' : ' (txt)'),
                $subType,
                '',
                0,
                $configuration
            );

            if ($sourceTimestampValid === 1) {
                $cmd->event($commandValue, $jeedomDate);
            } else {
                $cmd->event($commandValue);
            }

            $count++;
        }

        return $count;
    }


    /**
     * Synchronise les véhicules et leurs dernières données CUPRA.
     * Le verrou évite les exécutions simultanées entre AJAX et cron.
     */
    public static function synchronize()
    {
        $lockPath = dirname(__FILE__) . '/../../data/sync.lock';
        $lock = @fopen($lockPath, 'c');

        if ($lock === false) {
            throw new Exception('Impossible d’accéder au verrou de synchronisation CUPRA.');
        }

        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return array(
                'success' => false,
                'busy' => true,
                'message' => 'Une synchronisation CUPRA est déjà en cours.'
            );
        }

        try {
            require_once __DIR__ . '/eCupraHttp.class.php';
            require_once __DIR__ . '/eCupraAuth.class.php';
            require_once __DIR__ . '/eCupraApi.class.php';

            $accounts = self::getAccounts();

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

            if (empty($accounts[0]['enabled'])) {
                throw new Exception('Le compte CUPRA est désactivé.');
            }

            $http = eCupraAuth::getAuthenticatedHttpClient($accountId);
            $api = new eCupraApi($http, $accountId);
            $vehicles = $api->getVehicles();

            if (!is_array($vehicles)) {
                throw new Exception('Réponse de découverte CUPRA invalide.');
            }

            $created = 0;
            $updated = 0;
            $processed = 0;
            $skipped = 0;
            $commands = 0;
            $errors = array();
            $vehicleNumber = 0;

            foreach ($vehicles as $vehicle) {
                $vehicleNumber++;

                try {
                    if (!is_array($vehicle)) {
                        throw new UnexpectedValueException('Données véhicule invalides.');
                    }

                    $vin = isset($vehicle['vin']) && is_string($vehicle['vin'])
                        ? strtoupper(trim($vehicle['vin']))
                        : '';

                    if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
                        throw new UnexpectedValueException('Identifiant véhicule invalide.');
                    }

                    $logicalId = 'vehicle_' . hash('sha256', $vin);
                    $existing = self::byLogicalId($logicalId, 'eCupra');
                    $eqLogic = self::createOrUpdateVehicle($vehicle, $accountId);

                    if (is_object($existing)) {
                        $updated++;
                    } else {
                        $created++;
                    }

                    unset($existing, $logicalId);

                    $metadata = $api->getVehicleMetadata($vin);

                    if (!is_array($metadata) ||
                        !isset($metadata['Identifier']) ||
                        !is_string($metadata['Identifier']) ||
                        trim($metadata['Identifier']) === '') {
                        throw new UnexpectedValueException('Métadonnées véhicule invalides.');
                    }

                    $identifier = trim($metadata['Identifier']);
                    $datasets = $api->getAvailableDatasets($vin, $identifier);

                    if (!is_array($datasets) || count($datasets) === 0) {
                        throw new UnexpectedValueException('Liste des datasets indisponible.');
                    }

                    $validDatasets = array();

                    foreach ($datasets as $datasetInfo) {
                        if (!is_array($datasetInfo) ||
                            !isset($datasetInfo['name']) ||
                            !is_string($datasetInfo['name']) ||
                            trim($datasetInfo['name']) === '' ||
                            strlen($datasetInfo['name']) > 255 ||
                            preg_match('/[\x00-\x1F\x7F]/', $datasetInfo['name']) ||
                            !isset($datasetInfo['createdOn']) ||
                            !is_string($datasetInfo['createdOn'])) {
                            continue;
                        }

                        $sortTimestamp = strtotime($datasetInfo['createdOn']);

                        if ($sortTimestamp === false) {
                            continue;
                        }

                        $validDatasets[] = array(
                            'name' => $datasetInfo['name'],
                            'createdOn' => $datasetInfo['createdOn'],
                            'sortTimestamp' => $sortTimestamp
                        );
                    }

                    if (count($validDatasets) === 0) {
                        throw new UnexpectedValueException('Aucun dataset daté exploitable.');
                    }

                    usort($validDatasets, function ($a, $b) {
                        return $b['sortTimestamp'] <=> $a['sortTimestamp'];
                    });

                    $latest = $validDatasets[0];

                    // Évite de retélécharger un dataset déjà traité avec succès.
                    $lastDatasetName = $eqLogic->getConfiguration('lastDatasetName', '');
                    $lastDatasetCreatedOn = $eqLogic->getConfiguration('lastDatasetCreatedOn', '');

                    if ($lastDatasetName === $latest['name'] &&
                        $lastDatasetCreatedOn === $latest['createdOn'] &&
                        (int) $eqLogic->getConfiguration('dataNormalizationVersion', 0) === 2) {
                        $lastSyncCmd = $eqLogic->createInfoCmd(
                            'last_sync',
                            'Dernière synchronisation',
                            'string'
                        );
                        $lastSyncCmd->setIsVisible(1);
                        $lastSyncCmd->save();
                        $lastSyncCmd->event(date('d/m/Y à H:i:s'));

                        $skipped++;

                        unset(
                            $vin, $metadata, $identifier, $datasets,
                            $validDatasets, $latest, $datasetInfo, $eqLogic
                        );
                        continue;
                    }

                    $data = $api->downloadDataset($vin, $identifier, $latest['name']);

                    if (!is_array($data) ||
                        !isset($data['Data']) ||
                        !is_array($data['Data'])) {
                        throw new UnexpectedValueException('Contenu du dataset invalide.');
                    }

                    // Empreinte des seules valeurs réelles du véhicule.
                    // Les horodatages et métadonnées sont volontairement exclus.
                    $vehicleValues = array();

                    foreach ($data['Data'] as $entry) {
                        if (!is_array($entry) ||
                            !isset($entry['dataFieldName']) ||
                            !is_string($entry['dataFieldName']) ||
                            trim($entry['dataFieldName']) === '' ||
                            !array_key_exists('value', $entry)) {
                            continue;
                        }

                        $vehicleValues[] = array(
                            'key' => isset($entry['key']) ? (string) $entry['key'] : '',
                            'dataFieldName' => trim($entry['dataFieldName']),
                            'value' => $entry['value']
                        );
                    }

                    usort($vehicleValues, function ($a, $b) {
                        $identityA = $a['key'] . '|' . $a['dataFieldName'];
                        $identityB = $b['key'] . '|' . $b['dataFieldName'];
                        return strcmp($identityA, $identityB);
                    });

                    $vehicleValuesJson = json_encode(
                        $vehicleValues,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    );

                    if (!is_string($vehicleValuesJson)) {
                        throw new UnexpectedValueException(
                            'Impossible de calculer les données du véhicule.'
                        );
                    }

                    $datasetHash = hash('sha256', $vehicleValuesJson);

                    $lastDatasetHash = $eqLogic->getConfiguration('lastDatasetHash', '');

                    // Le ZIP est nouveau, mais son contenu JSON est identique.
                    if ($lastDatasetHash !== '' &&
                        hash_equals($lastDatasetHash, $datasetHash) &&
                        (int) $eqLogic->getConfiguration('dataNormalizationVersion', 0) === 2) {

                        // Met à jour les noms même si le dataset n'a pas changé.
                        foreach ($eqLogic->getCmd('info') as $existingCmd) {
                            if (strpos($existingCmd->getLogicalId(), 'data_') !== 0) {
                                continue;
                            }

                            $fieldName = $existingCmd->getConfiguration('dataFieldName', '');
                            if (!is_string($fieldName) || $fieldName === '') {
                                continue;
                            }

                            $suffix = $existingCmd->getSubType() === 'numeric'
                                ? ' (num)'
                                : ' (txt)';

                            $existingCmd->setName(
                                self::getFrenchCommandName($fieldName) . $suffix
                            );
                            $existingCmd->save();
                        }

                        $dataDateCmd = $eqLogic->createInfoCmd(
                            'data_date',
                            'Date des données',
                            'string'
                        );
                        $dataDateCmd->setIsVisible(1);
                        $dataDateCmd->save();
                        $dataDateCmd->event(date('d/m/Y à H:i:s', $latest['sortTimestamp']));

                        $lastSyncCmd = $eqLogic->createInfoCmd(
                            'last_sync',
                            'Dernière synchronisation',
                            'string'
                        );
                        $lastSyncCmd->setIsVisible(1);
                        $lastSyncCmd->save();
                        $lastSyncCmd->event(date('d/m/Y à H:i:s'));

                        $eqLogic->setConfiguration('lastDatasetName', $latest['name']);
                        $eqLogic->setConfiguration('lastDatasetCreatedOn', $latest['createdOn']);
                        $eqLogic->save();

                        $skipped++;

                        unset(
                            $vin, $metadata, $identifier, $datasets,
                            $validDatasets, $latest, $data, $datasetInfo, $eqLogic
                        );
                        continue;
                    }

                    $commands += $eqLogic->createVehicleCommands($data);

                    // Date de création du dataset CUPRA sélectionné.
                    $dataDateCmd = $eqLogic->createInfoCmd(
                        'data_date',
                        'Date des données',
                        'string'
                    );
                    $dataDateCmd->setIsVisible(1);
                    $dataDateCmd->save();
                    $dataDateCmd->event(date('d/m/Y à H:i:s', $latest['sortTimestamp']));

                    // Horodatage local de la dernière synchronisation réussie.
                    $lastSyncCmd = $eqLogic->createInfoCmd(
                        'last_sync',
                        'Dernière synchronisation',
                        'string'
                    );
                    $lastSyncCmd->setIsVisible(1);
                    $lastSyncCmd->save();
                    $lastSyncCmd->event(date('d/m/Y à H:i:s'));

                    // Mémorise le dataset uniquement après son traitement complet.
                    $eqLogic->setConfiguration('lastDatasetName', $latest['name']);
                    $eqLogic->setConfiguration('lastDatasetCreatedOn', $latest['createdOn']);
                    $eqLogic->setConfiguration('lastDatasetHash', $datasetHash);
                    $eqLogic->setConfiguration('dataNormalizationVersion', 2);
                    $eqLogic->save();

                    $processed++;

                    unset(
                        $vin, $metadata, $identifier, $datasets,
                        $validDatasets, $latest, $data, $datasetInfo, $eqLogic
                    );
                } catch (Throwable $vehicleError) {
                    $errors[] = 'Véhicule n°' . $vehicleNumber .
                        ' : synchronisation impossible.';

                    log::add('eCupra', 'warning',
                        'Échec de synchronisation pour un véhicule (détail volontairement masqué).');

                    unset(
                        $vin, $metadata, $identifier, $datasets,
                        $validDatasets, $latest, $data, $datasetInfo,
                        $eqLogic, $existing
                    );
                }
            }

            $errorCount = count($errors);

            unset($http, $api, $vehicles, $vehicle, $accounts, $accountId);

            return array(
                'success' => true,
                'busy' => false,
                'created' => $created,
                'updated' => $updated,
                'total' => $created + $updated,
                'processed' => $processed,
                'skipped' => $skipped,
                'commands' => $commands,
                'errorCount' => $errorCount,
                'errors' => $errors,
                'message' => $errorCount === 0
                    ? 'Découverte et synchronisation CUPRA terminées.'
                    : 'Découverte terminée avec des erreurs de synchronisation.'
            );
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Synchronisation périodique native Jeedom : toutes les 15 minutes.
     */
    public static function cron15()
    {
        $accounts = self::getAccounts();

        if (count($accounts) !== 1 || empty($accounts[0]['enabled'])) {
            return;
        }

        try {
            $result = self::synchronize();

            if (!empty($result['busy'])) {
                log::add('eCupra', 'info', 'Synchronisation périodique ignorée : une synchronisation est déjà en cours.');
                return;
            }

            log::add('eCupra', !empty($result['errorCount']) ? 'warning' : 'info',
                'Synchronisation périodique terminée : ' .
                (int) $result['processed'] . ' dataset(s) traité(s), ' .
                (int) $result['skipped'] . ' dataset(s) inchangé(s), ' .
                (int) $result['commands'] . ' commande(s), ' .
                (int) $result['errorCount'] . ' erreur(s).');
        } catch (Throwable $e) {
            log::add('eCupra', 'error',
                'Échec de la synchronisation périodique (détail masqué pour protéger les informations du compte).');
        }
    }

    /**
     * Identifie la famille du véhicule à partir du code modèle du VIN.
     * Les codes non confirmés restent volontairement non identifiés.
     */
    public static function identifyVehicleModel($vin)
    {
        $vin = strtoupper(trim((string) $vin));

        if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
            return array('code' => '', 'name' => 'CUPRA', 'image' => 'cupra-symbol.svg');
        }

        $modelCode = substr($vin, 6, 2);
        $models = array(
            'KL' => array('name' => 'CUPRA Leon', 'image' => 'leon.png'),
            'KM' => array('name' => 'CUPRA Formentor', 'image' => 'formentor.png'),
            'K1' => array('name' => 'CUPRA Born', 'image' => 'born.png'),
            '5F' => array('name' => 'CUPRA Ateca', 'image' => 'ateca.png'),
            'KR' => array('name' => 'CUPRA Tavascan', 'image' => 'tavascan.png'),
            'KP' => array('name' => 'CUPRA Terramar', 'image' => 'terramar.png'),
            'KS' => array('name' => 'CUPRA Raval', 'image' => 'raval.png')
        );

        if (!isset($models[$modelCode])) {
            return array('code' => $modelCode, 'name' => 'CUPRA', 'image' => 'cupra-symbol.svg');
        }

        return array(
            'code' => $modelCode,
            'name' => $models[$modelCode]['name'],
            'image' => $models[$modelCode]['image']
        );
    }

    public static function createOrUpdateVehicle($vehicle, $accountId)
    {
        if (!is_array($vehicle)) {
            throw new InvalidArgumentException('Données véhicule invalides.');
        }

        $vin = isset($vehicle['vin']) ? strtoupper(trim($vehicle['vin'])) : '';

        if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
            throw new InvalidArgumentException('VIN CUPRA invalide.');
        }

        $account = self::getAccountCredentials($accountId);
        if (!is_array($account) || empty($account['enabled'])) {
            throw new Exception('Compte CUPRA introuvable ou désactivé.');
        }

        $logicalId = 'vehicle_' . hash('sha256', $vin);
        $eqLogic = self::byLogicalId($logicalId, 'eCupra');
        $isNew = !is_object($eqLogic);

        if ($isNew) {
            $eqLogic = new self();
            $eqLogic->setEqType_name('eCupra');
            $eqLogic->setLogicalId($logicalId);
            $eqLogic->setName('CUPRA');
            $eqLogic->setIsEnable(1);
            $eqLogic->setIsVisible(1);
        }

        $model = self::identifyVehicleModel($vin);
        $eqLogic->setConfiguration('vin', $vin);
        $eqLogic->setConfiguration('modelCode', $model['code']);
        $eqLogic->setConfiguration('modelName', $model['name']);
        $eqLogic->setConfiguration('modelImage', $model['image']);
        $eqLogic->setConfiguration('accountId', $accountId);
        $eqLogic->setConfiguration('enrollmentStatus', $vehicle['enrollmentStatus'] ?? '');
        $eqLogic->setConfiguration('role', $vehicle['role'] ?? '');

        $eqLogic->save();
        $eqLogic->createForceSyncCmd();

        return $eqLogic;
    }
}

/**
 * Classe des commandes CUPRA.
 */
class eCupraCmd extends cmd
{
    public function execute($_options = array())
    {
        if ($this->getLogicalId() !== 'force_sync') {
            return;
        }

        try {
            $result = eCupra::synchronize();

            if (!is_array($result)) {
                throw new RuntimeException('Résultat de synchronisation invalide.');
            }

            if (!empty($result['busy'])) {
                $message = 'Forçage impossible : une synchronisation CUPRA est déjà en cours.';
                log::add('eCupra', 'info', $message);
                return $message;
            }

            if (empty($result['success'])) {
                throw new RuntimeException('La synchronisation CUPRA a échoué.');
            }

            $errorCount = (int) ($result['errorCount'] ?? 0);
            $message = (string) ($result['message'] ?? 'Synchronisation CUPRA terminée.');

            log::add(
                'eCupra',
                $errorCount > 0 ? 'warning' : 'info',
                'Forçage manuel terminé : ' .
                (int) ($result['processed'] ?? 0) . ' dataset(s), ' .
                (int) ($result['commands'] ?? 0) . ' commande(s), ' .
                $errorCount . ' erreur(s).'
            );

            return $message . ' ' . $errorCount . ' erreur(s).';

        } catch (Throwable $e) {
            log::add(
                'eCupra',
                'error',
                'Échec du forçage manuel CUPRA (détail masqué).'
            );

            throw new Exception(
                'La synchronisation CUPRA a échoué. Consultez le journal du plugin.'
            );
        }
    }
}

