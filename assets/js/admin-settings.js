(function () {
    'use strict';

    function renumberRows() {
        var rows = document.querySelectorAll('#oria-fields-body .oria-field-row');
        rows.forEach(function (row, index) {
            row.querySelectorAll('[name]').forEach(function (input) {
                input.name = input.name.replace(/fields\[[^\]]+\]/, 'fields[' + index + ']');
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var addButton = document.getElementById('oria-add-field');
        var body = document.getElementById('oria-fields-body');
        var template = document.getElementById('oria-field-row-template');

        if (addButton && body && template) {
            addButton.addEventListener('click', function () {
                var index = body.querySelectorAll('.oria-field-row').length;
                var html = template.innerHTML.replace(/__INDEX__/g, String(index));
                var wrapper = document.createElement('tbody');
                wrapper.innerHTML = html.trim();
                var row = wrapper.querySelector('tr');

                if (row) {
                    body.appendChild(row);
                    renumberRows();
                }
            });

            body.addEventListener('click', function (event) {
                var row = event.target.closest('.oria-field-row');
                if (!row) {
                    return;
                }

                if (event.target.closest('.oria-move-up')) {
                    var previous = row.previousElementSibling;
                    if (previous) {
                        body.insertBefore(row, previous);
                        renumberRows();
                    }
                }

                if (event.target.closest('.oria-move-down')) {
                    var next = row.nextElementSibling;
                    if (next) {
                        body.insertBefore(next, row);
                        renumberRows();
                    }
                }
            });
        }
    });
}());
