<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Company and accounting defaults.
 *
 * Every value here can be changed from Admin → Settings. Changes are saved in
 * the `settings` table and read with setting('Solar.<name>').
 */
class Solar extends BaseConfig
{
    public string $companyName    = 'Sygma Solar Suite';
    public string $companyAddress = '';
    public string $companyPhone   = '';
    public string $companyEmail   = '';
    public string $companyGstin   = '';

    /** Shown under the company name on the login page. */
    public string $companyTagline = 'Powering homes with the sun';

    /** Used to decide CGST+SGST (same state) or IGST (other state). */
    public string $companyState = 'Tamil Nadu';
    public string $companyCity    = '';
    public string $companyPincode = '';

    public string $currency = '₹';

    /** Number prefixes. The financial year and a running number are added. */
    public string $quotePrefix    = 'QT';
    public string $designPrefix   = 'RD';

    /** Google Maps browser key for the 3D roof designer (map search, satellite, Solar API). Can also be set as google.mapsKey in .env. */
    public string $googleMapsKey  = '';

    /** Web Push (free phone notifications): this company's own VAPID keys, made on first use. */
    public string $pushPublicKey  = '';
    public string $pushPrivateKey = '';
    public string $invoicePrefix  = 'INV';
    public string $proformaPrefix = 'PI';
    public string $receiptPrefix  = 'RCT';
    public string $projectPrefix  = 'PRJ';
    public string $poPrefix       = 'PO';
    public string $purchasePrefix = 'PUR';
    public string $returnPrefix   = 'PRN';
    public string $dispatchPrefix = 'DSP';
    public string $supplierPayPrefix = 'SPAY';
    public string $incomePrefix   = 'INC';
    public string $expensePrefix  = 'EXP';
    public string $journalPrefix  = 'JV';
    public string $amcPrefix      = 'AMC';
    public string $servicePrefix  = 'SRV';

    // ── Quotation ──
    /** Days a quotation stays valid. */
    public int $quoteValidDays = 15;
    /** Average units generated per kW per day (used for savings / payback). */
    public string $quoteUnitsPerKw = '4';
    /** Electricity tariff (₹ per unit) used for savings. */
    public string $quoteTariff = '6.50';
    public string $quoteTerms = "1. Prices include supply, installation and commissioning.\n2. 50% advance with order, balance before dispatch.\n3. Subsidy is credited by the government directly to the customer's bank account.\n4. Panel warranty as per manufacturer; system warranty 5 years.";

    /** Quick quote rate card (JSON, edited in Quotations → Quick quote settings). */
    public string $quickQuote = '';

    /** Days before an AMC visit to remind the customer and service team. */
    public int $amcReminderDays = 3;
    public bool $payReminderEnabled = true;
    public string $payReminderDays = '3,0,-3,-7';
    public bool $payReminderEmail = true;
    public bool $waAutoReply = true;
    /** Lead message series: on since this date-time (empty = off). Only leads added from then on get the series. */
    public string $leadSeriesSince = '';
    public string $waWelcome = "Hi {name}! Thank you for contacting {company}. Please reply with a number:";
    public string $waMenu = "1 | Get a free quote | Please send a photo of your latest EB bill and your area / city. Our engineer will call you with the right system size and price.\n2 | PM Surya Ghar subsidy | Homes get a subsidy of up to Rs 78,000 for rooftop solar. Send a photo of your EB bill and we will check your eligibility and call you.\n3 | Talk to an engineer | Sure! Our engineer will call you shortly on this number.\n4 | Service / complaint | Please describe the problem and send a photo. Our service team will call you.";
    public string $waBillThanks = "Thank you, we received it! Our engineer will call you shortly.";
    public string $waHours = '09:00-19:00';
    public string $waAwayText = "Thanks for your message! Our office is closed now (open {hours}). We will reply first thing in the morning.";

    // Invoice: EPC composite-supply layout (Settings → Invoice)
    public string $epcSac       = '995461';
    public string $epcNature    = 'Composite Supply — EPC Works Contract';
    public string $epcLegalNote = 'Legal Basis: Notification No. 11/2017-CT(Rate), Sl. No. 38 — Composite Supply of Solar Power Generating System @ 12% GST. Applicable to all EPC contracts (Govt + Private + Residential).';
    public string $invoiceBank  = '';

