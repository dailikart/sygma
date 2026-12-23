<p>The 3D roof designer shows the customer exactly what will go on their roof: the panel layout, the shadows from the water tank, staircase room, parapet and trees through the year, and how many units the system will really make. A quotation can then be made from the design in one click.</p>
<h4>Make a design</h4>
<ol class="steps">
    <li>Open the lead and click <span class="btnname">Design roof in 3D</span>, or <span class="path">Marketing → 3D Roof Designs</span> → <span class="btnname">New design</span>.</li>
    <li><strong>Location</strong>: type the latitude and longitude, or stand on the roof with your phone and tap <i class="bi bi-geo-alt"></i>. The location sets the sun path and the solar data (kWh per kW per year).</li>
    <li><strong>Roof</strong>: enter width × depth and click <i class="bi bi-square"></i> (rectangle) or <i class="bi bi-bounding-box-circles"></i> (L-shape), or click <span class="btnname">Draw outline</span> and click each roof corner (click the first corner again, or <span class="btnname">Finish</span>). While drawing, <span class="btnname">Undo corner</span> takes back the last corner and <span class="btnname">Start again</span> clears them. Zoom with the mouse wheel or the + / − buttons on the plan; drag an empty spot to move the plan and photo; <i class="bi bi-house"></i> zooms back to the roof. Drag a corner to move it; click an edge length to type the exact metres. Use <i class="bi bi-arrow-counterclockwise"></i> <i class="bi bi-arrow-clockwise"></i> (1° per click) if the building is not square to north. Set the building height and the parapet wall height.</li>
    <li><strong>Roof type</strong>: <em>Flat</em> (RCC terrace, panels on a raised structure), <em>One slope</em> (sheet or lean-to roof: also choose which way it slopes down), <em>Gable</em> (two slopes meeting at a ridge; <span class="btnname">Ridge</span> turns it 90°) or <em>Hip</em> (slopes on all sides). Enter the <strong>Slope °</strong>. On a sloped roof the panels are clamped flat on one face: <strong>Panels on</strong> picks the face (default: the one facing the sun best); tilt, facing and structure height then follow the roof and are greyed out. The faces are shown dashed on the plan, the panel face shaded. Gable and hip need a simple outline without inside corners (4 sides is best); other outlines are shown with one slope.</li>
    <li><strong>On the roof</strong>: add the <em>water tank</em>, <em>staircase room</em> and nearby <em>trees / poles</em> (trees are measured from the ground). Drag them to the right place on the plan and type their size and height.</li>
    <li><strong>Draw obstacle</strong>: for anything of another shape (solar water heater, AC outdoor units, a tank on a stand, a raised slab, skylight / duct, dish antenna) click <span class="btnname">Draw obstacle</span> and click its corners on the plan, then the first corner again (or <span class="btnname">Finish</span> / Enter). In the list choose what it is and type its height; it casts its shadow in 3D and the panels keep clear of it. Click it to select: drag it to move and drag its purple corner dots to reshape it. Choose <em>Keep-free area (walkway)</em> for a path or a spot that must stay empty: it gets no panels and no shadow.</li>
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
<h4>Full-house view: show the customer the complete system</h4>
<ol class="steps">
    <li><strong>Plain model</strong> / <strong>House with doors &amp; windows</strong> (next to House &amp; equipment): the plain model is a clean grey building with the real roof shape, like a design tool; the house look adds doors, windows, balcony, garden and compound wall.</li>
    <li><strong>Front</strong>: choose which way the main door and front of the house face (the road side), e.g. <em>North</em>. <em>Auto</em> puts the front on the sunny side. The inverter and boxes move to another wall if they would be on the front.</li>
    <li>In the <strong>3D view</strong>, <em>House &amp; equipment</em> (on by default) shows the whole house: doors and windows, the <strong>DCDB, inverter, ACDB, net meter and main board</strong> on the back wall, the <strong>DC cable</strong> in conduit from the panels over the parapet and down the wall (orange), the <strong>AC cables</strong> (black), the <strong>three earthing pits</strong> (DC, AC, lightning) with their strips (green), the <strong>lightning arrester</strong> on the staircase room with its copper down conductor, and the <strong>EB pole</strong> with the service wire. The front of the house (the side with the door) has a terracotta block, a balcony on each upper floor and a compound wall with a gate, so the customer sees a home like theirs. Set <strong>Floors</strong> in the Roof box (1 = ground only, 2 = G+1, 3 = G+2…): it sets the building height at 3.2 m a floor, which the shading uses too. You can still type the exact height.</li>
    <li><strong>Click any part</strong> to open its card: what it is, its size for this system (inverter kW and phase, cable size and route length, earthing, LA protection radius…) and why it matters.</li>
    <li><em>Power flow</em>: moving dots show the power at the chosen month and hour: panels → DCDB → inverter → ACDB → net meter → house, and to the grid (green) when solar is more than the house uses, or from the grid (orange) at night. Type the <em>House load</em> (kW) to show the customer how much they export. <span class="btnname">Play day</span> runs a whole day.</li>
    <li><span class="btnname">Wall</span> moves the equipment to the next wall; <em>Labels</em> and <em>LA zone</em> (the area the lightning arrester protects) can be switched on and off. These choices are saved with the design.</li>
    <li><span class="btnname">Present</span>: full screen, slowly turning, for showing on a laptop or TV. Press <kbd>Esc</kbd> or <em>Exit</em> to leave.</li>
