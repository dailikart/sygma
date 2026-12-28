<p>Use your company's own WhatsApp number on Meta's Cloud API: every chat appears in Sygma, new chats become leads (also from click-to-WhatsApp ads), auto-replies answer instantly, and your team replies from Sygma.</p>

<h4>Connect your WhatsApp number (Super Admin, once)</h4>
<ol class="steps">
    <li>In Meta <span class="path">business.facebook.com → WhatsApp Manager</span> (your business portfolio): add the phone number you will use and verify it by SMS / call. A number used in the WhatsApp Business phone app can move only with Meta's "coexistence"; otherwise use a new number.</li>
    <li>In WhatsApp Manager add a <strong>payment method</strong> (card, INR, your GSTIN). Meta bills your company directly for paid templates; replies within 24 hours and chats from click-to-WhatsApp ads (72 hours) are free.</li>
    <li>Share the WhatsApp account with Sygma Solar Suite as <strong>partner</strong> (ask us for the business ID), or create an access token yourself.</li>
    <li>In Sygma: <span class="path">Administration → Settings → WhatsApp Cloud API (Meta)</span>: enter the <em>Phone number ID</em> and <em>WhatsApp Business Account ID</em> (WhatsApp Manager → Phone numbers), the token only if not shared, and click <span class="btnname">Connect WhatsApp</span>. The number and its verified name appear when connected.</li>
</ol>
<p>From then on all WhatsApp messages from Sygma (invoices, payment reminders, project updates, auto-replies) go from your number. Templates must still be approved by Meta and mapped in <span class="path">Administration → WhatsApp Templates</span>.</p>

<h4>Auto-replies</h4>
<p><span class="path">Administration → Settings → WhatsApp auto-replies</span>:</p>
<ul>
    <li><strong>Welcome message</strong> for every new chat (first message, or the first after 24 hours) and whenever the customer writes <em>Hi</em>, <em>Hello</em> or <em>menu</em>, followed by your <strong>menu</strong>. Write one option per line as <code>number | title | reply</code>, e.g. <code>1 | Get a free quote | Please send a photo of your latest EB bill…</code>.</li>
    <li>When the customer replies with a number, Sygma sends that option's reply and notes the choice on the lead.</li>
    <li>When they then send a photo or document (e.g. the EB bill), the <strong>thanks</strong> message goes and the file is saved with the chat.</li>
    <li>Outside the <strong>office hours</strong> (e.g. <code>09:00-19:00</code>) the <strong>away message</strong> goes once a day instead.</li>
</ul>

<h4>The inbox</h4>
<ol class="steps">
    <li><span class="path">Marketing → Chat Inbox</span>: chats newest first, unread counts, and an <span class="badge text-bg-warning">Ad</span> tag with the ad's headline for chats that came from an ad. New messages appear by themselves.</li>
    <li>A new number writing in becomes a lead (source <em>WhatsApp</em> or <em>WhatsApp ad</em>) and the assigned salesperson (or the marketing team) is notified. <span class="btnname">Lead</span> opens it.</li>
    <li>Type a reply and send. The reply shows in the chat at once with an <span class="btnname">Undo</span> button and goes out after <strong>10 seconds</strong>: WhatsApp, Messenger and Instagram do not let a business delete or edit a message once it is sent, so check it in those seconds. Free replies are allowed for 24 hours after the customer's last message; after that WhatsApp allows only a template: map one to the event <strong>chat_followup</strong> to get a <span class="btnname">Send follow-up template</span> button.</li>
    <li>Photos and documents the customer sends open from the chat.</li>
</ol>

<h4>Facebook Messenger and Instagram messages</h4>
<p>Messages people send to your <strong>Facebook Page</strong> and your <strong>Instagram</strong> business account come into the same inbox (tabs <em>WhatsApp · Messenger · Instagram</em>).</p>
<ol class="steps">
    <li>Connect the Facebook Page in <span class="path">Settings → Lead integrations → Connect Facebook</span> (the same button as for lead ads). If the Page was connected before this feature, click <span class="btnname">Connect Facebook</span> once more so it is also subscribed to messages.</li>
    <li>For Instagram: in Instagram, the account must be a <strong>professional (business) account linked to that Facebook Page</strong>, and <em>Settings → Messages → Allow access to messages</em> (connected tools) must be on.</li>
    <li>A new chat becomes a lead (source <em>Messenger</em>, <em>Instagram</em>, or <em>… ad</em> when it came from an ad), with the person's name from Facebook / Instagram. If they type a mobile number in the chat, it is added to the lead.</li>
    <li>The same welcome menu, answers, bill-photo thanks and away message as on WhatsApp are sent automatically.</li>
    <li>Reply from Sygma within <strong>24 hours</strong> of their last message (Meta's rule; there are no templates on Messenger / Instagram). After that, call them.</li>
</ol>