    // Payroll (Settings → Payroll)
    public float $pfEmployeeRate  = 12;
    public float $pfEmployerRate  = 12;
    public float $pfWageCeiling   = 15000;
    public float $esiEmployeeRate = 0.75;
    public float $esiEmployerRate = 3.25;
    public float $esiWageLimit    = 21000;
    public string $ptSlabs        = '21000:0, 30000:180, 45000:425, 60000:930, 75000:1025, 0:1250';
    public float $otRate          = 2;
    public string $weekOffDay     = 'Sun';

    // ── Appearance / branding ──
    /** default | ocean | forest | sunset | purple | crimson | teal | solar */
    public string $theme         = '';
    /** Quotation PDF template: auto = standard (quick quotes print the savings proposal); techno = techno-commercial proposal. */
    public string $quoteTemplate = 'auto';
    public string $quoteCoverPath = '';
    public string $techTitle = 'Techno-Commercial Proposal for Supply and Installation of On-Grid Solar Power Plant';
    public string $techFooter = '';
    public string $techIncludes = "Transport, solar material supply & installation – commissioning\nEB documents & follow-up";
    public string $techCustomerScope = 'Customer scope: net meter payment & civil work';
    public string $techScope = "Site survey | {company}\nDesign, procurement and supply of solar PV power plant | {company}\nDetailed engineering | {company}\nProcurement of mounting structures, inverters, monitoring system, DC & AC cables | {company}\nDetailed planning for smooth execution of the project | {company}\nCommissioning of the system | {company}\nErection of mounting structures | {company}\nModule installation, alignment, clamping / bolting | {company}\nDC cable laying and termination | {company}\nErection of inverters | {company}\nAC cable laying and termination | {company}\nCivil work & net meter payment | Customer";
    public string $techOurDuties = "Site execution and supervision: a skilled site team to oversee and guide our engineers and technicians at the client's premises.\nTeam logistics: transportation, accommodation, food and incidental expenses of our team.\nEquipment and tools: all necessary tools, including drilling, cutting and lifting equipment, for timely installation and commissioning.\nManpower supply: skilled and unskilled manpower for project execution and work supervision.\nProgress updates: a dedicated project manager to update the client on daily plans and progress.\nStructural mounting: PV panel mounting and structural installation.\nService support: five years of free on-call service support for maintenance and troubleshooting.\nNet metering support: preparing and submitting all technical documents for the net meter application to the DISCOM.";
    public string $techCustomerDuties = "Space and security: secure storage space for materials at the project site.\nApprovals and support: timely approvals, clarifications and support during execution.\nSingle point of contact: a designated person for coordination and approvals.\nInternet connectivity: an internet connection near the inverter for remote monitoring.\nRoof access: a suitable ladder arrangement to access the rooftop.\nStructural modifications: any modifications or repairs required on the roof / shed.";
    public string $techWarranty = "PV modules: 12 years product warranty, 30 years performance warranty\nSolar on-grid inverter: 10 years product warranty, extendable with additional charges\nAll other items used in the project: 1 year";
    public string $techWarrantyTerms = "The warranty is against manufacturing defects only.\nWarranty does not cover normal wear and tear, failure to keep the PV panels clean, or not following the operating precautions of the respective manufacturers.\nWarranty does not cover force majeure conditions like act of God, theft, fire, natural calamities, cyclone etc.\nWarranty does not cover improper operation or maintenance by anyone other than {company} or its authorised representative.";
    public string $techTerms = "1. Payment terms\na. 50% advance along with the purchase order\nb. 40% before delivery of materials at site, against proof of material readiness\nc. 10% after material delivery at site – or bank loan\n2. Validity\na. 30 days from the date of this offer, as the cost of PV modules keeps changing.\nb. If the price changes, a revised quote will be submitted until the final PO is received.\nc. Any changes proposed by the customer will be assessed and costed separately.\n3. Freight & delivery\na. Freight charges are included.\nb. Within 4 weeks from the date of confirmed order with payment.\n4. Installation & commissioning\na. Within 2 weeks from the date of material delivery at site.\n5. Surplus materials\na. The project is on a turnkey design-and-build model.\nb. Any surplus materials shall be returned to {company} after project completion.\n6. Plant insurance\na. Insurance of the plant after handover is in the customer's scope.\n7. Necessary approvals\na. Necessary approvals to be given to our team during supply, installation and commissioning.\nb. Necessary approvals to be given during our visits for O&M.";
    public string $techClosing = 'We hope this proposal is in line with your requirements. Should you need any further details or clarification, please feel free to contact us.';

