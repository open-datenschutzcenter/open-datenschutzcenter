import DataTable from "datatables.net-dt";

Array.prototype.forEach.call(document.getElementsByClassName('dataTable'), function (element) {
    new DataTable('#' + element.getAttribute('id'), {
        responsive: true,
        dom: 'Bfrtip',
        buttons: [
            {
                extend: 'csv',
                exportOptions: {
                    columns: ':not(.hide-in-export)'
                }
            },
            {
                extend: 'excel',
                exportOptions: {
                    columns: ':not(.hide-in-export)'
                }
            }
        ]
    });
});

// Listen on the document: DataTables keeps only the rows of the current page in the document,
// so listeners on the rows themselves would be missing from page 2 on.
document.addEventListener('click', function (event) {
    if (event.target.closest('a, button, input, select, label')) {
        return;
    }
    const element = event.target.closest('[data-href]');
    if (element) {
        window.location.href = element.getAttribute('data-href');
    }
});
