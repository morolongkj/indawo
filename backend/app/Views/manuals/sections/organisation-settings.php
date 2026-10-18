<p class="lead">Settings shape how <?= esc($org) ?> appears to customers and how Indawo works for your team. Open them from <span class="ui">Settings</span> in the menu; you only see the sections you are allowed to change.</p>
<h3>General</h3>
<p>Your organisation's name, legal name, contact details, address, country, currency, time zone, and tax and registration numbers. These print on quotations, invoices and receipts.</p>
<h3>Branding</h3>
<ul>
    <li><b>Logo</b>: PNG, JPG or WEBP up to 2 MB; square images work best. It appears on your public page and on every PDF.</li>
    <li><b>Public page header image</b>: the large photo at the top of your public page. Upload a landscape image at least 1000 pixels wide (1920 × 800 is ideal, up to 4 MB). Text sits on the left, so keep the main subject on the right. The preview shows the same dark overlay as the live page.</li>
    <li><b>Colours</b>: the primary colour is used for buttons and highlights. Indawo picks white or dark button text automatically so it stays readable.</li>
    <li><b>Tagline and About</b>: the words under your name on the public page.</li>
    <li><b>Public contact email and phone</b> shown to customers.</li>
</ul>
<p>Your public booking page is at <code><?= esc($appUrl . '/' . $slug) ?></code>.</p>
