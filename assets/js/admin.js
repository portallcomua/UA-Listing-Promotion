document.addEventListener('DOMContentLoaded', function () {
    var add = document.getElementById('ualp-add-package');
    var body = document.getElementById('ualp-package-rows');
    if (!add || !body) return;
    add.addEventListener('click', function () {
        var rows = body.querySelectorAll('tr');
        var index = rows.length;
        var source = rows.length ? rows[rows.length - 1] : null;
        if (!source) return;
        var row = source.cloneNode(true);
        row.querySelectorAll('input').forEach(function (input) {
            input.name = input.name.replace(/packages\[\d+\]/, 'packages[' + index + ']');
            if (/\[id\]$/.test(input.name)) input.value = 'package-' + Date.now() + '-' + index;
            else if (input.type === 'checkbox') input.checked = false;
            else if (input.type === 'number') input.value = input.name.indexOf('[duration]') !== -1 ? '7' : '0';
            else input.value = '';
        });
        body.appendChild(row);
    });
});