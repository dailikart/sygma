<p>A project is created automatically when an invoice is saved with <strong>Start the project</strong> ticked. Choose its type under the tick box:</p>
<ul>
    <li><strong>Automatic</strong> (default): B2B customers get a product sale, B2C customers an installation.</li>
    <li><strong>Installation</strong>: all the stages below, also for a B2B customer such as a school or factory.</li>
    <li><strong>Product sale / resale</strong>: only <em>Material Dispatch</em>. No survey, application, installation, EB or subsidy follow-up; the project completes when the material is dispatched.</li>
</ul>
<p>An open installation project can be changed with <span class="btnname">Make dispatch only</span> on the project page (managers). An installation project moves through these stages in order:</p>
<table class="table table-sm">
    <thead><tr><th>#</th><th>Stage</th><th>Who</th><th>Done when</th></tr></thead>
    <tr><td>1</td><td><a href="<?= site_url('admin/manual/survey') ?>">Site Survey &amp; Approval</a></td><td>Site Surveyor</td><td>Site approved</td></tr>
    <tr><td>2</td><td>Application Process</td><td>EB / Subsidy Liaison</td><td>Application no. and completion date entered (with the EB / net-meter option on)</td></tr>
    <tr><td>3</td><td><a href="<?= site_url('admin/manual/dispatch') ?>">Material Dispatch</a></td><td>Store</td><td>Material dispatched</td></tr>
    <tr><td>4</td><td><a href="<?= site_url('admin/manual/delivery') ?>">Delivery at Site</a></td><td>Delivery person</td><td>Delivered with photo</td></tr>
    <tr><td>5</td><td><a href="<?= site_url('admin/manual/installation') ?>">Installation</a></td><td>Installation team</td><td>Photos, agreement, serial nos. uploaded</td></tr>
    <tr><td>6</td><td><a href="<?= site_url('admin/manual/dcr') ?>">DCR &amp; Installation Submission</a></td><td>EB / Subsidy Liaison</td><td>Subsidy customers only</td></tr>
    <tr><td>7</td><td><a href="<?= site_url('admin/manual/eb') ?>">EB / Net Meter</a></td><td>EB / Subsidy Liaison</td><td>Commissioned (needs full payment)</td></tr>
    <tr><td>8</td><td><a href="<?= site_url('admin/manual/subsidy') ?>">Subsidy</a></td><td>EB / Subsidy Liaison</td><td>Subsidy customers only</td></tr>
</table>
<h4>Application Process</h4>
<p>After the site is approved, apply on the PM Surya Ghar national portal or the TNPDCL / EB portal. Record the portal, the application number, the date applied and the date the process was completed (feasibility / approval received); upload the acknowledgement and approval letter. Completing it starts the dispatch, fills the application number in the EB / Net Meter stage and ticks its first step.</p>
<h4>Work completion certificate (bank loan)</h4>
<ul>
    <li>After installation, <span class="btnname">Completion certificate</span> appears on the project page (highlighted for bank-loan invoices).</li>
    <li>It is filled from the customer, the dispatched panels and inverter with their serial numbers, and the installation stage. Correct anything, choose <strong>Portrait</strong> or <strong>Landscape</strong>, then <span class="btnname">Save &amp; print</span>. It prints with your logo, seal and signature; the saved details are kept for the next print.</li>
</ul>
<h4>Project page</h4>
<ul>
    <li>One card per stage. The current stage is open for editing; finished stages show who completed them and when.</li>
    <li><strong>Assign</strong>: an admin can choose the person for a stage. "Anyone in role" means everyone with that role sees it in My Tasks.</li>
    <li>Each completed stage notifies the next team (bell + My Tasks), and the customer gets a message at key points (dispatched, delivered, commissioned) if email / WhatsApp is set up.</li>
    <li><span class="btnname">Put on hold</span> / <span class="btnname">Resume</span>: pause a project (e.g. customer not ready). <span class="btnname">Open in Maps</span> opens the site address.</li>
</ul>
<h4>Customer status page</h4>
<p>Every project has a private link the customer can open on their phone to follow the work. See <a href="<?= site_url('admin/manual/status-page') ?>">Customer status page</a>.</p>
<h4>Finding projects</h4>
<p><span class="path">Projects</span> lists all projects with filters by stage and status. The dashboard's <strong>Active projects by stage</strong> boxes open the list for that stage. <span class="path">Reports → Project Status</span> shows days in each stage.</p>
