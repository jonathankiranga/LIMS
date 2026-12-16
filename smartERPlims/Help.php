<?php
$Title = _('Accounting System Help');
include('includes/session.inc');
include('includes/header.inc');
?>
<style>
.erp-help-page { max-width:1100px; margin:24px auto; padding:0 18px 30px; color:#263746; font:14px/1.6 Arial,sans-serif; }
.erp-help-page h1 { margin:0 0 6px; font-size:25px; color:#19476d; }
.erp-help-page .intro { margin:0 0 20px; color:#667784; }
.erp-help-page .help-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:14px; }
.erp-help-page .help-card { background:#fff; border:1px solid #dfe6eb; border-radius:9px; padding:16px; }
.erp-help-page h2 { margin:0 0 7px; font-size:16px; color:#19476d; }
.erp-help-page p { margin:5px 0; }
.erp-help-page .help-note { margin-top:16px; padding:13px 15px; border-left:4px solid #245b87; background:#f2f6f9; }
</style>
<main class="erp-help-page">
    <h1>Accounting System Help</h1>
    <p class="intro">Quick guidance for working with accounting, sales, purchasing, inventory and financial records. Open Help from any screen to consult this guide without leaving your current work.</p>

    <div class="help-grid">
        <section class="help-card">
            <h2>Sales and quotations</h2>
            <p>Prepare customer quotations, review quotation lines and commercial terms, and continue approved sales documents through the sales workflow.</p>
        </section>
        <section class="help-card">
            <h2>Customers and debtors</h2>
            <p>Maintain customer account details and review the account information used by sales documents, receipts and debtor reporting.</p>
        </section>
        <section class="help-card">
            <h2>Invoices and receipts</h2>
            <p>Review posted sales invoices, record and allocate customer receipts, and use debtor enquiries to investigate outstanding balances.</p>
        </section>
        <section class="help-card">
            <h2>Purchasing and creditors</h2>
            <p>Manage supplier records, purchase documents, supplier invoices and payments. Check document status and account allocations before posting.</p>
        </section>
        <section class="help-card">
            <h2>Inventory and stock</h2>
            <p>Maintain stock items and review quantities, locations, movements and valuation reports. Confirm the selected stock location before processing transactions.</p>
        </section>
        <section class="help-card">
            <h2>General ledger</h2>
            <p>Review chart-of-account activity, journals, accounting periods and financial reports. Verify dates and posting periods before finalising entries.</p>
        </section>
        <section class="help-card">
            <h2>Reports and enquiries</h2>
            <p>Use report filters deliberately: confirm the date range, account, document status and reporting period before interpreting or exporting results.</p>
        </section>
        <section class="help-card">
            <h2>Document Chatter</h2>
            <p>Where available, use the document Chatter panel to review system history and add contextual notes to the relevant accounting document.</p>
        </section>
    </div>

    <div class="help-note">
        <strong>Important:</strong> Help is an overlay. Closing it returns you to the same accounting screen. It does not submit forms, post transactions, or change the document you were working on.
    </div>
</main>
<?php include('includes/footer.inc'); ?>
