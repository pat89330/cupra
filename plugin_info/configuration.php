<?php

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');

if (!isConnect('admin')) {
    include_file('desktop', '404', 'php');
    die();
}

require_once dirname(__FILE__) . '/../core/class/cupraConnect.class.php';

$accounts = cupraConnect::getAccounts();
$account = count($accounts) > 0 ? $accounts[0] : array();

$email = isset($account['email']) ? $account['email'] : '';
$hasAccount = !empty($account['id']);
?>

<div class="form-horizontal">
    <fieldset>
        <legend>
            <i class="fas fa-car"></i> {{Compte CUPRA}}
        </legend>

        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            {{Un seul compte CUPRA peut être associé au plugin.}}
        </div>

        <div class="form-group">
            <label class="col-sm-3 control-label">{{Adresse e-mail}}</label>
            <div class="col-sm-6">
                <input type="email"
                       class="form-control"
                       id="cupraEmail"
                       value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                       autocomplete="username"
                       placeholder="{{Adresse e-mail du compte CUPRA}}">
            </div>
        </div>

        <div class="form-group">
            <label class="col-sm-3 control-label">{{Mot de passe}}</label>
            <div class="col-sm-6">
                <input type="password"
                       class="form-control"
                       id="cupraPassword"
                       value=""
                       autocomplete="new-password"
                       placeholder="{{Laisser vide pour conserver le mot de passe actuel}}">
                <span class="help-block">
                    <?php if ($hasAccount) { ?>
                        <i class="fas fa-lock"></i>
                        {{Un mot de passe est déjà enregistré. Il reste masqué.}}
                    <?php } else { ?>
                        {{Saisissez le mot de passe de votre compte CUPRA.}}
                    <?php } ?>
                </span>
            </div>
        </div>

        <div class="form-group">
            <div class="col-sm-6 col-sm-offset-3">
                <button class="btn btn-success" id="bt_cupraSave">
                    <i class="fas fa-save"></i> {{Connexion}}
                </button>
                <button class="btn btn-danger" id="bt_cupraDelete"
                        <?php echo $hasAccount ? '' : 'disabled'; ?>>
                    <i class="fas fa-trash"></i> {{Supprimer le compte}}
                </button>
            </div>
        </div>

        <div class="form-group">
            <label class="col-sm-3 control-label">{{État du compte}}</label>
            <div class="col-sm-6">
                <div id="cupraAccountStatus" class="alert alert-info">
                    <?php if ($hasAccount) { ?>
                        {{Compte CUPRA enregistré. Connexion non testée.}}
                    <?php } else { ?>
                        {{Aucun compte CUPRA enregistré.}}
                    <?php } ?>
                </div>
            </div>
        </div>
    </fieldset>
</div>

<?php include_file('desktop', 'cupraConnect_configuration', 'js', 'cupraConnect'); ?>
