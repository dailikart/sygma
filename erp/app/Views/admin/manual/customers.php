<p>Customers come from converted leads, or you can add them directly.</p>
<h4>Add a customer</h4>
<ol class="steps">
    <li><span class="path">Sales → Customers</span> → <span class="btnname">New Customer</span>.</li>
    <li>Type B2B / B2C, name, phone, address, city, <strong>state</strong> (decides the GST type), GSTIN for B2B, EB service number.</li>
    <li><strong>EB / meter charges paid by</strong>: <em>Company</em> (included in your price) or <em>Customer</em> with the amount collected beyond the invoice (e.g. ₹5,000). This is the default for the customer's invoices.</li>
    <li>Many customers at once (e.g. from your old software)? Use <span class="btnname">Bulk upload</span>: see <a href="<?= site_url('admin/manual/bulk-upload') ?>">Bulk upload</a>.</li>
</ol>
<h4>Customer page</h4>
<p>Shows the customer's invoices, payments, balance due, projects and documents. From here: <span class="btnname">Create Invoice</span>, <span class="btnname">Edit</span>.</p>
<h4>Payment method (cash or bank loan)</h4>
<p>Shown on the customer page as <strong>Payment</strong>. Missed it on the lead? Click the pencil next to it (or <span class="btnname">Edit</span>) → <em>Payment method</em> → Save. The lead is updated too, and the invoice's payment mode is filled from it.</p>
<h4>Converted by mistake: back to lead</h4>
<p>Customer page → <span class="btnname">Back to lead</span>. The customer record is removed, quotations, documents and roof designs go back to the lead, and the lead is open again at its earlier status (e.g. Interested). It can be converted again later. The button shows only until a proforma or invoice is made (or a payment, project, complaint, AMC or accounting entry). To go back after that, first remove them: <strong>delete the invoice</strong>, then <strong>cancel the proforma</strong> (delete its advance receipt first, if any). A cancelled proforma does not stop it. If you press it too early, the message says what to remove.</p>
<h4>Customer documents (optional, for the subsidy / PCR)</h4>
<ol class="steps">
    <li>Open the project → the <strong>Application (PM Surya Ghar)</strong> stage (or <strong>EB / Net Meter</strong> for a project without it) → <strong>Customer documents</strong>. The list comes from <span class="path">Administration → Document Types</span>. Important ones have a red star <span class="text-danger">*</span>, but none is mandatory: upload what you have.</li>
    <li>Choose the file for each document (Aadhaar, EB bill, property tax…) and upload. Each has <span class="btnname">View</span> / <span class="btnname">Download</span>.</li>
    <li>Something not in the list? Use <span class="btnname">Add other document</span> and type its title.</li>
    <li>Uploaded the wrong file? Click the delete icon <i class="bi bi-trash text-danger"></i> next to it and upload again.</li>
</ol>
