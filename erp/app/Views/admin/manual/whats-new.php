<p>The latest additions to Sygma Solar Suite, newest first. Each item links to its chapter for the full steps.</p>

<h4><i class="bi bi-layout-text-window"></i> Quotation PDF templates 1, 2 and 3</h4>
<ul>
    <li>Choose the quotation design in Settings: <strong>Template 1</strong> (standard), <strong>Template 2</strong> (techno-commercial proposal) or <strong>Template 3</strong> (modern proposal with DCR / non-DCR options, savings, payment milestones and QR code). <strong>View sample</strong> shows each one with dummy data before you pick. Any quotation can still be printed with another template. <a href="<?= site_url('admin/manual/quotations#templates') ?>">Details</a></li>
</ul>
<h4><i class="bi bi-trash"></i> Proforma delete; S.No on payment lists</h4>
<ul>
    <li>An admin can <strong>Delete</strong> a proforma that is not yet invoiced (its advance receipts go with it). Payments and Payments Due show an <strong>S.No</strong> column.</li>
</ul>
<h4><i class="bi bi-arrow-counterclockwise"></i> Undo a customer conversion; payment method on the customer</h4>
<ul>
    <li>Converted a lead by mistake? Customer page → <strong>Back to lead</strong> (only while nothing is billed). Cash / bank loan can now be set on the customer too. <a href="<?= site_url('admin/manual/customers') ?>">Customers</a>.</li>
</ul>
<h4><i class="bi bi-list"></i> Menu in working order</h4>
<ul>
    <li><strong>Marketing</strong>: Lead Follow-up Report, Leads, 3D Roof Designs, Quick Quote, Quotations, Chat Inbox, Lead Messages to Send.</li>
    <li><strong>Sales</strong>: Customers, Proforma Invoices, Invoices, GST e-Invoice, Payments, Payments Due, Sales Team Progress.</li>
    <li><strong>Map &amp; Routes</strong> now sits below Dispatch.</li>
</ul>
<h4><i class="bi bi-file-earmark-ruled"></i> Proforma invoice with advance</h4>
<ul>
    <li>Besides the direct invoice: make a <strong>proforma invoice</strong> (from the quotation or customer), record the <strong>advance</strong> on it, and <strong>Convert to invoice</strong> on delivery. The advance moves to the invoice as paid. <a href="<?= site_url('admin/manual/invoices') ?>">Invoices</a>.</li>
</ul>
<h4><i class="bi bi-cash-coin"></i> Payment method on the lead</h4>
<ul>
    <li>Note on the lead whether the customer pays by <strong>cash or bank loan</strong> (Payment → Save). It moves to the customer and fills the invoice's payment mode. <a href="<?= site_url('admin/manual/leads') ?>">Leads</a>.</li>
    <li>Lead Follow-up Report shows how many open leads are cash and how many bank loan (total and per person); the Leads list can be filtered by it.</li>
</ul>
<h4><i class="bi bi-folder2-open"></i> Customer documents on the lead page</h4>
<ul>
    <li>Upload the customer's documents (Aadhaar, EB bill, property tax …) <strong>on the lead</strong>, before the order, for the subsidy application. They move to the customer when the lead is converted. <a href="<?= site_url('admin/manual/leads') ?>#lead-documents">Leads</a>.</li>
    <li>The lead page also lists the lead's <strong>quotations</strong> (status, sent / opened, PDF).</li>
    <li>The Leads and Customers lists show the <strong>last entered first</strong>.</li>
</ul>
<h4><i class="bi bi-pencil"></i> Accounts: edit vouchers and heads</h4>
<ul>
    <li><strong>Edit</strong> an existing income, expense or supplier payment (pencil on the list): same voucher no., the ledgers, Day Book and Tally are updated by themselves. Manual Journal / Contra vouchers are edited from the Day Book.</li>
    <li>Income / expense <strong>heads</strong>: a button on the Income and Expenses pages opens them for add / edit; renaming a head renames its ledger. The <strong>Ledgers</strong> page has a pencil on every ledger. <a href="<?= site_url('admin/manual/accounts') ?>">Accounts</a>.</li>
</ul>
<h4><i class="bi bi-pencil-square"></i> 3D design: draw your own obstacles</h4>
<ul>
    <li><strong>Draw obstacle</strong> in the designer: click the corners of any shape on the roof (L-shaped water heater, AC units, tank on a stand, slab, duct, dish), pick what it is and its height. It shows in 3D with its shadow and the panels keep clear of it. Drag the corners to reshape it.</li>
    <li><strong>Keep-free area</strong>: draw a walkway or a spot that must stay empty; no panels go there. <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>
