# CUPRA Connect

Plugin Jeedom permettant de récupérer les données des véhicules CUPRA à partir du portail officiel **Volkswagen Group EU Data Act** : `https://eu-data-act.vwgroup-datahub.com/`.

- **Identifiant :** `cupraConnect`
- **Nom :** CUPRA Connect
- **Auteur :** Pat89
- **Licence :** AGPL-3.0
- **Version minimale de Jeedom :** 4.4
- **Catégorie :** Communication

Le plugin fonctionne de manière autonome et en lecture seule.

## Fonctionnalités

- Connexion au portail Volkswagen Group EU Data Act via l'authentification du constructeur CUPRA.
- Récupération des véhicules associés au compte.
- Découverte des véhicules et de leurs données disponibles.
- Création automatique des équipements correspondant aux véhicules.
- Création dynamique des commandes d'information à partir des données fournies par Volkswagen.
- Traduction en français des noms des commandes reconnus par le plugin.
- Synchronisation périodique des données.
- Déclenchement manuel d'une synchronisation depuis la commande dédiée de l'équipement véhicule.
- Identification visuelle des modèles CUPRA pris en charge.

## Prérequis

### Prérequis côté véhicule et compte

- **Compte principal et accès à distance** : le véhicule doit être rattaché à l'utilisateur principal dans l'application My CUPRA, avec un abonnement CUPRA Connect actif.
- **Mode de confidentialité** : depuis l'écran du véhicule, vérifier que le mode privé ou confidentialité maximale est désactivé (véhicule en mode en ligne), afin que les données télémétriques puissent être transmises.
- Un véhicule compatible, associé au compte sur le portail.

### Prérequis côté Jeedom

- Jeedom 4.4 ou supérieur.
- Un compte CUPRA actif, avec l'adresse e-mail et le mot de passe utilisés dans l'application My CUPRA.
- Une connexion Internet permettant à Jeedom de communiquer avec les services Volkswagen Group.

### Demande préalable des données du véhicule

Avant de configurer le plugin dans Jeedom, il est indispensable d'activer la mise à disposition continue des données sur le portail :