    // Template 3: modern proposal with options
    public string $optTagline = 'PM Surya Ghar empanelled vendor';
    public string $optAdvisorTitle = 'Energy Advisor';
    public string $optMilestones = "Booking advance | On booking | 10%\nMaterial dispatch | Before material dispatch | 50%\nFinal payment | On completion | 40%";
    public string $optPaymentNote = 'Net meter will be processed only after 100% full payment.';
    public string $optMaintenance = '5 years free maintenance – our engineer visits regularly, starting the month after installation.';
    public string $optGreenNote = '';

    public string $logoPath      = '';
    public string $signaturePath = '';
    public string $sealPath      = '';

    // ── Email (SMTP) ── Hostinger: smtp.hostinger.com, 465, ssl
    public bool $smtpEnabled     = false;
    public string $smtpHost      = 'smtp.hostinger.com';
    public int $smtpPort         = 465;
    public string $smtpCrypto    = 'ssl';
    public string $smtpUser      = '';
    public string $smtpPass      = '';
    public string $mailFromEmail = '';
    public string $mailFromName  = '';
    /** false = staff notification emails are sent immediately (no cron needed). */
    public bool $emailUseQueue   = false;

    // ── WhatsApp (WeBase Cloud API) ──
    public bool $whatsappEnabled       = false;
    public string $whatsappBaseUrl     = 'https://whatsappcloud.webase.co.in/api';
    public string $whatsappVendorUid   = '';
    public string $whatsappApiToken    = '';
    public string $whatsappFromPhoneId = '';

    // ── IndiaMART lead import ──
    public bool $indiamartEnabled = false;
    /** CRM key from IndiaMART seller panel → Lead Manager → CRM integration (Pull API). */
    public string $indiamartKey = '';
    public string $indiamartApiUrl = 'https://mapi.indiamart.com/wservce/crm/crmListing/v2/';
    /** Secret part of the Push API address (made automatically). */
    public string $indiamartPushToken = '';
    public string $indiamartLastPull = '';
    public string $indiamartLastCall = '';
    public string $indiamartLastResult = '';

    // ── Meta (Facebook / Instagram) Lead Ads ──
    public bool $metaEnabled = false;
    /** Page access token (long-lived) used to read each lead's details. */
    public string $metaPageToken = '';
    public string $metaPageId    = '';
    public string $officeLat      = '';
    public string $officeLng      = '';
    public int $checkinRadiusM    = 300;
    // Travel (petrol) allowance from GPS check-ins
    public int $trackStopMin       = 10;      // GPS tracking: standing still this many minutes = a stop
    public string $travelRate       = '3.5';   // ₹ per km (default for everyone)
    public string $travelRoadFactor = '1.3';   // road km = straight line × this
    public bool $travelReturn       = true;    // count the way back to the office
    public string $travelRates      = '';      // JSON {userId: rate} for people with their own rate
    public string $projectWhen        = 'invoice'; // create the project when 'invoice' is made, or when the lead becomes a 'customer'
    public string $dispatchPayment    = 'full'; // material dispatch needs: 'full' invoice paid, or an 'advance'
    public string $dispatchAdvancePct = '50';   // advance needed before dispatch, % of the invoice total
    public string $stageStaff       = '';      // JSON {stage: userId}: who gets each project stage by default
    /** App secret, to check that calls really come from Meta. */
    public string $metaAppSecret = '';
    public string $metaVerifyToken = '';
    public string $metaGraphUrl = 'https://graph.facebook.com/v27.0/';
    public string $metaLastResult = '';

    // ── Google Ads lead form ──
    public bool $googleEnabled = false;
    /** The "key" typed into Google Ads → lead form → webhook (made automatically). */
    public string $googleKey = '';
    public string $googleLastResult = '';

    // ── Website form (the company's own website / landing page) ──
    public bool $websiteEnabled = false;
    /** API key the website sends in the X-Api-Key header (made automatically). */
    public string $websiteKey = '';
    public string $websiteLastResult = '';

    // ── Tally ledger names (must match the ledgers in your Tally company) ──
    public string $tallySalesLedger    = 'Sales';
    public string $tallyPurchaseLedger = 'Purchase';
    /** {rate} is replaced with the half rate (CGST/SGST) or full rate (IGST), e.g. 9 or 18. */
    public string $tallyOutputCgst = 'Output CGST @ {rate}%';
    public string $tallyOutputSgst = 'Output SGST @ {rate}%';
    public string $tallyOutputIgst = 'Output IGST @ {rate}%';
    public string $tallyInputCgst  = 'Input CGST @ {rate}%';
    public string $tallyInputSgst  = 'Input SGST @ {rate}%';
    public string $tallyInputIgst  = 'Input IGST @ {rate}%';
}