<h4><i class="bi bi-truck"></i> E-way bill</h4>
<ul>
    <li>An <strong>E-way bill</strong> box on the invoice page tells you when the goods need one (over ₹50,000; installation services are left out). Enter the vehicle (filled from the dispatch), distance and transporter once.</li>
    <li>For customers with GSTIN, the <strong>e-invoice JSON now carries the e-way bill</strong>: one upload gives the IRN and the e-way bill. For any invoice there is an <strong>E-way bill JSON</strong> for the e-way bill portal (bulk upload), or the Part A / Part B details to type in.</li>
    <li>Goods going to the project site: <strong>Bill to – Ship to</strong> with the site address. The <strong>e-way bill no.</strong> and validity print on the invoice PDF. <a href="<?= site_url('admin/manual/invoices') ?>#ewaybill">Invoices</a>.</li>
</ul>
<h4><i class="bi bi-badge-3d"></i> 3D design: tour, sun study, wiring and sizes</h4>
<ul>
    <li>New buttons in the 3D view, also on the customer's link: <strong>Tour</strong> (each part, one by one, with its card), numbered <strong>Labels</strong>, <strong>Sun</strong> study for any date (sunrise, sunset, panels in full sun now, hours with no shade), <strong>Wiring</strong> (cables in colour, house see-through), <strong>Joints</strong> (MC4, glands, bends, clamps with counts), <strong>Sizes</strong> (array, leg heights in m and ft), <strong>Person</strong> for scale, <strong>Hide</strong> tank / room / trees, <strong>Top</strong> view, <strong>Reset</strong>, a turning compass, <strong>Measure</strong> and <strong>Picture</strong> (save the view as a PNG with the labels).</li>
    <li>A summary line on top: roof, facing, kW, panels, inverter, cable metres and units a month.</li>
    <li><strong>Walk-under structure</strong> in one click (2.4 m), with the usable space under the panels shown. <a href="<?= site_url('admin/manual/roof-design') ?>#3d-tools">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-whatsapp"></i> Lead message series</h4>
<ul>
    <li><strong>Lead Messages to Send</strong> (<span class="path">Marketing</span>): WhatsApp messages for every new lead on day 0, 1, 3 and 7 (welcome + subsidy, rising bills, what customers save, easy payment). Ready texts you can change, with a picture if you like; staff send each one in one tap. Switch it on in <em>Set up the messages</em>. <a href="<?= site_url('admin/manual/leads') ?>#lead-messages">Leads</a>.</li>
</ul>
<h4><i class="bi bi-bar-chart"></i> Lead follow-up report, Quick Quote templates</h4>
<ul>
    <li><strong>Lead Follow-up Report</strong> (<span class="path">Marketing</span>): for the sales head, per salesperson: open leads, never followed up, overdue, follow-ups done, time to the first call, won, lost and win %, plus the list of leads that need attention. <a href="<?= site_url('admin/manual/leads') ?>">Leads</a>.</li>
    <li><strong>Quick Quote templates</strong>: save your usual options (system, panel, inverter, wiring …) once; next time pick the template and type only the customer and the units / kW. <a href="<?= site_url('admin/manual/quick-quote') ?>">Quick Quote</a>.</li>
    <li><strong>Back to all stages</strong> on a dispatch-only project undoes <em>Make dispatch only</em>.</li>
    <li><strong>Dispatch on advance</strong> (<span class="path">Settings → More → Material dispatch</span>): dispatch material after an advance (e.g. 50%) instead of the full invoice amount.</li>
    <li><strong>Project stage staff</strong> (<span class="path">Settings → More</span>): the usual person for each stage; new projects assign them by themselves, so each person finds their stage in My Tasks. <a href="<?= site_url('admin/manual/projects') ?>">Projects</a>.</li>
    <li><strong>Stage photos in one go</strong>: each stage lists its photos / documents one per row (e.g. panel photo, net-meter agreement, serial no. photo); choose the files on each row and click <span class="btnname">Upload selected files</span> once.</li>
    <li>On the <strong>customer page</strong> the documents moved to the bottom (projects, invoices, timeline and payments first).</li>
    <li><strong>Customer documents</strong> (Aadhaar, EB bill, property tax …) are now only in the project's <em>Application (PM Surya Ghar)</em> stage, and none is mandatory: the PCR step no longer waits for them.</li>
