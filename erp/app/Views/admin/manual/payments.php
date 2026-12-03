<p>Record every amount received against the invoice. The receipt number and accounting entry are created automatically.</p>
<h4>Record a payment</h4>
<ol class="steps">
    <li>Open the invoice → <span class="btnname">Payment</span>.</li>
    <li>Enter the amount, date, mode (Bank transfer, UPI, Cheque, Cash, or <em>Loan disbursement from bank</em>), the bank / cash account it came into, and the UTR / transaction or cheque number.</li>
    <li>Tick <strong>Email the payment receipt to the customer</strong> if you want it sent (and WhatsApp, if set up). Nothing is sent if it is not ticked.</li>
    <li><span class="btnname">Save payment</span>. The screen says whether the email went through.</li>
</ol>
<ul>
    <li>Part payments are fine; the invoice shows <?= status_badge('partial') ?> until fully paid.</li>
    <li>When the invoice is fully paid, the EB team is told that EB charges can now be paid.</li>
    <li>Print a receipt any time: click the receipt number (<code>RCT/…</code>) on the invoice, in <span class="path">Sales → Payments</span>, the Day Book or the ledger. It shows your logo, address, the amount in words, the balance after this receipt, signature and seal.</li>
</ul>
<h4>Payment reminders</h4>
<p>Customers are reminded about an invoice's balance by themselves, so the office doesn't have to chase every payment.</p>
<ol class="steps">
    <li>Give every invoice a <strong>Due date</strong> (on the invoice form; it defaults to 7 days after the invoice date). For staged payments, set the date of the next stage.</li>
    <li><span class="path">Administration → Settings → Payment reminders</span>: keep <em>Remind customers</em> on and choose the days, e.g. <code>3,0,-3,-7</code> = 3 days before, on the due date, then 3 and 7 days after. <em>Also send by email</em> adds an email to the WhatsApp message.</li>
    <li>For WhatsApp: get a template approved by Meta (e.g. "Dear {{1}}, ₹{{2}} for invoice {{3}} is due on {{4}}…") and map it in <span class="path">Administration → WhatsApp Templates</span> to the event <strong>payment_due</strong> with the parameters <code>customer_name, balance, invoice_no, due_date</code>.</li>
    <li>The daily job (cron <code>php spark payments:remind</code>, set up by your administrator) sends the reminders. Bank details from <em>Settings → Invoice</em> are included in the email.</li>
</ol>
<p><span class="path">Sales → Payments Due</span> lists every balance due this week and everything overdue, with the total to collect, the last reminder and buttons <span class="btnname">Remind</span> (send one now) and <span class="btnname">Record payment</span>. Accounts users get a notification each morning while payments are due. Fully paid or cancelled invoices are never reminded.</p>
<h4>Bank loan customers</h4>
<ol class="steps">
    <li>On the invoice, set payment mode <strong>Bank loan</strong>: bank name, loan amount, sanction reference. Three disbursements are created.</li>
    <li>Edit the amounts and expected dates, or <span class="btnname">Add disbursement</span>. To delete one, click its <span class="btnname">Remove</span> button (it turns red), then <span class="btnname">Save schedule</span>. The total should equal the loan amount; a red note warns if it does not.</li>
    <li>When the bank pays: <span class="btnname">Payment</span> → mode <strong>Loan disbursement from bank</strong> → pick the disbursement. It is marked <span class="badge text-bg-success">Received</span> with its receipt number, and the receipt says "LOAN DISBURSEMENT from &lt;bank&gt;".</li>
    <li><span class="path">Reports → Customers: Cash / Loan</span> shows loan amount, disbursed, pending and due for every loan customer.</li>
</ol>
