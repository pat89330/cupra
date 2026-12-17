$("#table_cmd").sortable({
    axis: "y",
    cursor: "move",
    items: ".cmd",
    placeholder: "ui-state-highlight",
    tolerance: "intersect",
    forcePlaceholderSize: true
});

function saveEqLogic(_eqLogic) {
    if (!isset(_eqLogic.configuration)) {
        _eqLogic.configuration = {};
    }
    return _eqLogic;
}

function printEqLogic(_eqLogic) {
    if (isset(_eqLogic) && isset(_eqLogic.id)) {
        $("#table_cmd tbody").empty();

        var configuration = _eqLogic.configuration || {};
        var allowedImages = ["cupra-symbol.svg", "leon.png", "formentor.png", "born.png", "ateca.png", "tavascan.png", "terramar.png", "raval.png"];
        var modelImage = configuration.modelImage || "cupra-symbol.svg";
        var modelName = configuration.modelName || "CUPRA";

        if (allowedImages.indexOf(modelImage) === -1) {
            modelImage = "cupra-symbol.svg";
        }

        $("#vehicleModelImage").attr(
            "src",
            "plugins/cupraConnect/desktop/images/vehicles/" + modelImage
        );
        $("#vehicleModelName").text(modelName);
    }
}

function formatCmdValueDate(_date) {
    if (!isset(_date) || _date === '') {
        return '—';
    }

    var date = String(_date);
    var match = date.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/);

    if (match) {
        return match[3] + '/' + match[2] + '/' + match[1]
            + (match[4] ? ' ' + match[4] + ':' + match[5] + ':' + match[6] : '');
    }

    return date;
}

function addCmdToTable(_cmd) {
    if (!isset(_cmd)) {
        _cmd = {configuration: {}};
    }

    var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">';
    tr += '<td><span class="cmdAttr" data-l1key="id"></span></td>';
    tr += '<td><span class="cmdAttr" data-l1key="name"></span></td>';
    tr += '<td><span class="cmd-date">—</span></td>';
    tr += '<td><input type="checkbox" class="cmdAttr" data-l1key="isVisible" /></td>';
    tr += '<td><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" /></td>';
    tr += '<td><input class="form-control input-sm cmd-value" readonly /></td>';
    tr += '<td><a class="btn btn-default btn-xs cmdAction" data-action="configure">';
    tr += '<i class="fas fa-cogs"></i></a></td>';
    tr += '</tr>';

    $("#table_cmd tbody").append(tr);

    var row = $("#table_cmd tbody tr:last");
    row.setValues(_cmd, ".cmdAttr");

    if (_cmd.type === "info" && isset(_cmd.id)) {
        $.ajax({
            type: "POST",
            url: "plugins/cupraConnect/core/ajax/cupraConnect.ajax.php",
            dataType: "json",
            data: {
                action: "getCommandDate",
                command_id: _cmd.id
            },
            success: function(data) {
                if (data && data.state === "ok" && data.result) {
                    row.find(".cmd-date").text(
                        formatCmdValueDate(data.result.valueDate)
                    );
                }
            }
        });

        jeedom.cmd.execute({
            id: _cmd.id,
            cache: 1,
            notify: false,
            success: function(result) {
                row.find(".cmd-value").val(result);
            }
        });

        jeedom.cmd.update[_cmd.id] = function(options) {
            row.find(".cmd-value").val(options.display_value);
            row.find(".cmd-date").text(formatCmdValueDate(options.valueDate));
        };
    }
}