1. Ouvrir le portail [Volkswagen Group EU Data Act](https://eu-data-act.vwgroup-datahub.com/).
2. Sélectionner **CUPRA**. Le portail redirige vers le service d'authentification du constructeur : se connecter avec ses identifiants CUPRA. Le portail EU Data Act reprend ensuite la main pour terminer la configuration.
3. Accéder à **Clusters de données**, puis à **Vue d'ensemble du véhicule**.
4. Si le véhicule n'est pas encore associé au compte, suivre la procédure proposée par le portail pour le connecter et donner les autorisations nécessaires.
5. Cliquer sur **« Obtenir des données personnalisées pour le véhicule »**.
6. Suivre les instructions et configurer une demande continue avec une fréquence de **15 minutes**.
7. Attendre que Volkswagen génère les premiers jeux de données. Les fichiers apparaissent ensuite dans la liste de livraison des données, en principe toutes les 15 minutes. La première mise à disposition peut prendre un certain temps.

Cette demande doit être effectuée directement sur le portail. Le plugin Jeedom ne peut pas créer ni activer cette demande : il télécharge uniquement les jeux de données que Volkswagen a déjà mis à disposition.

Sans demande continue active, le plugin ne disposera pas des nouveaux jeux de données du véhicule.

La disponibilité des données dépend du véhicule, de son équipement et des informations effectivement mises à disposition par Volkswagen.

## Installation

Installer le plugin CUPRA Connect dans Jeedom, puis l'activer depuis la page de gestion des plugins.

Après installation ou mise à jour, le plugin prépare automatiquement son répertoire sécurisé destiné aux sessions de connexion.

## Configuration des identifiants CUPRA

1. Ouvrir la configuration du plugin dans Jeedom.
2. Renseigner l'adresse e-mail du compte CUPRA utilisé dans l'application My CUPRA.
3. Renseigner le mot de passe correspondant à ce compte CUPRA.
4. Cliquer sur **Connexion**.
5. Attendre la connexion aux services CUPRA et la synchronisation initiale.

Le plugin prend en charge un seul compte CUPRA.

Le mot de passe est conservé de manière sécurisée dans la configuration du plugin. Lors d'une modification ultérieure, laisser le champ du mot de passe vide permet de conserver le mot de passe déjà enregistré.

Le bouton **Supprimer le compte** permet de supprimer les identifiants enregistrés et leur session locale.

## Découverte des véhicules

Après la connexion, le plugin récupère les véhicules associés au compte et crée les équipements Jeedom correspondants.

Les équipements sont accessibles depuis la page **Mes véhicules CUPRA**.

Les informations affichées proviennent de la dernière découverte du véhicule.

## Commandes et données

Les données récupérées par le plugin proviennent des jeux de données mis à disposition sur le portail **Volkswagen Group EU Data Act** (`eu-data-act.vwgroup-datahub.com`). Les commandes sont créées automatiquement à partir des champs présents dans ces jeux de données.

La liste des commandes n'est donc pas fixe : elle peut varier selon le modèle, la motorisation, l'équipement du véhicule et les données disponibles auprès du service Volkswagen.

Les noms des champs connus sont traduits en français par le plugin afin de proposer des commandes Jeedom lisibles. Lorsqu'un champ n'est pas encore reconnu par le dictionnaire de traduction, son nom d'origine est conservé.

Les données sont récupérées en lecture seule. Le plugin ne permet pas de piloter le véhicule.

La date des données affichée correspond à la date de création du jeu de données du véhicule, et non à la date de téléchargement du fichier.

Certaines valeurs nécessitent une conversion pour être présentées dans une unité compréhensible. Par exemple, la température extérieure est convertie en degrés Celsius.

## Synchronisation

La connexion initiale déclenche une première synchronisation.

Par la suite, le plugin utilise la tâche périodique native de Jeedom pour lancer une synchronisation toutes les 15 minutes.

Le plugin évite les synchronisations simultanées grâce à un mécanisme de verrouillage. Les jeux de données inchangés ne sont pas retraités inutilement.

La fréquence de mise à disposition des nouvelles données dépend toutefois de Volkswagen Group : une synchronisation Jeedom ne garantit pas que de nouvelles données soient disponibles à chaque passage.

### Forçage manuel

La commande **« Forçage synchronisation »**, disponible sur l'équipement du véhicule, permet de déclencher manuellement une synchronisation avec le portail Volkswagen Group EU Data Act.

Elle effectue exactement le même traitement que la synchronisation automatique : elle récupère les jeux de données déjà mis à disposition par Volkswagen.

Elle ne demande pas de nouvelles données au véhicule et ne modifie aucun paramètre de celui-ci.

**À utiliser avec parcimonie !** Les données étant normalement synchronisées automatiquement toutes les 15 minutes, les déclenchements manuels répétés n'apportent généralement rien.

En cas de problème, consulter le journal **cupraConnect** dans Jeedom.

## Identification des véhicules

Le plugin utilise les informations d'identification du véhicule pour déterminer son modèle et sélectionner une illustration locale lorsqu'un modèle est reconnu.

Modèles identifiés :

| Code modèle | Véhicule |
| --- | --- |
| KL | CUPRA Leon |
| KM | CUPRA Formentor |
| K1 | CUPRA Born |
| 5F | CUPRA Ateca |
| KR | CUPRA Tavascan |
| KP | CUPRA Terramar |
| KS | CUPRA Raval |

Une illustration générique CUPRA est utilisée lorsque le modèle ne peut pas être identifié.

Les illustrations sont stockées localement dans le répertoire `desktop/images/vehicles/`.

## Sécurité et confidentialité

- Le plugin est en lecture seule.
- Il ne transmet aucune commande de pilotage au véhicule.
- Les sessions locales sont stockées dans le répertoire `data/sessions`.
- Ce répertoire est créé avec des permissions restrictives (`0700`).
- Les informations sensibles du compte ne doivent pas être publiées dans les journaux ou dans les rapports de diagnostic.

Ne jamais partager son mot de passe, ses cookies de connexion ou ses jetons d'authentification.

## Limites

Le plugin dépend du portail **Volkswagen Group EU Data Act** (`eu-data-act.vwgroup-datahub.com`) et des données que Volkswagen Group y met à disposition.

La disponibilité, la fréquence d'actualisation et le contenu des données peuvent varier selon le véhicule et les services Volkswagen.

Le plugin ne garantit pas la présence de toutes les informations pour tous les modèles.

Aucune fonction de commande à distance, de pilotage ou de géolocalisation n'est proposée.

## Licence

Ce projet est distribué sous licence **GNU Affero General Public License v3.0 (AGPL-3.0)**.

