<?php
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

sendVarToJS('eqType', 'cupraConnect');

$eqLogics = eqLogic::byType('cupraConnect');
?>

<div class="row row-overflow">
    <div class="col-xs-12 eqLogicThumbnailDisplay">
        <legend><i class="fas fa-car"></i> {{Mes véhicules CUPRA}}</legend>

        <div class="eqLogicThumbnailContainer">
            <div class="cursor logoPrimary eqLogicAction" data-action="add">
                <i class="fas fa-plus-circle"></i><br />
                <span>{{Ajouter un équipement}}</span>
            </div>
            <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
                <i class="fas fa-wrench"></i><br />
                <span>{{Configuration}}</span>
            </div>
        </div>

        <div class="panel">
            <div class="panel-body">
                <div class="eqLogicThumbnailContainer">
                    <?php foreach ($eqLogics as $eqLogic) {
                        $opacity = $eqLogic->getIsEnable() ? '' : ' disableCard';
                        $image = basename((string) $eqLogic->getConfiguration('modelImage', 'cupra-symbol.svg'));
                        if (!in_array($image, array('cupra-symbol.svg', 'leon.png', 'formentor.png', 'born.png', 'ateca.png', 'tavascan.png', 'terramar.png', 'raval.png'), true)) {
                            $image = 'cupra-symbol.svg';
                        }
                        $imageUrl = 'plugins/cupraConnect/desktop/images/vehicles/' . $image;
                        echo '<div class="eqLogicDisplayCard cursor' . $opacity . '" data-eqLogic_id="' . (int) $eqLogic->getId() . '">';
                        echo '<img src="' . htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') . '" alt="CUPRA" style="width:90px;height:65px;object-fit:contain;margin:5px 0;" /><br />';
                        echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
                        echo '</div>';
                    } ?>
                </div>
                <?php if (count($eqLogics) === 0) { ?>
                    <div class="alert alert-info">
                        {{Aucun véhicule découvert. Utilisez la configuration du plugin pour lancer la découverte.}}
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>

    <div class="col-lg-12 eqLogic" style="display:none;">
        <div class="input-group pull-right">
            <a class="btn btn-success eqLogicAction" data-action="save">
                <i class="fas fa-check-circle"></i> {{Sauvegarder}}
            </a>
            <a class="btn btn-danger eqLogicAction" data-action="remove">
                <i class="fas fa-minus-circle"></i> {{Supprimer}}
            </a>
        </div>

        <ul class="nav nav-tabs">
            <li class="active"><a href="#eqlogictab" data-toggle="tab">{{Équipement}}</a></li>
            <li><a href="#commandtab" data-toggle="tab">{{Commandes}}</a></li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane active" id="eqlogictab">
                <br />
                <form class="form-horizontal">
                    <fieldset>
                        <legend>{{Général}}</legend>

                        <div class="form-group">
                            <label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
                            <div class="col-sm-6">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;" />
                                <input type="text" class="eqLogicAttr form-control" data-l1key="name" />
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="col-sm-4 control-label">{{Objet parent}}</label>
                            <div class="col-sm-6">
                                <select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
                                    <option value="">{{Aucun}}</option>
                                    <?php foreach (jeeObject::buildTree(null, false) as $object) { ?>
                                        <option value="<?php echo (int) $object->getId(); ?>">
                                            <?php echo str_repeat('&nbsp;&nbsp;', (int) $object->getConfiguration('parentNumber')) . htmlspecialchars($object->getName(), ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php } ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="col-sm-4 control-label">{{Activer}}</label>
                            <div class="col-sm-6">
                                <input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" />
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="col-sm-4 control-label">{{Visible}}</label>
                            <div class="col-sm-6">
                                <input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" />
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>{{Identification du véhicule}}</legend>
                        <div class="form-group">
                            <div class="col-sm-12 text-center">
                                <img id="vehicleModelImage"
                                     src="plugins/cupraConnect/desktop/images/vehicles/cupra-symbol.svg"
                                     alt="CUPRA"
                                     style="width:360px;height:200px;object-fit:contain;margin:10px auto;" />
                                <div id="vehicleModelName" style="font-weight:bold;margin-bottom:15px;">CUPRA</div>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>{{Informations du véhicule}}</legend>
                        <div class="form-group">
                            <label class="col-sm-4 control-label">{{Statut d'inscription}}</label>
                            <div class="col-sm-6">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="enrollmentStatus" readonly />
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-4 control-label">{{Rôle du véhicule}}</label>
                            <div class="col-sm-6">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="role" readonly />
                            </div>
                        </div>
                        <p class="help-block">{{Ces informations proviennent de la dernière découverte du véhicule.}}</p>
                    </fieldset>
                </form>
            </div>

            <div class="tab-pane" id="commandtab">
                <br />
                <table id="table_cmd" class="table table-bordered table-condensed">
                    <thead>
                        <tr>
                            <th>{{ID}}</th>
                            <th>{{Nom}}</th>
                            <th>{{Date des données}}</th>
                            <th>{{Afficher}}</th>
                            <th>{{Historiser}}</th>
                            <th>{{Valeur actuelle}}</th>
                            <th>{{Options}}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
include_file('desktop', 'cupraConnect', 'js', 'cupraConnect');
include_file('core', 'plugin.template', 'js');
?>
