<p>A lead is an enquiry from a possible customer. Record every call so nothing is forgotten.</p>
<h4>Add a lead</h4>
<ol class="steps">
    <li><span class="path">Marketing → Leads</span> → <span class="btnname">New Lead</span>.</li>
    <li>Enter name, phone, city, source (walk-in, referral, Facebook…), <strong>B2B or B2C</strong>, kW needed and the <strong>next follow-up date</strong>.</li>
    <li>If the phone number is already in the system, a warning shows the existing lead or customer, so you do not enter it twice.</li>
    <li>Click <span class="btnname">Save</span>.</li>
</ol>
<h4>Leads from IndiaMART, Facebook / Instagram, Google Ads and your website</h4>
<p>Once set up in Settings (see <a href="<?= site_url('admin/manual/administration') ?>">Users, roles &amp; settings</a>), enquiries from <strong>IndiaMART</strong>, <strong>Facebook / Instagram Lead Ads</strong> and <strong>Google Ads lead forms</strong> and <strong>your own website form</strong> arrive in Leads by themselves, with the source set, a follow-up for today and the person's answers in the notes. They all follow the rules below.</p>
<p><strong>Facebook / Instagram</strong>: in <span class="path">Settings → Meta (Facebook / Instagram) leads</span> click <span class="btnname">Connect Facebook</span>, log in and choose your Page. Facebook, Instagram, Google Ads and website leads are in every plan, Basic included; IndiaMART is in Business and Pro.</p>
<p><strong>Website form</strong>: in <span class="path">Settings → Lead integrations → Website form leads</span> switch on <em>Import leads from our website form</em> and Save. Give your website developer the <em>Webhook URL</em>, the header name <code>X-Api-Key</code> and the <em>API key</em> shown there. Every field is free text, so any answer is accepted: name, phone, email, city, EB bill ("3000", "3,000 – 5,000", "above 10k"), install timeline, OTP verified, UTM fields and the page address. New fields the website adds later are kept in the lead's notes. The EB bill amount (or the middle of a range) fills <em>Monthly bill</em>; UTM campaign fills <em>Campaign</em>; the source is <em>Website</em>.</p>
<h4>IndiaMART enquiries come in by themselves</h4>
<p>When IndiaMART import is set up (<span class="path">Administration → Settings → IndiaMART leads</span>), every IndiaMART enquiry becomes a lead with source <strong>IndiaMART</strong>, today's follow-up date, the product and message in the notes, and kW read from the message (e.g. "5 kW"). Enquiries with a company name are B2B. The marketing team gets a notification.</p>
<ul class="small">
    <li>The same enquiry is never imported twice.</li>
    <li>If the phone number already belongs to an open lead, the new enquiry is added to that lead's follow-ups instead of creating a duplicate.</li>
    <li>Filter the list with <strong>Source → IndiaMART</strong>.</li>
</ul>
<h4>Assign leads to a salesperson</h4>
<ul>
    <li>Leads can be assigned to <strong>anyone whose role has "Leads: view"</strong> in <span class="path">Administration → Roles &amp; Permissions</span> – give the role that access and its users appear in the list. Admins have it already.</li>
    <li>One lead: <strong>Assigned</strong> on the lead page → choose → <span class="btnname">Assign</span>. Many at once: tick them in the list, choose the person above the list → <span class="btnname">Assign</span>. The person gets a notification.</li>
    <li>Each salesperson clicks <span class="btnname">My leads</span> or <span class="btnname">My follow-ups due</span> to see only their own. The list also filters by <strong>Assigned to</strong> (or Not assigned) and <strong>Added by</strong>, so the person who enters the leads can see what they added.</li>
</ul>
<h4>Follow-ups</h4>
<ol class="steps">
    <li>Open the lead and add a follow-up after every call: what was discussed, the new status (Contacted, Follow-up, Interested…) and the next date.</li>
    <li>The dashboard card <strong>Follow-ups due</strong> lists today's and overdue calls. Click it to see the list.</li>
</ol>
<h4>Lead Follow-up Report (sales head)</h4>
<p><span class="path">Marketing → Lead Follow-up Report</span> (or <span class="btnname">Follow-up report</span> on the Leads page) shows how your team handles the leads you assigned. Pick the dates at the top (this month by default).</p>
<ul>
    <li><strong>Totals</strong>: open leads (and how many are not assigned), leads never followed up, follow-ups overdue and due today, follow-ups done, leads won and lost.</li>
    <li><strong>By person</strong>: for each salesperson, open leads, <em>never followed</em>, <em>overdue</em>, new leads in the period, follow-ups written, <em>first call in</em> (average time from a new lead to its first follow-up), won, lost, win % and the last follow-up. Click a number to open those leads.</li>
    <li><strong>Needs attention</strong>: every open lead that was never followed up or whose follow-up date has passed, with the person and the reason. Choose a person to see only theirs.</li>
</ul>

