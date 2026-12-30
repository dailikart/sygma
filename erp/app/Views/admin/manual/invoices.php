<p>The invoice is where a confirmed order becomes a job. Saving it can start the installation project.</p>
<h4>Two ways to bill</h4>
<ul>
    <li><strong>Direct invoice</strong> (as before): make the tax invoice and record payments on it.</li>
    <li><strong>Proforma first</strong>: proforma invoice → advance received against it → tax invoice when the material is delivered. The advance moves to the invoice.</li>
</ul>
<h4>Proforma invoice and advance</h4>
<ol class="steps">
    <li>Quotation page → <span class="btnname">Proforma invoice</span> (the customer is made from the lead if needed), or customer page → <span class="btnname">Proforma Invoice</span>, or <span class="path">Sales → Proforma Invoices</span> → New. Lines, kW and kit come from the quotation; change them if needed.</li>
    <li>Save. Send the PDF by <span class="btnname">Email</span> or download it. A proforma is <strong>not</strong> a sale: it is not in GST, sales or the accounts, and it can be edited while open.</li>
    <li>When the customer pays: <span class="btnname">Advance received</span> → amount, date, mode, bank / cash account → Save. A normal receipt number is given (it can be emailed); in the accounts it is a receipt from the customer.</li>
    <li>On delivery: <span class="btnname">Convert to invoice</span>. The invoice form opens filled from the proforma (change the lines if the delivery differs) → choose the payment mode → Save invoice. The advance receipts move to the invoice and show as <strong>Paid</strong>; the proforma is marked <em>Invoiced</em>.</li>
    <li>Record the balance on the invoice as usual.</li>
</ol>
<p class="small">The invoice total cannot be less than the advance. A proforma with an advance cannot be cancelled (delete the receipt first). An admin can <span class="btnname">Delete</span> a proforma that is not yet invoiced; its advance receipts and their accounting entries are deleted with it. Already converted? Delete the invoice first, then the proforma. If the invoice is deleted or cancelled, the proforma opens again with its advance. The proforma number prefix (PI) is in <span class="path">Settings → Numbering</span>; it can be switched off in <span class="path">Administration → Modules &amp; Options</span> (Invoices → Proforma invoices).</p>
<h4>Create an invoice</h4>
<ol class="steps">
    <li>Customer page → <span class="btnname">Create Invoice</span> (or <span class="path">Sales → Invoices</span> → New and pick the customer).</li>
    <li>Choose <strong>Subsidy customer</strong> or <strong>Non-subsidy customer</strong>, the installation type and the kW.</li>
    <li>Choose the <strong>payment mode</strong>: <em>Cash</em> or <em>Bank loan</em> (bank, loan amount, sanction ref). It can be set later, but material <strong>cannot be dispatched</strong> until it is set.</li>
    <li><strong>EB / meter charges paid by</strong>: filled from the customer. <em>Company</em> = shown as "–"; <em>Customer</em> = the amount (e.g. ₹5,000) collected beyond this invoice. It can be changed later on the invoice page.</li>
    <li>Pick the <strong>kit</strong> for the system, then:
        <ul>
            <li><span class="btnname">Load items (B2B)</span>: lists every item of the kit with qty, rate, HSN and GST, for an item-wise invoice.</li>
            <li><span class="btnname">Fill as B2C package</span>: one line "X kW Solar Power System – supply" with the kit value, plus a line for installation / service. The customer does not see the item break-up.</li>
        </ul>
        You can also add or change lines by hand.</li>
    <li>Keep <strong>Start the installation project</strong> ticked: the project is created and the site surveyor is notified. The kit you chose is what the store will dispatch, so the delivery note always shows the full material even on a B2C package invoice.</li>
    <li>To start the project earlier, when the lead is converted to a customer: <span class="btnname">Settings → More → Projects</span>, "Create the project when" = <em>The lead is converted to a customer</em>. The survey can then start before billing; the invoice made later joins that project (no second project), and the Payment stage waits for the invoice.</li>
    <li><strong>B2B product sale</strong>: add each item on its own line with your own price, choose <strong>Take stock from</strong> (the store). Saving takes the items out of that store; there is no project. Cancel / delete puts them back.</li>
    <li>Tick <strong>Email this invoice to the customer</strong> only if you want it sent now. Then <span class="btnname">Save invoice</span>.</li>
