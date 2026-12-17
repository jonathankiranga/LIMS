
    <link href="css/chainofcustody.css" rel="stylesheet" type="text/css"/>
    <link rel="stylesheet" href="css/tracksamples.css">
    <link href="css/chainofcustody.css" rel="stylesheet" type="text/css"/>
   
    <div class="action-menu">
        <i class="fas fa-exchange-alt">Chain of Custody</i>
        <div class="btn btn-icon action-item" id="displayactiverow"></div>
    </div>
    <section class="container border rounded p-3 mb-4 bg-light" id="custodyReceiptPrintPanel">
        <h5 class="mb-2">Department Sample Receipt Printing</h5>
        <p class="small text-muted mb-2">Search by Batch Ref or Sample ID. Department receipt PDFs become available only after physical receipt has been recorded for that department. Customer details are not shown on the receipts.</p>
        <div class="d-flex flex-wrap gap-2">
            <input type="text" id="custodyReceiptSearchQuery" class="form-control form-control-sm" style="max-width:360px" placeholder="Enter Batch Ref or Sample ID">
            <button type="button" id="custodySearchReceiptsBtn" class="btn btn-outline-primary btn-sm">Find Receipts</button>
        </div>
        <div id="custodyReceiptSearchResults" class="mt-3" aria-live="polite"></div>
    </section>
   <!-- Sample Data Table -->
    <div class="container">
        <input type="text" id="searchQuery" placeholder="Search...">
        <button id="searchButton">Search</button>

        <h2>Registered Samples</h2>
        <table class="table table-striped-columns table-bordered" id="data-table">
            <thead>
                <tr>
                    <th>Date of Registration</th>
                    <th>Sampling Date</th>
                    <th>Sample Standard</th>
                    <th>External Sample Reference</th>
                    <th>System Sample No.</th>
                    <th>Batch No.</th>
                    <th>Manufacture Date</th>
                    <th>Expiry Date</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <!-- Rows will be dynamically populated -->
            </tbody>
        </table>
        
        <nav class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3" aria-label="Sample table pagination">
            <span id="paginationInfo" class="small text-muted" aria-live="polite">Page 1 of 1</span>
            <ul class="pagination mb-0" id="pagination"></ul>
        </nav>
    </div>
   
   

<div class="modal" id="chainOfCustodyModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Chain of Custody</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="chainOfCustodyForm">
          <div class="mb-3">
            <label for="custodyExternalSample" class="form-label">External Sample Reference</label>
            <input type="text" class="form-control" id="custodyExternalSample" readonly>
          </div>
          <div class="mb-3">
            <label for="custodySampleID" class="form-label">System Sample No.</label>
            <input type="text" class="form-control" id="custodySampleID" name="custodySampleID" readonly>
          </div>
          <div class="mb-3">
            <label for="handlerName" class="form-label">Handler Name</label>
            <input type="text" class="form-control" id="handlerName" name="handlerName" required>
          </div>
          <div class="mb-3">
            <label for="action" class="form-label">Action</label>
            <input type="text" class="form-control" id="action" name="action" required>
          </div>
          <div class="mb-3">
            <label for="location" class="form-label">Location</label>
            <input type="text" class="form-control" id="location" name="location" required>
          </div>
            <div class="mb-3">
            <label for="location" class="form-label">NOTES</label>
            <input type="text" class="form-control" id="narration" name="narration" required>
          </div>
          <button type="submit" class="btn btn-primary">Update Custody</button>
        </form>
      </div>
    </div>
  </div>
</div>



