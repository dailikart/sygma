<p>The 3D roof designer shows the customer exactly what will go on their roof: the panel layout, the shadows from the water tank, staircase room, parapet and trees through the year, and how many units the system will really make. A quotation can then be made from the design in one click.</p>
<h4>Make a design</h4>
<ol class="steps">
    <li>Open the lead and click <span class="btnname">Design roof in 3D</span>, or <span class="path">Sales → 3D Roof Designs</span> → <span class="btnname">New design</span>.</li>
    <li><strong>Location</strong>: type the latitude and longitude, or stand on the roof with your phone and tap <i class="bi bi-geo-alt"></i>. The location sets the sun path and the solar data (kWh per kW per year).</li>
    <li><strong>Roof</strong>: enter width × depth and click <i class="bi bi-square"></i> (rectangle) or <i class="bi bi-bounding-box-circles"></i> (L-shape), or click <span class="btnname">Draw outline</span> and click each roof corner (click the first corner again, or <span class="btnname">Finish</span>). While drawing, <span class="btnname">Undo corner</span> takes back the last corner and <span class="btnname">Start again</span> clears them. Zoom with the mouse wheel or the + / − buttons on the plan; drag an empty spot to move the plan and photo; <i class="bi bi-house"></i> zooms back to the roof. Drag a corner to move it; click an edge length to type the exact metres. Use <i class="bi bi-arrow-counterclockwise"></i> <i class="bi bi-arrow-clockwise"></i> (1° per click) if the building is not square to north. Set the building height and the parapet wall height.</li>
    <li><strong>On the roof</strong>: add the <em>water tank</em>, <em>staircase room</em> and nearby <em>trees / poles</em> (trees are measured from the ground). Drag them to the right place on the plan and type their size and height.</li>
    <li><strong>Panels</strong>: pick the panel (items with a wattage in their name, e.g. "545W", appear here), orientation, tilt, facing and structure height. The roof is filled automatically, keeping the edge setback and a gap around obstacles. <em>Auto row gap</em> keeps rows from shading each other from 9 AM to 3 PM on the shortest day. Click any panel to remove it (click again to bring it back); <span class="btnname">Re-fill roof</span> starts again.</li>
    <li><strong>System size kW</strong>: type the size the customer is taking (e.g. 3 or 5.5; from a lead it is filled with the lead's required kW). Sygma places only the panels needed: <em>size × 1000 ÷ panel watt</em>, rounded to the nearest panel. With 620 W panels: 3 kW → 4.84 → 5 panels (3.10 kW), 3.6 kW → 6, 5 kW → 8, 5.5 kW → 9. Leave it empty to fill the whole roof. <em>Watt / panel</em> is always the rating of one panel (545, 620, 630…), never the system size.</li>
    <li><strong>Moving panels</strong>: free spots on the roof show as dashed boxes. Click a panel to take it away and click a free spot to put one there. With a system size the panels go on the sunniest spots first (away from the shadows of the tank, staircase room and trees).</li>
    <li><strong>Units per day / month</strong> under the results = generation per year ÷ 365 and ÷ 12. With a location set it uses real solar data (PVGIS) for that place; without it, the <em>units per kW per day</em> from Settings → Quotation (e.g. 5 units/kW/day → a 5 kW system ≈ 25 units a day ≈ 9,125 a year).</li>
    <li>Open <span class="btnname">3D view</span>: turn and zoom with the mouse or fingers. Choose a month and move the time slider (or <span class="btnname">Play day</span>) to see the shadows move.</li>
    <li>Click <span class="btnname">Run shading analysis</span>. The whole year is checked hour by hour; <em>Shading colours</em> shows each panel from green (no loss) to red (heavy loss).</li>
    <li><span class="btnname">Save</span>. The design gets a number like <code>RD/2026-27/0001</code> and a 3D picture.</li>
</ol>
<h4>Draw over a photo of the roof</h4>
<p>A photo taken from above makes tracing exact: a drone photo, a photo from a taller building next door, or a scan of the building plan.</p>
<ol class="steps">
    <li>In <strong>Photos</strong> click <span class="btnname">Upload photo</span>. It appears under the plan.</li>
    <li>Click <span class="btnname">Set scale</span>, click two points on the photo whose real distance you know (e.g. the two ends of the parapet) and type the metres. The photo now has the right size.</li>
    <li>Use <em>Turn photo</em> until north is up (the red N), and <span class="btnname">Move photo</span> to slide it if needed. <em>See-through</em> fades it.</li>
    <li>Click <span class="btnname">Draw outline</span> and click the roof corners on the photo; move the tank and staircase room onto their places in the photo.</li>
</ol>
<p>The photo is saved with the design and also shows in the 3D view (on the roof and the ground around it).</p>
<h4>Site photos</h4>
<p>In <strong>Photos → Add photos</strong> attach any number of photos for the team: roof, tank, staircase, EB meter, the view south. On a phone this opens the camera. If a photo has a GPS position and the design has no location yet, you are asked whether to use it.</p>
<h4>Google map, satellite and roof detection</h4>
<p>With a Google Maps key in <span class="path">Settings → Google Maps (3D roof design)</span>:</p>
<ul>
    <li><span class="btnname">Street</span> tab: Google Street View of the site inside the designer, turned from the nearest road towards the house; drag to look around, click the arrows to walk. Needs the Google Maps key (no extra API to switch on: it is part of Maps JavaScript API) and Google charges each time the tab loads a view, so it loads only when you open it. If Google has no Street View within 150 m, it says so.</li>
    <li><i class="bi bi-person-walking"></i> <strong>Street View</strong> button: opens Google Street View at the site in a new tab (free, no key) to see which way the house faces, the road, the EB pole and tall neighbours. Then set <strong>Front</strong> in the 3D view.</li>
    <li><i class="bi bi-map"></i> <strong>Find on map</strong>: search the address, drag the map until the red cross is on the roof, <span class="btnname">Use this spot</span>. The location is set and the satellite photo appears under the plan at the right scale, north up.</li>
    <li><span class="btnname">Satellite</span>: show the satellite photo for the site location. It is shown live from Google and is not saved in the design or the 3D picture (Google's terms). In 3D, the photo is laid under the house and the drawn compound wall, gate and shrubs are hidden, so you see the real neighbours and road.</li>
    <li><span class="btnname">Detect roof</span>: Google Solar finds the building and gives the roof outline (approximate, as a box around the roof parts), whether it is flat or sloped, and Google's own estimate of panels and kWh. Only the house under the site spot is taken; a neighbour's roof that Google joins to it is left out. Google gives the roof roughly: drag the corners onto the real walls, turn it 1° at a time with the rotate buttons, or click <span class="btnname">Draw outline</span> and click the house's corners. Not every building in India is covered yet; if it is not, trace it over the satellite photo.</li>
    <li><span class="btnname">Best angle</span> (under Facing, flat roofs): the best facing and tilt for the site's latitude from the sun's path over the year, with one click to use it. In India this is south, tilted about as much as the latitude (around 10–13° in Tamil Nadu, 20–28° in the north). When that is steep it also offers 15°: a little less sunlight, but less wind on the structure and closer rows, so often more panels fit. The kWh figure (PVGIS, with local weather) updates after you choose.</li>
</ul>
<h5>Getting the Google key (once, by the administrator)</h5>
<ol class="steps">
    <li>Open <code>console.cloud.google.com</code>, create a project (e.g. "Sygma Solar Suite") and add a <strong>billing account</strong>. Google gives a free monthly allowance for each API; set a budget alert under Billing.</li>
    <li><span class="path">APIs &amp; Services → Library</span>: enable <strong>Maps JavaScript API</strong>, <strong>Places API (New)</strong>, <strong>Maps Static API</strong>, <strong>Solar API</strong> and <strong>Geocoding API</strong>.</li>
    <li><span class="path">APIs &amp; Services → Credentials → Create credentials → API key</span>. Edit the key: <em>Application restrictions → Websites</em>: add your ERP address, e.g. <code>https://sygma.instivision.com/*</code>. <em>API restrictions</em>: the five APIs above.</li>
    <li>Paste the key in <span class="path">Administration → Settings → Google Maps (3D roof design)</span> and save. (On the demo site, where Settings is view-only, put <code>google.mapsKey = 'your-key'</code> in the server's <code>.env</code> instead. With several companies it is used only by the demo company; every other company uses the key in its own Settings.)</li>
</ol>
<h4>The results</h4>
<ul>
    <li><strong>System size</strong> = panels × watt.</li>
    <li><strong>Generation / year</strong> = size × kWh per kW for this location, tilt and facing × (1 − shading loss). The kWh per kW comes from PVGIS (European Commission solar data, free, worldwide). If PVGIS cannot be reached, the <em>units per kW per day</em> from <span class="path">Settings → Quotation</span> is used and the screen says so.</li>
    <li><strong>Sun path</strong> (3D view, under the picture): orange line = the sun on 21 June, yellow = 21 March / September, blue = 21 December; the big dot is the sun at the chosen month and time. Untick <em>Sun path</em> to hide it. Below it, <em>Facing</em> compares how much sunlight the panels get in a year facing South, East, West… at your tilt (best = 100%).</li>
    <li><strong>Shading loss</strong> counts the shadows of everything you added. It assumes about 80% of the year's sunlight is direct; cloudy-day (diffuse) light is not blocked.</li>
</ul>
<h4 id="on-photo">Panels on a real photo of the house (On photo)</h4>
<ol class="steps">
    <li>Draw the roof outline and place the panels first (the outline must match the real house: length of the walls and the number of floors / height).</li>
    <li>Open the <span class="btnname">On photo</span> tab. <span class="btnname">Take / upload photo</span>: on the phone it opens the camera. Stand on the road a little to the side of the house so one whole wall is in view, from the ground to the top of the parapet. Earlier site photos show as small pictures; click one to use it.</li>
    <li>Choose the wall you can see (North wall, East wall…), click <span class="btnname">Mark the wall</span> and click its 4 corners in this order: 1 bottom-left, 2 bottom-right, 3 top-right, 4 top-left, as you see them standing in front of the wall. The top is the top of the parapet. If a corner is hidden behind a compound wall, car or tree, click where it would be.</li>
    <li>The panels and structure appear on the photo, seen from where the photo was taken. The real parapet, tank, staircase room and trees from the design hide the panels behind them. Drag the corner dots to fine-tune (<i class="bi bi-pin-angle"></i> shows or hides them); move <strong>Lens</strong> if the panels look too big or too small.</li>
    <li><span class="btnname">Download picture</span> saves the photo with the panels, to send on WhatsApp or add to the quotation. Save the design to keep the marked wall.</li>
    <li>Things standing in front of the roof in the photo that are not in the design (a car-porch roof, a neighbour's building) do not hide the panels; take the photo from a place where the roof is clear.</li>
</ol>
<h4>Full-house view: show the customer the complete system</h4>
<ol class="steps">
    <li><strong>Real look</strong>: plain walls instead of the drawn doors, windows, balcony and garden, with the satellite photo on the roof and the ground. Under the 3D view, each wall of the outline is listed by the way it faces; click <span class="btnname">Take / upload</span> (on the phone it opens the camera) and the photo goes on that wall. Stand back and take the whole wall straight on, from the ground to the top of the parapet; the photo fills the wall and anything beyond it is cut off. × takes it off. The photos are also kept in Site photos.</li>
    <li><strong>Front</strong>: choose which way the main door and front of the house face (the road side), e.g. <em>North</em>. <em>Auto</em> puts the front on the sunny side. The inverter and boxes move to another wall if they would be on the front.</li>
    <li>In the <strong>3D view</strong>, <em>House &amp; equipment</em> (on by default) shows the whole house: doors and windows, the <strong>DCDB, inverter, ACDB, net meter and main board</strong> on the back wall, the <strong>DC cable</strong> in conduit from the panels over the parapet and down the wall (orange), the <strong>AC cables</strong> (black), the <strong>three earthing pits</strong> (DC, AC, lightning) with their strips (green), the <strong>lightning arrester</strong> on the staircase room with its copper down conductor, and the <strong>EB pole</strong> with the service wire. The front of the house (the side with the door) has a terracotta block, a balcony on each upper floor and a compound wall with a gate, so the customer sees a home like theirs. Set <strong>Floors</strong> in the Roof box (1 = ground only, 2 = G+1, 3 = G+2…): it sets the building height at 3.2 m a floor, which the shading uses too. You can still type the exact height.</li>
    <li><strong>Click any part</strong> to open its card: what it is, its size for this system (inverter kW and phase, cable size and route length, earthing, LA protection radius…) and why it matters.</li>
    <li><em>Power flow</em>: moving dots show the power at the chosen month and hour: panels → DCDB → inverter → ACDB → net meter → house, and to the grid (green) when solar is more than the house uses, or from the grid (orange) at night. Type the <em>House load</em> (kW) to show the customer how much they export. <span class="btnname">Play day</span> runs a whole day.</li>
    <li><span class="btnname">Wall</span> moves the equipment to the next wall; <em>Labels</em> and <em>LA zone</em> (the area the lightning arrester protects) can be switched on and off. These choices are saved with the design.</li>
    <li><span class="btnname">Present</span>: full screen, slowly turning, for showing on a laptop or TV. Press <kbd>Esc</kbd> or <em>Exit</em> to leave.</li>
</ol>
<p class="small text-muted">Cable lengths are measured along the routes drawn and are a guide for the bill of materials; check them at the survey.</p>
<h4>Quotation from the design</h4>
<ol class="steps">
    <li>Click <span class="btnname">Create quotation from design</span>.</li>
    <li>The quotation form opens with the kW, the kit for that size, and <em>units per kW per day</em> taken from the design's real generation, so the savings and payback match this roof.</li>
    <li>Fill the lines (<span class="btnname">Fill as B2C package</span> or <span class="btnname">Load items</span>) and save. The 3D picture is attached as the <em>Proposed layout</em> on the quotation PDF and the customer's link.</li>
</ol>
<h4>Good to know</h4>
<ul>
    <li>Who can design is set in <span class="path">Administration → Roles &amp; Access</span> (<em>3D roof designs: view / create</em>). Sales and surveyors have it by default.</li>
    <li>The designer works on a phone, so a surveyor can draw the roof on site.</li>
</ul>

<h4>Send the design to the customer (link with an end date)</h4>
<ol>
    <li>Save the design, then click <span class="btnname">Share link</span> at the top.</li>
    <li>Choose how long the link works (3 to 90 days, or no end date) and click <span class="btnname">Create link</span>.</li>
    <li><span class="btnname">Copy</span> the link or click <span class="btnname">Send on WhatsApp</span> (it opens WhatsApp with the lead's number and a ready message).</li>
</ol>
<p>The customer opens it on the phone without logging in: the 3D house with the panels, <em>Play day</em> with the sun and shadows, the system size and the expected units per day, month and year. They can look but not change anything. The box shows how many times the customer opened it, and the opening appears on the lead's timeline. After the end date the page says the link has expired, with your phone and WhatsApp buttons. <span class="btnname">Set new end date</span> keeps the same link working; <span class="btnname">Stop sharing now</span> ends it at once.</p>
