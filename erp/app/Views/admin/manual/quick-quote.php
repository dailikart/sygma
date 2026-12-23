<p>Quick Quote makes a complete solar proposal in about a minute: the right system size from the EB bill, the price with GST, the PM Surya Ghar (and state) subsidy, the saving on the bill and the payback, as a 4-page PDF the customer can read on WhatsApp. The prices come from <span class="path">Administration → Quick Quote Prices</span>, set once by the administrator.</p>

<h4>Make a quick quote</h4>
<ol class="steps">
    <li>Open <span class="path">Marketing → Quick Quote</span>. Or, on a lead, click <span class="btnname">Quick Quote for this lead</span>; on a customer, click <span class="btnname">Quick Quote</span>. The customer's details are then filled in for you.</li>
    <li><strong>Customer Details</strong>: pick an <em>Existing customer</em> or a <em>Lead</em> from the lists, or type a new enquiry: name, phone, address / area, city, PIN code, EB consumer number, email and state (the state decides CGST + SGST or IGST).</li>
    <li><strong>System Size</strong>:
        <ul>
            <li><em>From EB Bill</em>: type the <strong>bi-monthly units</strong> from the EB bill. If the customer only knows the bill amount, type the <strong>bi-monthly bill amount (₹)</strong> instead; the units are worked out from the EB tariff slabs. The system is sized to cover those units.</li>
            <li><em>Enter kW Size</em>: type the size the customer asked for, e.g. 3 kW. Panels are rounded up, so the system is never smaller than this.</li>
        </ul></li>
    <li><strong>Building Type</strong>: <em>Low-Rise / Ground</em> (ground-mount GI) or <em>High-Rise / Flat</em> (elevated GI structure). For high-rise, type the <em>floors above ground</em>: extra cable is added for each floor.</li>
    <li><strong>Wiring</strong>: choose the DC cable and AC copper cable sizes.</li>
    <li><strong>System Type</strong>: <em>On-Grid DCR</em> (made-in-India panels, subsidy eligible), <em>On-Grid NDCR</em> (lower cost, no subsidy), <em>Hybrid</em> (with battery; type the battery kWh) or <em>Micro Inverter</em>. Keep <em>Apply PM Surya Ghar subsidy</em> ticked for residential DCR systems.</li>
    <li><strong>Panel Technology</strong>: Bifacial, TOPCon or HJT, then the panel wattage and brand. Only the brands priced for that technology and DCR / NDCR are listed.</li>
    <li><strong>Inverter Options</strong>: single or three phase, inverter capacity (<em>auto</em> picks the right size) and brand.</li>
    <li>Optional: <strong>Adjust price</strong> (minus for a discount, e.g. <code>-5000</code>; plus for extra work), if your role allows it, and an <strong>Extra note</strong> printed on the quotation.</li>
    <li>Watch the <strong>summary on the right</strong> (below the form on a phone). It updates as you tap: system size and panels, total price, subsidy, net cost to the customer, saving per bill and per year, payback in years, and the Inventory items the quotation will use with their stock.</li>
    <li>Click <span class="btnname">Generate Quotation</span>. The quotation is saved with its number (e.g. <code>QT/2026-27/0012</code>) and its page opens.</li>
</ol>

<h4>Templates: the same options every time</h4>
<ol class="steps">
    <li>Choose the options once (building type, wiring, system type, panel, inverter, adjust price, note). At the bottom, under <strong>Save these options as a template</strong>, type a name (e.g. <em>On-Grid DCR – Waaree 550W + Polycab</em>), tick <em>Share with the team</em> if everyone should use it, and click <span class="btnname">Save template</span>. Saving the same name again updates it.</li>
    <li>Next time, pick it in the <strong>Template</strong> box (after System Size). The options are filled and folded away: type only the customer (or pick the lead) and the units or kW, then <span class="btnname">Generate Quotation</span>. <span class="btnname">Change options</span> opens them for this quote.</li>
    <li>The last template you used is picked for you next time. <span class="btnname">Delete template</span> removes your own template (administrators can delete any).</li>