<script>
    
    $(document).ready(function() {
        // Department receipt printing is owned by Chain of Custody. Search results
        // expose a PDF only when at least one sample in that department was received.
        function escapeCustodyReceiptText(value) {
            return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
            });
        }

        $(document).off('click', '#custodySearchReceiptsBtn').on('click', '#custodySearchReceiptsBtn', function () {
            const query = ($('#custodyReceiptSearchQuery').val() || '').trim();
            const output = document.getElementById('custodyReceiptSearchResults');
            if (!query) {
                if (output) output.innerHTML = '<div class="alert alert-warning py-2">Enter a Batch Ref or Sample ID.</div>';
                return;
            }
            if (output) output.innerHTML = '<span class="text-muted">Searching physically received samples...</span>';
            fetch('ajax/searchSampleReceipts.php?q=' + encodeURIComponent(query), { credentials: 'same-origin' })
                .then(function (response) {
                    if (!response.ok) throw new Error('Receipt search request failed.');
                    return response.json();
                })
                .then(function (data) {
                    if (!output) return;
                    if (!data.success) {
                        output.innerHTML = '<div class="alert alert-danger py-2">' + escapeCustodyReceiptText(data.message || 'Search failed.') + '</div>';
                        return;
                    }
                    if (!data.registrations || !data.registrations.length) {
                        output.innerHTML = '<div class="alert alert-info py-2">No matching registrations found.</div>';
                        return;
                    }
                    output.innerHTML = data.registrations.map(function (item) {
                        const chemicalCount = Number(item.chemical_received_count || 0);
                        const microCount = Number(item.microbiological_received_count || 0);
                        const chemicalUrl = 'ajax/printAnonymousSampleReceipt.php?header_id=' + encodeURIComponent(item.header_id) + '&department=chemical';
                        const microUrl = 'ajax/printAnonymousSampleReceipt.php?header_id=' + encodeURIComponent(item.header_id) + '&department=microbiological';
                        const chemicalAction = chemicalCount > 0
                            ? '<a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener" href="' + chemicalUrl + '">Chemical PDF (' + chemicalCount + ' received)</a>'
                            : '<span class="small text-muted">Chemical: awaiting physical receipt</span>';
                        const microAction = microCount > 0
                            ? '<a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener" href="' + microUrl + '">Microbiological PDF (' + microCount + ' received)</a>'
                            : '<span class="small text-muted">Microbiological: awaiting physical receipt</span>';
                        return '<div class="border rounded bg-white p-2 mb-2">' +
                            '<div class="mb-2"><strong>Batch Ref:</strong> ' + escapeCustodyReceiptText(item.document_no) +
                            ' <span class="text-muted">| ' + escapeCustodyReceiptText(item.date || '') +
                            ' | Registered samples: ' + Number(item.sample_count || 0) + '</span></div>' +
                            '<div class="d-flex flex-wrap align-items-center gap-2">' + chemicalAction + microAction + '</div></div>';
                    }).join('');
                })
                .catch(function (error) {
                    console.error('Custody receipt search failed:', error);
                    if (output) output.innerHTML = '<div class="alert alert-danger py-2">Could not search receipts. Please try again.</div>';
                });
        });
        $(document).off('keydown', '#custodyReceiptSearchQuery').on('keydown', '#custodyReceiptSearchQuery', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#custodySearchReceiptsBtn').trigger('click');
            }
        });