<h4 id="lead-messages">Lead message series (WhatsApp messages for new leads)</h4>
<p>A few WhatsApp messages every new lead gets over the first days: a welcome with the subsidy, why bills keep rising, what customers save, easy payment and a free quote. Leads that hear from you again and again convert better.</p>
<ol>
    <li><span class="path">Marketing → Lead Messages to Send → Set up the messages</span>: four messages are ready (day 0, 1, 3 and 7). Edit the text, change the day, add your own (in Tamil too) and attach a picture such as your offer poster. <code>{name}</code> becomes the lead's first name, <code>{company}</code> your company name, <code>{phone}</code> your company phone, <code>{kw}</code> / <code>{bill}</code> the lead's kW and bill.</li>
    <li>Click <span class="btnname">Switch on</span>. Leads added from then on get the series; older leads are not messaged.</li>
    <li>Each day, open <span class="path">Marketing → Lead Messages to Send</span>. Salespeople see their own leads; the sales head sees everyone's (filter by person). Tap <span class="btnname">WhatsApp</span>: WhatsApp opens with the message typed in for that lead, press send. On the phone, <span class="btnname">With picture</span> sends the picture with the text (choose WhatsApp, then the customer). <span class="btnname">Skip</span> leaves a message out.</li>
    <li>Each lead gets one message at a time; the next one comes on its day. The lead page shows the series: sent (by whom), skipped, due and coming.</li>
    <li>If the lead says STOP, click <span class="btnname">Stop messages</span> on the lead page. A STOP sent to your connected WhatsApp Business number stops it by itself. Confirmed and lost leads leave the series.</li>
</ol>
<p class="small text-muted">This is free: messages go from your staff's own WhatsApp. Sending fully by itself, with nobody tapping, needs the WhatsApp Business API with Meta-approved marketing templates, which Meta charges for each message; it is not switched on.</p>

<h4>Send a quotation</h4>
<p>On the lead page click <span class="btnname">Create quotation for this lead</span>. See <a href="<?= site_url('admin/manual/quotations') ?>">Quotations</a>. Converting the quotation later creates the customer automatically.</p>
<h4>Payment method (cash or bank loan)</h4>
<p>On the lead page, <strong>Payment</strong>: choose <em>Cash / self-funded</em> or <em>Bank loan</em> (or <em>Not decided yet</em>) and click <span class="btnname">Save</span>. It can also be set in <span class="btnname">Edit</span>. When the lead becomes a customer it goes with it, and the invoice's <em>Payment mode</em> is filled in from it (you can still change it there).</p>
<p>To see how many are interested in each: <strong>Lead Follow-up Report</strong> has a <em>Cash / bank loan</em> box (open leads, with how many are not decided yet) and Cash and Bank columns for each person. Click a number to open those leads. The Leads list also has a <em>Cash or bank</em> filter.</p>
<h4>Quotations on the lead page</h4>
<p>The lead page lists every <strong>quotation</strong> made for the lead (number, date, kW, total, status, sent / opened by the customer) with a PDF link; <span class="btnname">New</span> makes another one.</p>
<h4 id="lead-documents">Customer documents at the lead stage</h4>
<p>After the quotation, collect the customer's documents (Aadhaar, EB bill, property tax receipt, bank passbook, photo …) for the subsidy application. On the lead page the <strong>Customer documents</strong> box (above the customer timeline) has a row per document: choose the file on each row and click <span class="btnname">Upload selected files</span>. <span class="btnname">Add other document</span> adds anything else (e.g. the sanction letter). Images and PDF only, up to 10 MB each.</p>
<p>When the subsidy is sanctioned and you convert the lead to a customer, the documents <strong>move to the customer by themselves</strong>; nothing has to be uploaded again for the PCR.</p>
<h4>Convert to customer</h4>
<ol class="steps">
    <li>When the customer confirms, open the lead → <span class="btnname">Convert</span>. Choose <strong>B2B</strong> (business, with GSTIN) or <strong>B2C</strong> (home owner).</li>
    <li>Check the customer details: address, state, GSTIN (B2B), EB service number.</li>
    <li>Next: <a href="<?= site_url('admin/manual/invoices') ?>">create the invoice</a>.</li>
</ol>
<p class="small text-muted">A lead you lose: set the status to <strong>Lost</strong>. It leaves the open list but stays in the history.</p>
<h4>Customer timeline and hot-lead alerts</h4>
<ul>
    <li>The lead page and the customer page show a <strong>Customer timeline</strong>: the enquiry and its source / ad, follow-ups, WhatsApp chats, messages sent, quotations (sent, opened), invoices, payments, project stages and complaints. Use the buttons to show one kind only.</li>
    <li>When the customer opens the quotation link or the project status page, the salesperson (the lead's assignee, else whoever created it) gets a 🔥 pop-up in the app straight away. Allow desktop notifications when asked to see them outside the browser tab too. The same alert is not repeated for 2 hours.</li>
</ul>
<h4>Delete a lead</h4>
<ul>
    <li>For a wrong or duplicate entry: open the lead → <span class="btnname">Delete</span> and confirm.</li>
    <li>Only roles with <em>Leads: delete</em> (<span class="path">Administration → Roles &amp; Access</span>) see the button.</li>
    <li>A lead already converted to a customer cannot be deleted (delete the customer instead, if really needed). The delete is recorded in the User Log.</li>
</ul>