</ol>
<p class="small text-muted">Cable lengths are measured along the routes drawn and are a guide for the bill of materials; check them at the survey.</p>

<h4 id="3d-tools">3D tools (buttons on the right of the 3D view)</h4>
<p>The same buttons are on the customer's link, so they can explore the design on their phone. What you switch on is saved with the design and the link opens the same way.</p>
<ul>
    <li><span class="btnname">Tour</span>: flies the camera to each part in turn (panels, structure, lightning arrester, DCDB, inverter, ACDB, net meter, main board, EB supply, earth pits) and opens its card. Use the arrows to go back or forward, pause, or drag the view to stop it.</li>
    <li><span class="btnname">Labels</span>: numbered labels on every part with a line to it. Click once more for numbers only (with a list), once more to hide. Where labels would cover each other, the later one shows only its number; point at it to read the name.</li>
    <li><span class="btnname">Sun</span>: the sun study. Pick <strong>any date</strong> and the <strong>clock time (IST)</strong>, or <em>21 Jun noon</em>, <em>21 Dec noon</em>, <em>Now</em>. It shows sunrise, sunset, daylight hours, solar noon, where the sun stands, <strong>how many panels are in full sun right now</strong> and the <strong>hours with no shade on any panel</strong> that day. Switches: the day's path with clock hours, the 21 Jun / 21 Mar–Sep / 21 Dec paths, and the <em>hour figures</em> (the figure-of-eight the sun draws at the same clock hour through the year).</li>
    <li><span class="btnname">Wiring</span>: the house turns see-through and each cable gets its colour: DC orange, AC blue, earthing green, lightning down conductor copper, EB service wire purple, with the metres of each.</li>
    <li><span class="btnname">Joints</span>: MC4 connectors (under each panel and at the string end), cable glands at the boxes, bends / couplers and saddle clamps every metre, with the count of each, a help for the bill of materials.</li>
    <li><span class="btnname">Sizes</span>: array width and depth, front and back leg heights and the building height in metres and feet-inches. With a structure of 1.5 m or more, the space under the panels is shaded green with its clear height and area (usable for storage, drying clothes, parking shade).</li>
    <li><span class="btnname">Person</span>: a 1.7 m person on the roof for scale. <span class="btnname">Hide</span>: hide the water tank, staircase room, trees or parapet in the picture (their shadows still count in the shading).</li>
    <li><span class="btnname">Top</span> / <span class="btnname">3D</span>, <span class="btnname">Reset</span> view, and the <strong>compass</strong> (top left) that turns with the view; click it to look north.</li>
    <li><span class="btnname">Measure</span>: click two points on the house or the ground to see the distance, how far across and how much higher. <span class="btnname">Picture</span>: saves the view as a PNG with the labels and a summary line, to send on WhatsApp.</li>
    <li>The line at the top sums up the system: roof type, facing and tilt, kW and panels, inverter, cable and earthing metres and units a month.</li>
    <li><strong>Raised structure</strong>: in the panel settings, <em>Standard 0.6 m</em>, <em>Elevated 1.2 m</em> or <em>Walk-under 2.4 m</em> set the structure height in one click. From 1.2 m the 3D shows heavier columns with base plates and a brace.</li>
</ul>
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
