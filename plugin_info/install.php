<?php

/**
 * Prépare le répertoire sécurisé des sessions CUPRA.
 */
function cupraConnect_ensureSessionDirectory()
{
    $sessionDirectory = dirname(__FILE__) . '/../data/sessions';

    if (!is_dir($sessionDirectory)) {
        $previousUmask = umask(0077);

        try {
            if (!mkdir($sessionDirectory, 0700, true) && !is_dir($sessionDirectory)) {
                throw new Exception('Impossible de créer le répertoire des sessions CUPRA.');
            }
        } finally {
            umask($previousUmask);
        }
    }

    clearstatcache(true, $sessionDirectory);

    if (!is_dir($sessionDirectory) || !is_writable($sessionDirectory)) {
        throw new Exception('Le répertoire des sessions CUPRA n’est pas accessible en écriture.');
    }

    if (!chmod($sessionDirectory, 0700)) {
        throw new Exception('Impossible de sécuriser les permissions du répertoire des sessions CUPRA.');
    }
}

function cupraConnect_install()
{
    cupraConnect_ensureSessionDirectory();
}

function cupraConnect_update()
{
    cupraConnect_ensureSessionDirectory();
}
