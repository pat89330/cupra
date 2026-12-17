/* Configuration du compte CUPRA - mono-compte */

(function() {
    'use strict';

    var ajaxUrl = 'plugins/cupraConnect/core/ajax/cupraConnect.ajax.php';

    function setStatus(message, level) {
        $('#cupraAccountStatus')
            .removeClass('alert-info alert-success alert-warning alert-danger')
            .addClass('alert-' + (level || 'info'))
            .text(message);
    }

    function showAlert(message, level) {
        if ($.fn.showAlert) {
            $.fn.showAlert({
                message: message,
                level: level || 'info'
            });
        } else {
            setStatus(message, level);
        }
    }

    function ajaxRequest(data, successCallback, completeCallback, errorCallback) {
        $.ajax({
            type: 'POST',
            url: ajaxUrl,
            data: data,
            dataType: 'json',
            global: false,

            success: function(response) {
                if (!response || response.state !== 'ok') {
                    var message = response && response.result
                        ? response.result
                        : '{{Une erreur est survenue.}}';
                    showAlert(message, 'danger');
                    if (typeof errorCallback === 'function') {
                        errorCallback(response ? response.result : null);
                    }
                    return;
                }

                if (typeof successCallback === 'function') {
                    successCallback(response.result);
                }
            },

            error: function(request, status, error) {
                showAlert('{{Erreur lors de la communication avec Jeedom.}}', 'danger');

                if (typeof handleAjaxError === 'function') {
                    handleAjaxError(request, status, error);
                }
            },

            complete: function() {
                if (typeof completeCallback === 'function') {
                    completeCallback();
                }
            }
        });
    }

    function refreshAccountStatus(preserveStatus) {
        ajaxRequest({
            action: 'getAccountStatus'
        }, function(result) {
            if (result && result.configured) {
                $('#cupraEmail').val(result.email || '');
                $('#cupraPassword').val('');
                $('#bt_cupraDelete').prop('disabled', false);

                if (preserveStatus !== true) {
                    setStatus(
                        '{{Compte CUPRA enregistré. Connexion non testée.}}',
                        'success'
                    );
                }
            } else {
                $('#cupraEmail').val('');
                $('#cupraPassword').val('');
                $('#bt_cupraDelete').prop('disabled', true);

                setStatus('{{Aucun compte CUPRA enregistré.}}', 'info');
            }
        });
    }

    function displaySyncResult(result) {
        if (result && result.busy === true) {
            setStatus(
                result.message || '{{Une synchronisation CUPRA est déjà en cours.}}',
                'warning'
            );
            return;
        }

        if (!result || result.success !== true) {
            setStatus(
                '{{Le compte est enregistré, mais la synchronisation CUPRA a échoué.}}',
                'warning'
            );
            return;
        }

        var message =
            '{{Équipements : }}' +
            result.total +
            ' {{au total (}}' +
            result.created +
            ' {{créé(s), }}' +
            result.updated +
            ' {{mis à jour). Datasets traités : }}' +
            result.processed +
            '. {{Commandes traitées : }}' +
            result.commands +
            '.';

        if (result.errorCount > 0) {
            message += ' {{Erreurs : }}' + result.errorCount + '.';

            if (Array.isArray(result.errors) && result.errors.length > 0) {
                message += ' ' + result.errors.join(' ');
            }

            setStatus(message, 'warning');
        } else {
            setStatus(message, 'success');
        }
    }

    $(document)
        .off('click.cupraConnect', '#bt_cupraSave')
        .on('click.cupraConnect', '#bt_cupraSave', function(event) {
            event.preventDefault();

            var button = $(this);
            var email = $.trim($('#cupraEmail').val());
            var password = $('#cupraPassword').val();

            if (!email) {
                showAlert('{{Veuillez saisir votre adresse e-mail CUPRA.}}', 'warning');
                return;
            }


            button.prop('disabled', true);
            setStatus('{{Connexion aux serveurs CUPRA et synchronisation en cours...}}', 'info');

            ajaxRequest({
                action: 'saveAccount',
                email: email,
                password: password
            }, function(result) {
                $('#cupraPassword').val('');

                if (result && result.configured === true) {
                    if (result.syncError === true) {
                        setStatus(
                            '{{Compte enregistré, mais la synchronisation initiale a échoué. Consultez le journal CUPRA.}}',
                            'warning'
                        );
                    } else {
                        displaySyncResult(result.syncResult);
                    }

                    refreshAccountStatus(true);
                } else {
                    showAlert('{{Le compte CUPRA n’a pas pu être confirmé comme enregistré.}}', 'danger');
                }
            }, function() {
                button.prop('disabled', false);
            }, function() {
                $('#cupraEmail').val('');
                $('#cupraPassword').val('');
                refreshAccountStatus();
            });

            password = '';
        });



    $(document)
        .off('click.cupraConnect', '#bt_cupraDelete')
        .on('click.cupraConnect', '#bt_cupraDelete', function(event) {
            event.preventDefault();


            var button = $(this);
            button.prop('disabled', true);

            ajaxRequest({
                action: 'deleteAccount'
            }, function() {
                $('#cupraEmail').val('');
                $('#cupraPassword').val('');
                showAlert('{{Compte CUPRA supprimé.}}', 'success');
                refreshAccountStatus();
            }, function() {
                button.prop('disabled', false);
            });
        });

    $(document).ready(function() {
        refreshAccountStatus();
    });

})();