</ol>
<h4>On the invoice page</h4>
<ul>
    <li><span class="btnname">View PDF</span> / download, <span class="btnname">Email</span> (send any time later), <span class="btnname">Payment</span>, open the <span class="btnname">Project</span>.</li>
    <li><strong>Format</strong>: <em>Cumulative</em> (one line for the solar system with a GST summary, default for B2C) or <em>Item-wise</em> (default for B2B). Change it on the invoice page.</li>
    <li><strong>Payment mode</strong> card: <span class="btnname">Change</span> cash / loan (allowed until material is dispatched). For a loan, see <a href="<?= site_url('admin/manual/payments') ?>">bank loan disbursements</a>.</li>
    <li><span class="btnname">Mark as Cancelled</span> with a reason, for a wrong or withdrawn invoice. Its accounting entry is reversed.</li>
    <li>Admins (permission "Edit saved entries" / "Delete entries"): <span class="btnname">Edit</span> to correct a saved invoice, <span class="btnname">Delete</span> to remove it with its payments and project. Payments have a pencil (edit) and bin (delete) in the Payments table.</li>
</ul>
<h4>Invoice formats</h4>
<p>On the invoice page choose the <strong>PDF format</strong> (it can be changed at any time, also after dispatch):</p>
<ul>
    <li><strong>Cumulative</strong>: one line for the whole solar system, with a GST summary (usual for homes).</li>
    <li><strong>Item-wise</strong>: every item with qty, rate and GST (usual for businesses).</li>
    <li><strong>EPC composite supply</strong>: the solar EPC works-contract invoice. One line with SAC 995461 (write the full scope in the description: supply, installation, testing, commissioning, net metering and what is included), GST 12% split CGST 6% + SGST 6%. Receipts dated <em>on or before</em> the invoice date are shown as <em>Less: Advance</em> with their GST worked back (amount ÷ 1.12), giving the <strong>Net balance payable</strong>. <em>Equipment details</em> for subsidy and net metering list the panels and inverter dispatched to the project: brand, model, HSN, quantity × watt and serial numbers (the ones typed at the DCR stage, else those from the dispatch / installation).</li>
