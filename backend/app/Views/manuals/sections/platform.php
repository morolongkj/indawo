<p class="lead">As a super administrator you operate Indawo itself: organisations, subscription plans, modules, marketplace advertising and revenue. Sign in at <code><?= esc($appUrl) ?>/platform/login</code>. Platform accounts are separate from organisation accounts.</p>
<h3>Dashboard</h3>
<p>Shows organisations by status, trials ending, estimated monthly recurring revenue (MRR) by currency, and marketplace activity.</p>
<h3>Organisations</h3>
<ol>
    <li>Open <span class="ui">Organisations</span> to search all tenants. Choose <span class="ui">New organisation</span> to create one with its first administrator, plan and trial length.</li>
    <li>Open an organisation to change its status, plan, limits and modules.</li>
</ol>
<table class="ref">
    <tr><th>Status</th><th>Meaning</th></tr>
    <tr><td>Trial</td><td>Full use until the trial ends.</td></tr>
    <tr><td>Active</td><td>Subscription paid and current.</td></tr>
    <tr><td>Past due</td><td>Renewal unpaid; still working during the grace period.</td></tr>
    <tr><td>Suspended</td><td>Staff cannot work; the public page can stay read-only if that setting is on.</td></tr>
    <tr><td>Cancelled</td><td>The organisation has left.</td></tr>
</table>
<p>The daily <code>indawo:subscriptions</code> job moves expired trials and unpaid renewals along automatically.</p>
<h3>Recording subscription payments</h3>
<p>Subscriptions are paid by EFT, cash or card at the office. Open the organisation, record the payment with its reference, and the subscription period renews; past-due or suspended organisations are reactivated.</p>
<h3>Plans, modules and features</h3>
<ul>
    <li><span class="ui">Plans</span>: price, trial length, limits (users, branches, storage, monthly transactions), included modules and features.</li>
    <li><span class="ui">Modules</span>: switch a module off for everyone in an emergency; organisations keep their data.</li>
    <li><span class="ui">Features</span>: the catalogue of feature switches and their defaults.</li>
</ul>
<h3>Marketplace revenue</h3>
<ul>
    <li><span class="ui">Adverts</span>: upload images for the marketplace placements, set the target link, schedule, priority, price and payment status. Impressions and clicks are counted.</li>
    <li><span class="ui">Promotions</span>: paid boosts for an organisation, resource or event (featured, homepage spotlight, search boost).</li>
    <li><span class="ui">Commissions</span>: the ledger of commission earned on marketplace bookings and tickets. Settle them in bulk with a reference, or waive them.</li>
</ul>
<h3>Settings and audit</h3>
<p>Platform settings include whether suspended organisations keep a read-only public page. The platform audit log records every platform action.</p>
<div class="note"><b>Adding another super administrator</b>On the server, run <code>php spark indawo:admin</code> and follow the prompts.</div>