$(document).on("click", ".action-button-chain", function () {
                        const activeRow = $(".active-row");
                        if (activeRow.length === 0) {
                            toastr.error("Please select a row first!");
                            return;
                        }

                        const sampleID = activeRow.data("sampleid");
                        const externalSample = activeRow.data("externalsample") || '';
                        const headerid = activeRow.data("headerid");

                           document.getElementById('custodySampleID').value = sampleID;
                           document.getElementById('custodyExternalSample').value = externalSample || 'Not provided';
                          new bootstrap.Modal(document.getElementById('chainOfCustodyModal')).show();
                    });

                $(document).on('click', '.view-custody', function() {
                    let sampleId = $(this).data('sampleid');
                    let row = $(this).closest('tr');

     // Check if custody row already exists
                    if (row.next().hasClass('custody-row')) {
                        row.next().toggle(); // toggle visibility
                        return;
                    }
                    

                    // Otherwise, fetch custody records via AJAX
                    $.ajax({
                        url: 'ajax/get_custody.php',
                        type: 'GET',
                        data: { sample_id: sampleId },
                        success: function(response) {
                            let custodyHtml = '<tr class="custody-row"><td colspan="9">';
                            custodyHtml += '<table class="table table-sm table-bordered">';
                            custodyHtml += '<thead><tr><th>Date</th><th>Handled By</th><th>Location</th><th>Comments</th><th>Action/Task</th></tr></thead><tbody>';

                            if (response.length > 0) {
                                response.forEach(record => {
                                    custodyHtml += `<tr>
                                        <td>${record.DateTime}</td>
                                        <td>${record.HandlerName}</td>
                                        <td>${record.Location}</td>
                                        <td>${record.Notes}</td>
                                        <td>${record.Action}</td>
                                    </tr>`;
                                });
                            } else {
                                custodyHtml += '<tr><td colspan="5">No custody records found.</td></tr>';
                            }

                            custodyHtml += '</tbody></table></td></tr>';

                            row.after(custodyHtml);
                        }
                    });
                });
    
            // Handle row selection
            let currentPage = 1;
            const recordsPerPage = 50;

            function fetchData(page, query) {
                currentPage = page;
                $.ajax({
                    url: 'ajax/SampleRegistrationList.php', // Update with your PHP script path
                    method: 'GET',
                    data: {
                        page: page,
                        query: query
                    },
                    dataType: 'json',
                    success: function(response) {
                        displayResults(response.samples);
                        setupPagination(response.total_pages, page);
                        initializeRowClickListener();
                    },
                    error: function(xhr, status, error) {
                        console.error("Error fetching data: ", error);
                    }
                });
            }

            function displayResults(samples) {
                 
                let tableBody = $("#data-table tbody");
                
                tableBody.empty();
                samples.forEach(sample => {
                    if(sample.disposal_timestamp === null || sample.disposal_timestamp === undefined){
                        let mainRow = `
                            <tr data-sampleid="${sample.SampleID}"
                                data-externalsample="${escapeCustodyReceiptText(sample.ExternalSample || '')}"
                                data-headerid="${sample.HeaderID}" class="sample-data-row">
                                <td>${formatDate(sample.Date)}</td>
                                <td>${formatDate(sample.SamplingDate)}</td>
                                <td>${escapeCustodyReceiptText(sample.StandardName)}</td>
                                <td>${escapeCustodyReceiptText(sample.ExternalSample || '—')}</td>
                                <td>${escapeCustodyReceiptText(sample.SampleID)}</td>
                                <td>${escapeCustodyReceiptText(sample.BatchNo || '—')}</td>
                                <td>${formatDate(sample.ManufactureDate)}</td>
                                <td>${formatDate(sample.ExpDate)}</td>
                                <td><button class="btn btn-primary btn-sm action-button-chain" data-sampleid="${sample.SampleID}" data-headerid="${sample.HeaderID}">Book Custody</button></td>
                            </tr>
                            <tr class="collapse-row">
                                <td colspan="9">
                                    <div class="collapse-content">
                                        <button class="btn btn-sm btn-info view-custody" 
                                                data-sampleid="${sample.SampleID}">
                                            View Custody Trail
                                        </button>
                                        <div class="custody-details"></div>
                                    </div>
                                </td>
                            </tr>
                        `;

                   tableBody.append(mainRow);
                   } 
                });
  
                    // Rotate arrow
                    $("#data-table tbody tr[data-bs-toggle='collapse']").on('click', function() {
                        let $arrow = $(this).find('.toggle-arrow');
                        let target = $($(this).attr('data-bs-target'));
                        if (target.hasClass('show')) {
                            $arrow.css("transform", "rotate(0deg)");
                        } else {
                            $arrow.css("transform", "rotate(90deg)");
                        }
                    });
               
            }


            function setupPagination(totalPages, activePage) {
                const pages = Math.max(1, parseInt(totalPages, 10) || 1);
                const page = Math.min(Math.max(1, parseInt(activePage, 10) || 1), pages);
                const $pagination = $('#pagination').empty();

                $('#paginationInfo').text(`Page ${page} of ${pages}`);

                function addPage(label, targetPage, disabled, active, ariaLabel) {
                    const $item = $('<li>').addClass('page-item');
                    if (disabled) $item.addClass('disabled');
                    if (active) $item.addClass('active').attr('aria-current', 'page');

                    const $link = $('<a>', {
                        href: '#',
                        class: 'page-link',
                        text: label,
                        'aria-label': ariaLabel || label
                    });

                    if (disabled || active) {
                        $link.attr('tabindex', '-1');
                        if (disabled) $link.attr('aria-disabled', 'true');
                    } else {
                        $link.attr('data-page', targetPage);
                    }

                    $item.append($link);
                    $pagination.append($item);
                }

                addPage('First', 1, page === 1, false, 'First page');
                addPage('Previous', page - 1, page === 1, false, 'Previous page');

                const startPage = Math.max(1, Math.min(page - 2, pages - 4));
                const endPage = Math.min(pages, startPage + 4);

                for (let number = startPage; number <= endPage; number++) {
                    addPage(String(number), number, false, number === page, `Page ${number}`);
                }

                addPage('Next', page + 1, page === pages, false, 'Next page');
                addPage('Last', pages, page === pages, false, 'Last page');
            }

            $('#pagination').on('click', 'a.page-link[data-page]', function(e) {
                e.preventDefault();
                const requestedPage = parseInt($(this).attr('data-page'), 10);
                if (Number.isInteger(requestedPage) && requestedPage >= 1 && requestedPage !== currentPage) {
                    fetchData(requestedPage, $('#searchQuery').val());
                }
            });

            $('#searchButton').on('click', function() {
                currentPage = 1; // Reset to the first page on new search
                fetchData(currentPage, $('#searchQuery').val());
            });

            // Initial fetch
            fetchData(currentPage, '');

        
    });
    
    document.addEventListener("DOMContentLoaded", () => {
        const tableBody = document.querySelector("#data-table tbody");
        // Use event delegation to detect clicks on rows within the tbody
        tableBody.addEventListener("click", (event) => {
            const clickedRow = event.target.closest("tr"); // Identify the clicked row
             if (clickedRow) {
           // Remove 'selected' class from all rows
                const rows = tableBody.querySelectorAll("tr");
                rows.forEach(row => row.classList.remove("active-row"));
                 // Add 'selected' class to the clicked row
                clickedRow.classList.add("active-row");
                if (!clickedRow.classList.contains('sample-data-row')) return;
            const sampleID = clickedRow.getAttribute("data-sampleid");
            // Display the sampleID in the designated element
                document.getElementById("displayactiverow").innerHTML = sampleID || "No ID Found";
           }
        });
    });
    
    
    function initializeRowClickListener() {
        const tableBody = document.querySelector("#data-table tbody");
        // Use event delegation to detect clicks on rows within the tbody
        tableBody.addEventListener("click", (event) => {
            const clickedRow = event.target.closest("tr"); // Identify the clicked row
             if (clickedRow) {
           // Remove 'selected' class from all rows
                const rows = tableBody.querySelectorAll("tr");
                rows.forEach(row => row.classList.remove("active-row"));
                 // Add 'selected' class to the clicked row
                clickedRow.classList.add("active-row");
                if (!clickedRow.classList.contains('sample-data-row')) return;
                const sampleID = clickedRow.getAttribute("data-sampleid");
            // Display the sampleID in the designated element
                document.getElementById("displayactiverow").innerHTML = sampleID || "No ID Found";
           }
        });
        
    }
  
    document.getElementById('chainOfCustodyForm').addEventListener('submit', function(e) {
       e.preventDefault(); // Prevent the default form submission behavior

       const formData = new FormData(this); // Gather form data
       for (let i = 0; i < localStorage.length; i++) {
           const key = localStorage.key(i); // Get the key
           const value = localStorage.getItem(key); // Get the corresponding value
           formData.append(key, value); // Append the key-value pair to formData
       }

       fetch('ajax/save_coc_handler.php', {
           method: 'POST',
           body: formData
       })
       .then(response => response.json()) // Expecting JSON response from the server
       .then(data => {
           if (data.success) {
              toastr.success("Chain of custody saved successfully!");
               // Optionally, clear the form or perform other actions
               document.getElementById('chainOfCustodyForm').reset();
           } else {
               toastr.error('Error: ' + data.message);
           }
       })
       .catch(error => {
           console.error('Error:', error);
           toastr.error('An error occurred while saving the data.');
       });
   });
  
</script>