</ul>
<p class="small text-muted">For the EPC format: fill <em>Brand</em> and <em>Model</em> on the items (<span class="path">Inventory → Items</span>), the serial numbers on the dispatch, and the bank details, SAC, nature of supply and legal note in <span class="path">Administration → Settings → Invoice</span>.</p>
<p class="small text-muted">Agreed a price including GST? In the line, type it in <strong>Amount incl. GST</strong> and the rate is worked out (price ÷ (1 + GST%)). Taking the GST % off the total gives the wrong rate.</p>
<h4>GST e-invoice (IRN) for B2B invoices</h4>
<p>Invoices to customers with a GSTIN must be registered on the government e-invoice portal (<code>einvoice1.gst.gov.in</code>), which gives an <strong>IRN</strong> and a <strong>QR code</strong> to print on the invoice. The ERP makes the upload file for you.</p>
<ol class="steps">
    <li>Once: in <span class="path">Settings → Company</span> fill the GSTIN, address, <strong>City</strong>, <strong>PIN code</strong> and State. The customer needs GSTIN, address, city, state and PIN code; every item needs its HSN / SAC code.</li>
    <li>Open <span class="path">Sales → GST e-Invoice</span>. B2B invoices waiting for an IRN are listed: <span class="badge text-bg-primary">Ready</span>, or <span class="badge text-bg-danger">Fix first</span> with exactly what to correct (missing PIN, wrong GST type for the state, HSN missing…).</li>
    <li>Tick the ready invoices → <span class="btnname">Download JSON for upload</span> (or <span class="btnname">Download JSON</span> on one invoice's page). The file is in the portal's official format (schema 1.1).</li>
    <li>On the portal: log in → <span class="path">e-Invoice → Bulk Upload</span> → choose the file → <span class="btnname">Upload</span>. The portal shows the IRN, Ack No. and Ack Date for each invoice.</li>
    <li>Open the invoice here → <span class="btnname">Enter IRN from portal</span>: paste the IRN, Ack No., Ack Date and the <em>signed QR code</em> text → <span class="btnname">Save e-invoice details</span>. The invoice PDF now shows the IRN, Ack No. and the QR code.</li>
</ol>
<ul class="small">
    <li>B2C invoices (no customer GSTIN) and cancelled invoices do not need an e-invoice and are not listed.</li>
    <li>An IRN can be cancelled on the portal only within 24 hours. After that, correct the invoice with a credit / debit note, not by editing it. If you did cancel the IRN on the portal, use <span class="btnname">Remove IRN</span> on the invoice, correct it and upload again.</li>
    <li>E-invoicing is compulsory once the company's yearly turnover crosses the limit set by GST (currently ₹5 crore). The option can be switched off for companies that do not need it.</li>
</ul>
<h4 id="ewaybill">E-way bill for the goods</h4>
<p>When the goods on an invoice (panels, inverter, structure, cables) are worth more than <strong>₹50,000</strong> with tax, they need an <strong>e-way bill</strong> before they move. Installation and other services (SAC 99…) do not count. Some states allow a higher limit for movement within the state; check your state's limit. The <strong>E-way bill</strong> box on the invoice page shows <span class="badge text-bg-warning">Needed</span> or <span class="badge text-bg-light border">Not needed</span>.</p>
<ol class="steps">
    <li>Click <span class="btnname">Transport &amp; e-way bill no.</span> and fill: <em>Mode</em> (road, rail, air, ship), <em>Vehicle no.</em> (filled from the project's dispatch when there is one), <em>Distance</em> (leave 0 and the portal works it out from the PIN codes), and the transporter's ID if a transporter carries the goods. For rail / air / ship add the RR / airway bill / bill of lading no. and date. Tick <em>Deliver to the project site</em> when the goods go to the site, not the billing address (Bill to – Ship to). <span class="btnname">Save transport details</span>.</li>
    <li>Make the e-way bill one of three ways:
        <ul>
            <li><strong>Customer with GSTIN and e-invoice:</strong> download the e-invoice JSON as usual. It now carries the transport too, so the e-invoice portal gives the IRN <strong>and</strong> the e-way bill in one upload.</li>
            <li><strong>Any invoice</strong> (also customers without GSTIN, shown as URP): <span class="btnname">E-way bill JSON</span> → on <code>ewaybillgst.gov.in</code>: <span class="path">e-Waybill → Generate Bulk</span> → choose the file → <span class="btnname">Upload &amp; Generate</span>.</li>
            <li>Or open <em>Details to type in on the portal</em>: Part A and Part B, ready to type into <span class="path">e-Waybill → Generate New</span>.</li>
        </ul></li>
    <li>Vehicle not known yet? Leave the mode empty: Part A is made now, and the vehicle is added on the portal (<em>Update Part-B</em>) before the goods move.</li>
    <li>Enter the 12-digit <strong>e-way bill no.</strong>, the date and <em>valid up to</em> from the portal → <span class="btnname">Save e-way bill no.</span>. It prints on the invoice PDF with the vehicle no., to carry with the goods.</li>
</ol>
<p class="small text-muted">First time: upload one invoice and check it on the portal before you upload many. If the portal reports a field, tell us the message and we correct the file. An e-way bill can be cancelled on the portal within 24 hours; then use <span class="btnname">Remove</span> here.</p>

<h4>Invoice list</h4>
<p><span class="path">Sales → Invoices</span> shows for each invoice: amount (with <strong>Total</strong> receivable under it when the customer pays meter charges), <strong>Meter charges</strong> ("–" when the company pays), <strong>Paid</strong>, <strong>Due</strong>, status, <strong>EB Payment</strong> (Yes when "EB charges paid" is ticked on the project) and <strong>EB Submission</strong> (Yes when set on the project's EB / Net Meter card). "—" means the invoice has no project. Totals of amount, paid and due are at the bottom.</p>
<h4>Statuses</h4>
<p><?= status_badge('unpaid') ?> no payment yet · <?= status_badge('partial') ?> part paid · <?= status_badge('paid') ?> fully paid · <?= status_badge('cancelled') ?></p>
<p class="small text-muted">GST: same state as your company = CGST + SGST; other state = IGST. Make sure the customer's state is correct before invoicing.</p>