</ul>
<h4><i class="bi bi-pin-map"></i> Today's visits: choose, navigate, visited by itself</h4>
<ul>
    <li>Field staff see the tasks assigned to them (site surveys, deliveries, installations, AMC visits, complaints, lead follow-ups) under <strong>My tasks</strong> and tap <span class="btnname">Go today</span> only on the ones they will do today. Only those go into the route and the <span class="btnname">Navigate (best route)</span> button (Google Maps, free).</li>
    <li>Staying near a chosen client's site marks the visit <strong>visited</strong> by itself (by GPS); no check-in tap needed.</li>
    <li><strong>My Team</strong> shows, per person, visits chosen / visited / not yet, and the petrol allowance for the day's GPS km.</li>
    <li>No separate check-in step: while the day is tracked, visits are marked by GPS and stops at saved places (store, supplier, EB office) are named by themselves. <span class="btnname">Mark visited</span> appears only when the day is not tracked. Check-ins moved to <em>My Team → Visit log</em>.</li>
    <li>Travel allowance rates (rate per km, each person's own rate) are now set in <em>Settings → More → Travel allowance</em>; the Travel allowance page is just for approving and paying.</li>
    <li>Field staff menus show only what they use: My Day, Today's Visits and Travel allowance. Sygma Field app updated to version 1.1: staff download it again from the same link.</li>
</ul>
<h4><i class="bi bi-android2"></i> Sygma Field app and the team travel dashboard</h4>
<ul>
    <li><strong>Sygma Field</strong> Android app for field staff, installed from your own site (<em>My Team → Field app for staff</em>), no Play Store: log in once, <span class="btnname">Start my day</span>, <span class="btnname">End my day</span>. Records the route with the screen off. More: <a href="<?= site_url('admin/manual/map-routes') ?>#field-app">Map &amp; routes</a>.</li>
    <li><strong>My Team</strong> travel dashboard: all routes on one map and, per person, Office → A → B … with km, driving time and time spent at each place; updates every minute. A <em>Field staff travel today</em> box on the Dashboard.</li>
</ul>

<h4><i class="bi bi-signpost-split"></i> Automatic travel tracking for field staff</h4>
<ul>
    <li><strong>Check-in</strong> tab → <span class="btnname">Start my day</span> once at the office; the route is recorded by itself. Staying 10 minutes or more in one place makes a stop (A → B → C …), each named from your sites, places, check-ins or the area name.</li>
    <li><strong>Travel Report</strong>: map of the route, km of each leg with the place names and times, time at each stop, total km. <strong>My Team</strong> for managers: who is on route now and km so far.</li>
    <li>The travel allowance uses the km actually driven on tracked days.</li>
    <li>Phone tabs are now just <strong>Home</strong>, <strong>My Team</strong> (managers) / <strong>My Tasks</strong>, <strong>Check-in</strong> and <strong>Menu</strong>; Travel allowance and the rest are in the Menu. More: <a href="<?= site_url('admin/manual/map-routes') ?>#tracking">Map &amp; routes</a>.</li>
</ul>

<h4><i class="bi bi-phone-vibrate"></i> Phone notifications and an app-style phone view</h4>
<ul>
    <li><strong>Phone notifications</strong>, free: new leads, WhatsApp messages and tasks arrive on the phone even when the app is closed. Turn them on from the strip at the bottom or the bell <i class="bi bi-bell"></i> page (<span class="btnname">Turn on for this device</span>, <span class="btnname">Send a test</span>). Android pop-ups while the app is open work again. More: <a href="<?= site_url('admin/manual/getting-started') ?>">Getting started</a>.</li>
    <li><strong>Phone view</strong>: coloured app bar, lists as easy-to-tap cards, <strong>Filters</strong> button, round <strong>+</strong> button to add. Computers and tablets look the same as before.</li>
    <li>Logging in again after being away no longer shows a page of code like <code>{"latest":0,"new":[]}</code>; it opens the dashboard.</li>
</ul>

<h4><i class="bi bi-house-up"></i> Sloped roofs and a clean 3D model</h4>
<ul>
    <li><strong>Roof type</strong> in the Roof box: Flat, One slope, Gable (2 slopes) or Hip (slopes on all sides), with the slope in degrees. The 3D shows the real roof shape, the ridge and hip lines, and the panels lying flat on the roof face. <strong>Panels on</strong> chooses the face (best for the sun by default); the tilt and facing follow that face, and the generation is worked out for it.</li>
    <li><span class="btnname">Detect roof</span> sets the roof type and slope from Google Solar (one sloped part = one slope, two = gable, more = hip).</li>
    <li>3D: <strong>Plain model</strong> (new default) shows a clean grey building like a design tool; choose <em>House with doors &amp; windows</em> for the earlier look. More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-zoom-in"></i> Zoom and move the roof plan; undo while drawing</h4>
<ul>
    <li>3D: <strong>Front</strong> (next to House &amp; equipment) sets which way the main door and the front of the house face, e.g. North for a north-facing house. Auto puts the front on the sun side as before.</li>
    <li>The plan opens zoomed to the roof. Zoom with the mouse wheel or the <strong>+ / −</strong> buttons, <i class="bi bi-house"></i> back to the roof, <i class="bi bi-arrows-fullscreen"></i> the whole satellite photo. Drag an empty spot to move the plan with the photo.</li>
    <li><span class="btnname">Draw outline</span> zooms to the house and shows <span class="btnname">Undo corner</span>, <span class="btnname">Start again</span>, <span class="btnname">Finish</span> and <span class="btnname">Cancel</span> (Backspace also takes back the last corner). More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-brightness-high"></i> Best angle for the panels; better Detect roof</h4>
<ul>
    <li><span class="btnname">Best angle</span> (under Facing): the best facing and tilt for the site's location from the sun's path over the year, how much the current angle gives, and a lower-tilt choice when the best tilt is steep (less wind, closer rows). One click applies it. Sloped roofs keep the roof's own angle.</li>
    <li><span class="btnname">Detect roof</span> keeps only the house under the site spot (a neighbour's roof joined by Google is left out) and turns the outline to the angle of the building. The rotate buttons now turn the outline 1° at a time for fine matching. More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-globe-asia-australia"></i> 3D on the real satellite photo shows only the real surroundings</h4>
<ul>
    <li>When the satellite or site photo is under the house in 3D, the made-up compound wall, gate and shrubs are left out, so the real neighbours and road are not covered. Without the photo the full house with garden shows as before. More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-shop"></i> Office, store and suppliers on the Map</h4>
<ul>
    <li>Saved places show on the Map in teal (<em>Places</em> layer). Places without a location are in the Map's <em>Without a location</em> list to pin. A place of type <em>Office</em> is used as the start of the day route when Settings has no office. More: <a href="<?= site_url('admin/manual/map-routes') ?>#places">Map &amp; routes</a>.</li>
</ul>

<h4><i class="bi bi-arrow-counterclockwise"></i> Undo a check-in made by mistake</h4>
<ul>
    <li><span class="btnname">Undo</span> next to <strong>Checked in</strong> on Day Route and on the Check-ins list. Staff: own check-ins, same day. Manager: any, until the travel allowance for that day is approved. More: <a href="<?= site_url('admin/manual/map-routes') ?>#undo-checkin">Map &amp; routes</a>.</li>
</ul>

<h4><i class="bi bi-house-heart"></i> 3D house now looks like a real South Indian home</h4>
<ul>
    <li>Cream walls with a terracotta front block, a balcony with a black railing on each upper floor, a black water tank, flowering shrubs and a compound wall with brick gate pillars, lamps and a slatted gate. Choose <strong>Floors</strong> (Ground, G+1, G+2…) in the Roof box. More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-geo-alt"></i> Check in at surveys, installations, the store and suppliers; app tabs on the phone</h4>
<ul>
    <li>Site survey, delivery and installation assigned to a person are on their <strong>Day Route</strong> with <span class="btnname">Check in</span>; the project's stage card has it too.</li>
    <li><span class="path">Map &amp; Routes → Places</span>: save your store, suppliers, EB office. Staff tap <strong>Check in at another place</strong>; trips count in the travel allowance.</li>
    <li>On the phone, tabs at the bottom (Home, Day Route, Check-ins, Tasks, Travel, Menu), like an app. More: <a href="<?= site_url('admin/manual/map-routes') ?>#field-work">Map &amp; routes</a>.</li>
</ul>

<h4><i class="bi bi-fuel-pump"></i> Travel (petrol) allowance from GPS check-ins</h4>
<ul>
    <li><span class="path">Map &amp; Routes → Travel allowance</span>: each person's km per week or month, worked out from their check-ins (office → visits → office), × their rate per km.</li>
    <li>Day-by-day route with the km between stops and a Google Maps link, so you can check it.</li>
    <li>Approve (km can be corrected), mark paid, Excel export. Own rate per person (bike / car). Staff see their own. More: <a href="<?= site_url('admin/manual/map-routes') ?>#travel">Map, day route, GPS check-in &amp; travel allowance</a>.</li>
</ul>

<h4><i class="bi bi-facebook"></i> Connect Facebook in one click, bigger plans, free trial</h4>
<ul>
    <li><span class="btnname">Connect Facebook</span> in <span class="path">Settings → Meta (Facebook / Instagram) leads</span>: log in with Facebook, choose your Page, and Lead Ads leads come into Sygma by themselves. No tokens to copy. More: <a href="<?= site_url('admin/manual/administration') ?>">Users, roles &amp; settings</a>.</li>
    <li><strong>Basic plan</strong> now includes Facebook / Instagram, Google Ads and website form leads, and allows <strong>10 users</strong>.</li>
    <li><strong>Business plan</strong>: <strong>25 users</strong> and GST e-invoice (IRN). <strong>Pro</strong>: unlimited users.</li>
    <li><strong>14-day free trial</strong> for new companies, with a banner showing the days left.</li>
</ul>

<h4><i class="bi bi-globe"></i> Leads from your website form</h4>
<ul>
    <li>Your website's enquiry form can send each lead straight into Sygma (webhook with an API key). Every field is free text; new fields are kept in the notes. Set it up in <span class="path">Settings → Lead integrations → Website form leads</span>. More: <a href="<?= site_url('admin/manual/leads') ?>">Leads</a>.</li>
</ul>

<h4><i class="bi bi-house"></i> 3D roof design: customer link, moving panels, real-looking house and a moving sun</h4>
<ul>
    <li><span class="btnname">Share link</span> on a design: a link for the customer with an end date (3–90 days); they see the 3D house and Play day on the phone, view only. You see how often they opened it. More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
    <li>Move panels: click a panel to take it away, click a dashed free spot to put one there.</li>
    <li><strong>System size kW</strong> in the designer: type 3, 5.5… and only the needed panels are placed (size × 1000 ÷ panel watt, rounded: 3 kW with 620 W = 5 panels). Results also show units per day and per month.</li>
    <li>The 3D house now has painted walls, window frames with sunshades, a plinth with entrance steps, a front path, shrubs and a grass lawn.</li>
    <li>The sun is drawn in the sky on its path and moves when you drag the time or press <span class="btnname">Play day</span>; the sky turns orange at sunrise and sunset and the shadows move with it. More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-layers"></i> Plans, B2C-only companies</h4>
<ul>
    <li><span class="path">Administration → Your Plan</span> (online version): your plan, users used and what each plan includes. Features not in your plan show with a <i class="bi bi-lock-fill"></i> lock in the menu.</li>
    <li>Companies that sell only to home owners can have B2B switched off: the B2B choices disappear from leads, customers, quotations and invoices.</li>
</ul>

<h4><i class="bi bi-cash-coin"></i> B2B sales without a project, Payment stage, serials at DCR, lead assignment</h4>
<ul>
    <li><strong>B2B sale = invoice only</strong>: pick the items, type your price, choose the store; the stock goes out with the invoice and no project is made. More: <a href="<?= site_url('admin/manual/projects') ?>">Projects</a>.</li>
    <li><strong>Application (PM Surya Ghar)</strong> after the survey is now status only: Applied / Completed.</li>
    <li>New <strong>Payment / Loan Sanction</strong> stage: dispatch and installation start only after the full payment (cash) or the loan sanction.</li>
    <li>At <strong>DCR &amp; Installation Submission</strong> staff type the panel and inverter serial numbers; they print on the tax invoice. More: <a href="<?= site_url('admin/manual/dcr') ?>">DCR</a>.</li>
    <li>The customer status link shows <strong>whom to call</strong> for the current stage (name and phone).</li>
    <li>Leads can be assigned to any user with lead access, one by one or many at once; <span class="btnname">My leads</span> and filters by assigned / added by. More: <a href="<?= site_url('admin/manual/leads') ?>">Leads</a>.</li>
</ul>

<h4><i class="bi bi-award"></i> B2B product sales, application stage, serial numbers on invoices, completion certificate</h4>
<ul>
    <li>B2B (resale) projects have only <strong>Material Dispatch</strong>: no survey, installation, EB or subsidy follow-up. Choose the project type on the invoice; <span class="btnname">Make dispatch only</span> changes an open project.</li>
    <li>B2C installations have a new <strong>Application Process</strong> stage after the site survey.</li>
    <li>Serial numbers can be added or corrected on a dispatch at any time, also after delivery, and print on the tax invoice.</li>
    <li><strong>Work completion certificate</strong> for bank-loan customers, portrait or landscape. More: <a href="<?= site_url('admin/manual/projects') ?>">Projects</a>.</li>
</ul>

<h4><i class="bi bi-house-gear"></i> 3D full-house view with equipment and power flow</h4>
<ul>
    <li>The 3D roof designer now shows the whole house: inverter, DCDB, ACDB, net meter, cable routes, three earthing pits, lightning arrester and the EB connection.</li>
    <li>Click any part for its card (size for this system, cable length, why it matters); moving dots show the power flowing to the house and the grid at any hour; <span class="btnname">Present</span> for full-screen customer demos. More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-geo-alt"></i> Map, day route, GPS check-in, Messenger and Instagram chats</h4>
<ul>
    <li><span class="path">Map &amp; Routes → Map</span>: leads, projects, AMC visits and complaints on a map; each person sees their own, managers see the whole team.</li>
    <li><span class="path">Map &amp; Routes → Day Route</span>: the day's visits in a short driving order, numbered, with Google Maps navigation.</li>
    <li><strong>Check in</strong> at the site with the phone's GPS; managers see who was at the site and who was away. More: <a href="<?= site_url('admin/manual/map-routes') ?>">Map &amp; routes</a>.</li>
    <li>Facebook Page and Instagram messages now come into the <span class="path">Chat Inbox</span> with WhatsApp; new chats become leads and get the auto-replies. More: <a href="<?= site_url('admin/manual/whatsapp-inbox') ?>">Chat inbox</a>.</li>
</ul>

<h4><i class="bi bi-fire"></i> Hot-lead alerts, customer timeline and lead sources</h4>
<ul>
    <li><strong>Hot-lead alert</strong>: when a customer opens the quotation link or the project status page, the salesperson gets a 🔥 pop-up at once (and a desktop notification if allowed). A good moment to call.</li>
    <li><strong>Customer timeline</strong> on every lead and customer page: enquiry, follow-ups, WhatsApp chats, messages sent, quotations sent and opened, invoices, payments, project stages and complaints, in one list. More: <a href="<?= site_url('admin/manual/leads') ?>">Leads</a>.</li>
    <li><span class="path">Reports → Lead Sources &amp; Ads</span>: leads, quoted, won and sales by source (Facebook, Google, WhatsApp, referral…) or by ad / campaign. More: <a href="<?= site_url('admin/manual/reports') ?>">Reports</a>.</li>
    <li>3D designer: <strong>Sun path</strong> lines for 21 June, 21 March / September and 21 December, and a comparison of the panel facing (South, East, West…). More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-whatsapp"></i> WhatsApp inbox, auto-replies and leads from WhatsApp ads</h4>
<ul>
    <li>Connect your own WhatsApp number (Meta Cloud API) in <span class="path">Settings → WhatsApp Cloud API (Meta)</span>.</li>
    <li>Every chat appears in <span class="path">Marketing → Chat Inbox</span>; new chats become leads, also from click-to-WhatsApp ads; welcome menu, option answers, bill-photo thanks and away message are sent automatically. More: <a href="<?= site_url('admin/manual/whatsapp-inbox') ?>">WhatsApp inbox</a>.</li>
</ul>

<h4><i class="bi bi-bell"></i> Payment reminders</h4>
<ul>
    <li>Customers get a WhatsApp and email reminder about an invoice balance before and after its due date (default 3 days before, on the day, 3 and 7 days after).</li>
    <li><span class="path">Sales → Payments Due</span>: balances due this week and overdue, total to collect, <em>Remind</em> now. More: <a href="<?= site_url('admin/manual/payments') ?>">Payments</a>.</li>
</ul>

<h4><i class="bi bi-receipt"></i> EPC composite-supply invoice and price incl. GST</h4>
<ul>
    <li>New invoice PDF format <strong>EPC composite supply</strong>: SAC 995461 line, 12% (CGST 6% + SGST 6%), advances received deducted with their GST, net balance payable, and equipment details (brand, model, HSN, serial numbers) for subsidy and net metering.</li>
    <li>The invoice format can be changed on the invoice page at any time. Items have new <em>Brand</em> and <em>Model</em> fields; bank details and the legal note are in <span class="path">Settings → Invoice</span>.</li>
    <li>In any quotation or invoice line, type the <strong>Amount incl. GST</strong> and the rate is worked out for you. More: <a href="<?= site_url('admin/manual/invoices') ?>">Invoices</a>.</li>
</ul>

<h4><i class="bi bi-person-vcard"></i> Payroll</h4>
<ul>
    <li><span class="path">Payroll → Employees</span>: monthly or daily-wage staff with salary parts, PF / ESI / PT / TDS, bank and statutory details.</li>
    <li><span class="path">Payroll → Attendance</span>: one sheet per month; click to mark absent, half day, leave, week off, holiday; overtime hours.</li>
    <li><span class="path">Payroll → Salary Runs</span>: salaries calculated from the attendance, incentives and deductions, approve, bank transfer sheet, mark paid. Payslip PDFs by email; staff see their own under <em>My payslips</em>.</li>
    <li>Salary advances recovered from salaries; everything posted in Accounts and Tally. More: <a href="<?= site_url('admin/manual/payroll') ?>">Payroll</a>.</li>
</ul>

<h4><i class="bi bi-boxes"></i> Quick Quote: stock items, versions and the agreement</h4>
<ul>
    <li><strong>Items fetched automatically.</strong> The quick quote now fills the quotation with your real Inventory items: panels, inverter, structure, DCDB, ACDB, cables, earthing, lightning arrestor and so on, with the right quantity, HSN and GST rate. The live summary lists each item and its stock. The invoice made from the quotation then dispatches the right stock. Link items in <span class="path">Quick Quote Prices → Items</span> (or on each panel / inverter price row); anything not linked is matched by its name, or added as a typed line.</li>
    <li><strong>Versions.</strong> <em>Revise</em> saves the changed quotation as a new version (<code>QT/2026-27/0003-R1</code>, <code>-R2</code> …) and keeps the old one. The list shows only the latest version (tick <em>Show earlier versions</em> to see all); every version lists the others on its page. Older versions cannot be changed, accepted or converted, and Sales Team Progress counts each quotation once.</li>
    <li><strong>Agreement.</strong> <em>Agreement</em> on a quotation makes the consumer–vendor agreement for PM Surya Ghar: name, address, EB number, system size, panel and inverter makes and the total come from the quotation; type the father's / husband's name, Aadhaar and date, adjust the payment stages for this customer, and print it (optionally leaving the top half of page 1 blank for stamp paper). Edit the standard text in <span class="path">Quick Quote Prices → Terms &amp; agreement</span>.</li>
</ul>

<h4><i class="bi bi-lightning-charge"></i> Quick Quote: the full proposal in one click</h4>
<p>Step-by-step guide: <a href="<?= site_url('admin/manual/quick-quote') ?>">Quick Quote</a>.</p>
<ul>
    <li><span class="path">Marketing → Quick Quote</span> (or <em>Quick Quote</em> on a lead / customer): type the customer, then either the bi-monthly units from the EB bill or the kW size, and tap the building type, system type (On-Grid DCR / NDCR, Hybrid, Micro inverter), panel technology, wattage, brand and inverter. The price, subsidy, net cost and payback show live on the right.</li>
    <li><strong>Generate Quotation</strong> makes a 4-page PDF: cover letter, bill of materials with makes, total with blended GST and PM Surya Ghar + state subsidy, "how your system works", savings, payback year and break-even chart, and terms with payment stages, warranty and bank details.</li>
    <li>It is saved as a normal quotation (two GST lines: supply at 5% and installation at 18%), so WhatsApp, email, the customer link and <em>Convert to invoice</em> work as before. <em>Revise</em> reopens it with the same choices.</li>
    <li>Admins set the prices once in <span class="path">Administration → Quick Quote Prices</span>: margin %, panel ₹/W per brand (DCR / NDCR), inverter prices by size and phase, common costs, packages, brand names, payment stages, warranty, bank details, subsidy slabs and EB tariff slabs.</li>
    <li><span class="path">Sales → Sales Team Progress</span>: quotes made, sent, won and value won by each salesperson.</li>
</ul>

<h4><i class="bi bi-qr-code"></i> GST e-invoice upload file</h4>
<ul>
    <li><span class="path">Sales → GST e-Invoice</span> lists B2B invoices waiting for an IRN and checks every field the portal checks, telling you exactly what to fix.</li>
    <li>One click makes the JSON file to upload on <code>einvoice1.gst.gov.in</code> (e-Invoice → Bulk Upload), for one invoice or many.</li>
    <li>Enter the IRN, Ack No. and signed QR code the portal gives back: they print on the invoice PDF with the QR code.</li>
    <li>New company fields <em>City</em> and <em>PIN code</em> in <span class="path">Settings → Company</span>. More: <a href="<?= site_url('admin/manual/invoices') ?>">Invoices</a>.</li>
</ul>

<h4><i class="bi bi-diagram-3"></i> Stock lots: which PO and purchase bill each item came from</h4>
<ul>
    <li>Every purchase is kept as a <strong>lot</strong> with its purchase no., supplier invoice no., PO no., supplier, date and rate. Dispatches use the <strong>oldest stock first</strong> (FIFO).</li>
    <li><span class="path">Inventory → Stock Balance → Lots</span>: for any item, see each lot and which dispatch / project / customer it went to.</li>
    <li>A dispatch shows <em>Taken from</em> (the bill and PO of the material sent); a purchase shows <em>Where this stock went</em>.</li>
    <li>New <span class="path">Stock Balance → Stock ageing</span> report: stock still in store by age, to spot slow-moving material.</li>
    <li>Stock value, Profit &amp; Loss closing stock and Project Profit now use the real rate of the purchase bill.</li>
    <li>More: <a href="<?= site_url('admin/manual/inventory') ?>">Inventory</a>, <a href="<?= site_url('admin/manual/dispatch') ?>">Dispatch</a>, <a href="<?= site_url('admin/manual/purchase') ?>">Purchase</a>.</li>
</ul>

<h4><i class="bi bi-badge-3d"></i> 3D roof design</h4>
<ul>
    <li>Draw the roof (or trace it over a drone / satellite photo), add the water tank, staircase room and trees, and the panels are laid out automatically.</li>
    <li>See the shadows move through the day and year in 3D, get the shading loss and the real yearly generation, and make the quotation from the design in one click (the 3D picture goes on the quotation PDF).</li>
    <li>Site photos can be attached to the design. With a Google Maps key: find the house on the map, satellite photo under the plan and automatic roof detection.</li>
    <li>More: <a href="<?= site_url('admin/manual/roof-design') ?>">3D roof design</a>.</li>
</ul>

<h4><i class="bi bi-trash"></i> Delete leads and quotations</h4>
<ul>
    <li>Wrong or duplicate leads and quotations can be deleted, for roles given the new permissions <em>Leads: delete</em> and <em>Quotations: delete</em> in <span class="path">Administration → Roles &amp; Access</span>.</li>
    <li>A lead already converted to a customer, or a quotation already converted to an invoice, cannot be deleted.</li>
    <li>More: <a href="<?= site_url('admin/manual/leads') ?>">Leads</a>, <a href="<?= site_url('admin/manual/quotations') ?>">Quotations</a>.</li>
</ul>

<h4><i class="bi bi-toggles"></i> Modules &amp; options per company</h4>
<ul>
    <li>Each company can have only the modules it needs (for example no AMC, or no subsidy). Switched-off modules disappear from the menu, dashboard and Roles &amp; Access; their data is kept.</li>
    <li>Set by the software provider in <span class="path">Administration → Modules &amp; Options</span>. More: <a href="<?= site_url('admin/manual/administration') ?>">Users, roles &amp; settings</a>.</li>
</ul>

<h4><i class="bi bi-palette"></i> New name and logo</h4>
<p>The software is now <strong>Sygma Solar Suite</strong>, with the new logo on the login page, menu and browser tab. Your own company logo for documents is still set in <span class="path">Settings → Appearance</span>.</p>

<h4>After an update</h4>
<p>When a new version is installed, a yellow banner asks to run <span class="path">Administration → Database Updates</span>. Take a backup first, then click <span class="btnname">Run database updates</span>. New features that need the database (such as stock lots) switch on after that.</p>
