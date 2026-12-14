<p>A <strong>B2B sale needs no project</strong>: pick the items one by one on the invoice (structure, inverter, earthing…), type your own price on each line, choose the store and keep <strong>Start the installation project / take the items out of the store</strong> ticked. Saving the invoice takes the items out of that store and completes the sale – no project, no stages. Cancelling or deleting the invoice puts the items back.</p>
<p>For a B2C customer (or a B2B installation such as a school or factory, with <strong>Installation project</strong> chosen) saving the invoice starts the project. An open installation project can still be changed with <span class="btnname">Make dispatch only</span> on the project page (managers). Changed by mistake? <span class="btnname">Back to all stages</span> brings the survey, application, installation, EB and subsidy stages back; stages already done stay done. An installation project moves through these stages in order:</p>
<table class="table table-sm">
    <thead><tr><th>#</th><th>Stage</th><th>Who</th><th>Done when</th></tr></thead>
    <tr><td>1</td><td><a href="<?= site_url('admin/manual/survey') ?>">Site Survey &amp; Approval</a></td><td>Site Surveyor</td><td>Site approved</td></tr>
    <tr><td>2</td><td>Application (PM Surya Ghar)</td><td>EB / Subsidy Liaison</td><td>Status set to <strong>Completed</strong></td></tr>
    <tr><td>3</td><td>Payment / Loan Sanction</td><td>Accounts</td><td>Full amount received (cash) or the bank loan sanctioned</td></tr>
    <tr><td>4</td><td><a href="<?= site_url('admin/manual/dispatch') ?>">Material Dispatch</a></td><td>Store</td><td>Material dispatched</td></tr>
    <tr><td>5</td><td><a href="<?= site_url('admin/manual/delivery') ?>">Delivery at Site</a></td><td>Delivery person</td><td>Delivered with photo</td></tr>
    <tr><td>6</td><td><a href="<?= site_url('admin/manual/installation') ?>">Installation</a></td><td>Installation team</td><td>Photos, agreement, serial nos. uploaded</td></tr>
    <tr><td>7</td><td><a href="<?= site_url('admin/manual/dcr') ?>">DCR &amp; Installation Submission</a></td><td>EB / Subsidy Liaison</td><td>Panel and inverter serial numbers typed; subsidy customers only</td></tr>
    <tr><td>8</td><td><a href="<?= site_url('admin/manual/eb') ?>">EB / Net Meter</a></td><td>EB / Subsidy Liaison</td><td>Commissioned (needs full payment)</td></tr>
    <tr><td>9</td><td><a href="<?= site_url('admin/manual/subsidy') ?>">Subsidy</a></td><td>EB / Subsidy Liaison</td><td>Subsidy customers only</td></tr>
</table>
<h4>Application (PM Surya Ghar)</h4>
<p>Required after the site survey. Only the status is needed: <strong>Applied</strong> when you apply on the PM Surya Ghar portal, <strong>Completed</strong> when it is approved (the dates fill in by themselves). The application number and the acknowledgement / approval upload are optional. <span class="btnname">Application completed – next stage</span> moves the project to Payment and puts the application number in the EB / Net Meter stage.</p>
<h4>Payment / Loan Sanction</h4>
<p>Delivery and installation start only when the money is secured – also for subsidy customers, who get the subsidy later.</p>
<ul>
    <li><strong>Cash</strong>: record the payments on the invoice. When the full amount is received the stage closes by itself and the dispatch starts. An invoice already fully paid skips the stage. Dispatch on an advance instead? In <span class="path">Settings → More → Material dispatch</span> choose <em>An advance is received</em> and the % (e.g. 50): the stage then closes as soon as that advance is recorded. The EB / net meter stage still needs the full payment.</li>
    <li><strong>Bank loan</strong> (e.g. Bajaj Finance): set the payment mode to loan on the invoice, then enter the sanction no., <strong>sanction date</strong> and amount and click <span class="btnname">Loan sanctioned – start dispatch</span>.</li>
</ul>
<h4>Work completion certificate (bank loan)</h4>
<ul>
    <li>After installation, <span class="btnname">Completion certificate</span> appears on the project page (highlighted for bank-loan invoices).</li>
    <li>It is filled from the customer, the dispatched panels and inverter with their serial numbers, and the installation stage. Correct anything, choose <strong>Portrait</strong> or <strong>Landscape</strong>, then <span class="btnname">Save &amp; print</span>. It prints with your logo, seal and signature; the saved details are kept for the next print.</li>
</ul>
<h4>Project page</h4>
<ul>
    <li>One card per stage. The current stage is open for editing; finished stages show who completed them and when.</li>
    <li><strong>Assign</strong>: an admin can choose the person for a stage. "Anyone in role" means everyone with that role sees it in My Tasks.</li>
    <li><strong>Same person every time?</strong> Set it once in <span class="path">Administration → Settings → More → Project stage staff</span> (e.g. survey = Suresh, EB / Net Meter = Kumar). Each new project gives every stage to its person: the stage appears in their <strong>My Tasks</strong> when it starts and they are notified. To change one project, use <em>Assign</em> on it as before.</li>
    <li>Each completed stage notifies the next team (bell + My Tasks), and the customer gets a message at key points (dispatched, delivered, commissioned) if email / WhatsApp is set up.</li>
    <li><span class="btnname">Put on hold</span> / <span class="btnname">Resume</span>: pause a project (e.g. customer not ready). <span class="btnname">Open in Maps</span> opens the site address.</li>
</ul>
<h4>Customer status page</h4>
<p>Every project has a private link the customer can open on their phone to follow the work. See <a href="<?= site_url('admin/manual/status-page') ?>">Customer status page</a>.</p>
<h4>Finding projects</h4>
<p><span class="path">Projects</span> lists all projects with filters by stage and status. The dashboard's <strong>Active projects by stage</strong> boxes open the list for that stage. <span class="path">Reports → Project Status</span> shows days in each stage.</p>
