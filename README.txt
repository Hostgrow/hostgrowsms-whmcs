HOSTGROW SMS – WHMCS addon module (v1.0.0)
==========================================
WHMCS 7.10 / 8.x, PHP 7.2+ with cURL.

INSTALL
1. Is zip ko apne WHMCS folder (jahan configuration.php hai) me upload karke extract karo.
   Files yahan jayengi: modules/addons/hostgrowsms/
2. WHMCS Admin → System Settings → Addon Modules → "HOSTGROW SMS" → Activate.
3. Configure dabao:
   - SMS panel address: https://sms.hostgrow.in
   - API key: SMS panel → Developer → API keys → Create key (hg_live_… se shuru)
   - Default Sender ID: aapka approved DLT header (jaise HGSMSX)
   - Admin mobile numbers: admin alerts ke liye (comma se alag)
   - Access Control me apna admin role tick karo → Save Changes.
4. WHMCS → Addons → HOSTGROW SMS → "SMS events":
   har event on karo, uska approved DLT template chuno, aur har {#var#} me value bharo
   (jaise {firstname}, {invoicenum}, {total}, {duedate}). Save.
5. "Send SMS" tab se ek test SMS bhejo, "SMS log" me result dekho.

NOTES
- Client ka mobile number client profile ke Phone field se liya jata hai (sirf Indian numbers).
- Domain ya link SMS me bhejna ho to SMS panel → DLT → CTA whitelist me add karo.
- Promotional template sirf 10 AM – 9 PM ke beech jate hain.
- Domain expiry reminder WHMCS ke daily cron se jata hai.
- Ek hi event dobara chale to SMS dobara nahi jata (fixed reference).