</ol>

<h4>What the customer gets (the PDF)</h4>
<ol class="steps">
    <li><strong>Cover letter</strong> with your logo and the customer's details.</li>
    <li><strong>Bill of materials</strong> with the makes (panel, inverter, structure, DCDB, ACDB, cables, earthing, lightning arrestor …) and the total with GST, the subsidy and the net cost.</li>
    <li><strong>How your system works</strong>, the yearly generation, the saving on the bill, the payback year and the break-even chart.</li>
    <li><strong>Terms</strong>: payment stages, project timeline, warranty and your bank details.</li>
</ol>

<h4>After generating</h4>
<ul>
    <li>It is a normal quotation: send it by <strong>WhatsApp</strong> or <strong>email</strong>, share the customer link, mark it accepted and <strong>Convert to invoice</strong>. The invoice dispatches the same Inventory items. More: <a href="<?= site_url('admin/manual/quotations') ?>">Quotations</a>.</li>
    <li>GST is split into two lines, supply and installation, at the rates set in <span class="path">Quick Quote Prices → Terms &amp; agreement → GST split</span>.</li>
    <li><span class="btnname">Revise</span> reopens the quick quote with the same choices. Saving makes a new version (<code>…-R1</code>, <code>-R2</code>) and keeps the old one. Only the latest version can be sent, accepted or converted.</li>
    <li><span class="btnname">Agreement</span> makes the PM Surya Ghar consumer–vendor agreement from the quotation: type the father's / husband's name, Aadhaar and date, adjust the payment stages if needed, and print (optionally leaving the top half of page 1 blank for stamp paper).</li>
    <li><span class="path">Sales → Sales Team Progress</span> shows each salesperson's quotes made, sent and won, and the value won.</li>
</ul>

<h4>Setting the prices (administrator, once)</h4>
<p><span class="path">Administration → Quick Quote Prices</span> has four tabs. Save after changing; new quick quotes use the new prices (quotations already made keep theirs).</p>
<ul>
    <li><strong>Prices</strong>: margin %, peak sun hours and efficiency (units per kW per day), default system and technology, panel price in ₹ per watt for each brand (DCR / NDCR, GST included), inverter prices by size and phase (on-grid and hybrid), common costs (structure, cables, earthing, installation, transport, extra cable per floor …), extra components added to every quote, fixed-price packages and brand names. Tick <em>Only admins can change the price (Adjust)</em> if sales staff should not give discounts.</li>
    <li><strong>Items</strong>: link each part to its Inventory item (HSN, GST rate and stock come from there). Anything not linked is matched by its name, or added as a typed line.</li>
    <li><strong>Terms &amp; agreement</strong>: payment stages (must add up to 100%), agreement text, project timeline, warranty, bank details printed on the quotation and the GST split.</li>
    <li><strong>Savings &amp; subsidy</strong>: central and state subsidy slabs, EB tariff slabs (used for the saving and for units from a bill amount) and the payback chart settings (tariff increase and panel output loss per year).</li>
</ul>

<h4>Common questions</h4>
<ul>
    <li><strong>Subsidy shows ₹0</strong>: the system is NDCR, or <em>Apply subsidy</em> is not ticked, or no subsidy slabs are set.</li>
    <li><strong>A brand is missing</strong>: it has no price for that technology and DCR / NDCR in <em>Prices</em>.</li>
    <li><strong>An item shows "typed line" instead of a stock item</strong>: link it in <em>Quick Quote Prices → Items</em>, otherwise it cannot be dispatched from stock.</li>
    <li><strong>No Quick Quote menu</strong>: your role needs the <em>Quotations – manage</em> permission; prices need <em>Settings – manage</em>.</li>
</ul>
