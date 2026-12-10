<?php
// terms.php - Terms of Service page
require_once __DIR__ . '/includes/seo_helper.php';
require_once __DIR__ . '/includes/anti_spam.php';

$seo = getSeoConfig('terms', [
    'title'       => 'Terms of Service | Falhen Productions',
    'description' => 'Terms of Service governing the use of the Falhen Productions website, media licensing, RAW footage policy, client engagements, and production services.',
    'canonical'   => getSiteBaseUrl() . '/terms'
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">

    <?php require_once __DIR__ . '/includes/analytics.php'; ?>
    <?php renderSeoHeadTags($seo); ?>

    <link rel="icon" type="image/png" href="/assets/img/icons/favicon.png">
    <link rel="shortcut icon" type="image/png" href="/assets/img/icons/favicon.png">
    <link rel="apple-touch-icon" href="/assets/img/icons/favicon.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="preload" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"></noscript>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/legal.css">
</head>
<body class="legal-page">

    <nav class="legal-nav" aria-label="Legal Navigation">
        <div class="legal-nav-inner">
            <a href="/" class="legal-back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Home</a>
            <a href="/" class="legal-brand-link" aria-label="Falhen Productions Home"><img src="/assets/img/icons/logo.png" alt="Falhen Productions"></a>
            <div class="legal-nav-links">
                <a href="/privacy">Privacy</a>
                <a href="/terms" class="is-active" aria-current="page">Terms</a>
                <a href="/cookies">Cookies</a>
                <a href="/dpa">DPA</a>
            </div>
        </div>
        <div class="legal-progress-track" aria-hidden="true"><div class="legal-progress-bar"></div></div>
    </nav>

    <header class="legal-hero">
        <div class="legal-shell">
            <div class="legal-eyebrow-row">
                <span class="legal-pill is-accent">Legal</span>
                <span class="legal-pill">US Jurisdiction (Illinois)</span>
                <span class="legal-pill">Production &amp; Licensing</span>
            </div>
            <h1 class="legal-title">Terms of Service</h1>
            <p class="legal-subtitle">These Terms of Service govern your use of the Falhen Productions website and your engagement of our commercial film, photography, live production, and post-production services.</p>
            <div class="legal-meta">
                <span><i class="fa-regular fa-calendar" aria-hidden="true"></i> Effective: 1 January 2024</span>
                <span><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Last updated: 9 December 2026</span>
                <span><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Jurisdiction: Cook County, Illinois, USA</span>
            </div>
        </div>
    </header>

    <div class="legal-shell">
        <div class="legal-layout">
            <aside class="legal-toc" aria-label="Terms of Service Contents">
                <h2 class="legal-toc-title">Sections</h2>
                <ul class="legal-toc-list">
                    <li><a href="#sec-1" class="legal-toc-link">1. Acceptance of Terms</a></li>
                    <li><a href="#sec-2" class="legal-toc-link">2. Services</a></li>
                    <li><a href="#sec-3" class="legal-toc-link">3. Client Obligations</a></li>
                    <li><a href="#sec-4" class="legal-toc-link">4. Fees, Payment &amp; Rescheduling</a></li>
                    <li><a href="#sec-5" class="legal-toc-link">5. Intellectual Property &amp; RAW Files</a></li>
                    <li><a href="#sec-6" class="legal-toc-link">6. Revisions &amp; Change Orders</a></li>
                    <li><a href="#sec-7" class="legal-toc-link">7. Cancellation &amp; Termination</a></li>
                    <li><a href="#sec-8" class="legal-toc-link">8. Representations &amp; Warranties</a></li>
                    <li><a href="#sec-9" class="legal-toc-link">9. Limitation of Liability</a></li>
                    <li><a href="#sec-10" class="legal-toc-link">10. Indemnification</a></li>
                    <li><a href="#sec-11" class="legal-toc-link">11. Confidentiality</a></li>
                    <li><a href="#sec-12" class="legal-toc-link">12. Data Protection</a></li>
                    <li><a href="#sec-13" class="legal-toc-link">13. Governing Law &amp; Disputes</a></li>
                    <li><a href="#sec-14" class="legal-toc-link">14. General Provisions</a></li>
                </ul>
            </aside>

            <main class="legal-main">
                <section class="legal-section" id="sec-1">
                    <h2>1. Acceptance of Terms</h2>
                    <h3>1.1 Agreement</h3>
                    <p>By accessing our website, requesting a quote, or engaging Falhen Productions for any services, you agree to be bound by these Terms of Service and all applicable laws and regulations of the United States. If you do not agree with any part of these terms, you may not use our services.</p>

                    <h3>1.2 Capacity</h3>
                    <p>By accepting these terms, you represent that you are at least 18 years of age and have the legal authority to enter into binding agreements on behalf of yourself or the organisation you represent.</p>

                    <h3>1.3 Updates to Terms</h3>
                    <p>We reserve the right to update these Terms of Service at any time. Material changes will be communicated via email or a prominent notice on our website at least 14 days before taking effect. Your continued use of our services after the effective date constitutes acceptance of the revised terms.</p>
                </section>

                <section class="legal-section" id="sec-2">
                    <h2>2. Services</h2>
                    <h3>2.1 Scope of Services</h3>
                    <p>Falhen Productions provides professional video production, photography, live streaming, post-production, animation, content strategy, and related creative media services. The specific scope, deliverables, timeline, and fees for each engagement are defined in a separate Statement of Work (SOW) or project proposal agreed upon in writing.</p>

                    <h3>2.2 Service Modifications</h3>
                    <p>We reserve the right to modify, suspend, or discontinue any service at any time with reasonable notice. We will not be liable to you or any third party for any modification, suspension, or discontinuation of services, except where such modification constitutes a material breach of an existing project agreement.</p>

                    <h3>2.3 Subcontractors</h3>
                    <p>Falhen Productions may engage qualified subcontractors, crew, or freelancers to assist in delivering services. We remain responsible for the quality and delivery of all work product regardless of whether subcontractors are used.</p>
                </section>

                <section class="legal-section" id="sec-3">
                    <h2>3. Client Obligations</h2>
                    <h3>3.1 Timely Cooperation</h3>
                    <p>You agree to provide all necessary materials, approvals, access, and information required for us to deliver the agreed services in a timely manner. Delays caused by your failure to provide required inputs may result in revised timelines and additional costs, for which Falhen Productions shall not be liable.</p>

                    <h3>3.2 Accuracy of Information</h3>
                    <p>You are responsible for ensuring that all information, content, and materials you provide to us are accurate, complete, and do not infringe any third-party rights. You warrant that you have all necessary rights, licences, and permissions to use any materials you supply.</p>

                    <h3>3.3 Feedback &amp; Approvals</h3>
                    <p>You agree to review deliverables and provide consolidated, actionable feedback within the timeframes specified in the project agreement. Approval of a deliverable — whether express or by failure to respond within the agreed review period — constitutes acceptance of that stage of work.</p>

                    <h3>3.4 Lawful Use</h3>
                    <p>You agree not to use our services or deliverables for any unlawful purpose, including defamation, harassment, infringement of third-party intellectual property rights, or violation of any applicable US federal or state law.</p>

                    <h3>3.5 Location Permits, Venue Clearances &amp; Talent Releases</h3>
                    <p>Unless explicitly included in the SOW, you are responsible for securing venue access, filming permits, event credentials, and appearance or talent releases for your employees, guests, and on-camera participants. Falhen Productions is not liable for shoot interruptions or restricted deliverables resulting from missing third-party clearances.</p>
                </section>

                <section class="legal-section" id="sec-4">
                    <h2>4. Fees, Payment &amp; Rescheduling</h2>
                    <h3>4.1 Pricing</h3>
                    <p>All fees are as agreed in the project proposal or SOW. Prices are exclusive of applicable taxes (including US sales tax where applicable) unless stated otherwise. We reserve the right to adjust pricing for future projects with 30 days' written notice.</p>

                    <h3>4.2 Payment Terms</h3>
                    <p>Unless otherwise agreed in writing, a non-refundable deposit of 50% of the total project fee is due upon signing the project agreement to lock production dates, with the remaining balance due upon delivery of final files. Invoices are payable within 14 days of the invoice date.</p>

                    <h3>4.3 Late Payment</h3>
                    <p>Invoices not paid within the agreed payment period may incur interest at a rate of 1.5% per month (18% per annum) on the outstanding balance, or the maximum rate permitted by applicable law, whichever is lower. We reserve the right to suspend work or withhold final high-resolution master delivery where payment is overdue by more than 14 days.</p>

                    <h3>4.4 Expenses</h3>
                    <p>Out-of-pocket expenses incurred in delivering your project — including travel, accommodation, equipment hire, location fees, talent fees, and licensing costs — will be charged at cost plus a 10% administration fee, unless included in the agreed project fee.</p>

                    <h3>4.5 Disputed Invoices</h3>
                    <p>If you dispute any portion of an invoice, you must notify us in writing within 7 days of the invoice date, specifying the disputed amount and the reasons for the dispute. Undisputed portions remain due and payable by the original due date.</p>

                    <h3>4.6 Shoot Rescheduling &amp; Kill Fees</h3>
                    <p>Production dates rescheduled by the client with at least 72 hours' written notice may be moved once at no additional crew fee (subject to crew availability and non-refundable third-party rentals). Rescheduling or cancellation within 48 hours of call time is subject to a 50% crew &amp; gear kill fee plus 100% of third-party vendor commitments.</p>
                </section>

                <section class="legal-section" id="sec-5">
                    <h2>5. Intellectual Property &amp; RAW Files</h2>
                    <h3>5.1 Ownership of Deliverables</h3>
                    <p>Upon receipt of full and final payment, Falhen Productions assigns to you all rights, title, and interest in the final deliverables produced specifically for your project under a work-for-hire arrangement to the extent permitted by US copyright law (17 U.S.C. § 101), or grants the commercial usage licence specified in your SOW. This assignment excludes underlying tools, templates, pre-existing works, and third-party licensed elements.</p>

                    <h3>5.2 Licence Prior to Full Payment</h3>
                    <p>Prior to receipt of full payment, Falhen Productions grants you a limited, non-exclusive, non-transferable licence to use watermarked or preview deliverables solely for internal review and approval purposes. No commercial publication is permitted until full payment is received.</p>

                    <h3>5.3 Falhen Productions Portfolio Rights</h3>
                    <p>Unless you request a written NDA or embargo prior to project commencement, Falhen Productions retains the right to display completed work and behind-the-scenes excerpts in our portfolio, website, reels, and marketing materials.</p>

                    <h3>5.4 Third-Party Content</h3>
                    <p>Any music, stock footage, fonts, or other third-party content incorporated into deliverables is subject to the applicable third-party licence terms. You are responsible for ensuring continued compliance with those licences after delivery, including any renewal or expansion of usage territory or term.</p>

                    <h3>5.5 Pre-Existing IP</h3>
                    <p>Each party retains ownership of all intellectual property owned or developed prior to or independently of the project. Nothing in these terms transfers ownership of pre-existing IP.</p>

                    <h3>5.6 RAW Footage &amp; Working Project Files</h3>
                    <p>Unless explicitly purchased in the SOW, ungraded camera originals (RAW/LOG footage), unedited photo selects, and editable project timelines (Premiere Pro / After Effects / DaVinci Resolve project files) remain the exclusive property of Falhen Productions. Archival storage is maintained for 90 days post-delivery unless an extended archival retainer is agreed.</p>

                    <h3>5.7 AI &amp; Model Training Protection</h3>
                    <p>Falhen Productions does not sell, publish, or submit confidential client footage, likenesses, or unreleased campaign assets to train public generative AI models.</p>
                </section>

                <section class="legal-section" id="sec-6">
                    <h2>6. Revisions &amp; Change Requests</h2>
                    <h3>6.1 Included Revisions</h3>
                    <p>Each project includes a defined number of revision rounds as specified in the project proposal. Revisions cover minor edits to pacing, colour, graphics, or audio mix within the approved creative direction and do not include re-shoots or scope changes.</p>

                    <h3>6.2 Additional Revisions &amp; Change Orders</h3>
                    <p>Revision requests beyond the agreed rounds, or requests that alter scope, runtime, or deliverables, will be documented in a written Change Order and billed separately at our standard rate prior to commencement.</p>
                </section>

                <section class="legal-section" id="sec-7">
                    <h2>7. Cancellation &amp; Termination</h2>
                    <h3>7.1 Client Cancellation</h3>
                    <p>If you cancel a project after work has commenced, you remain liable for all fees for work completed to the date of cancellation, plus any non-recoverable expenses incurred. Deposits are non-refundable unless Falhen Productions is in material breach of the project agreement.</p>

                    <h3>7.2 Termination for Cause</h3>
                    <p>Either party may terminate the project agreement immediately upon written notice if the other party: (a) materially breaches the agreement and fails to remedy that breach within 14 days of receiving written notice; (b) becomes insolvent or files for bankruptcy protection; or (c) engages in fraudulent or illegal conduct.</p>

                    <h3>7.3 Effect of Termination</h3>
                    <p>Upon termination, all outstanding fees become immediately due and payable. Falhen Productions will deliver all completed work product upon receipt of full payment for work performed to the date of termination.</p>
                </section>

                <section class="legal-section" id="sec-8">
                    <h2>8. Representations &amp; Warranties</h2>
                    <h3>8.1 Mutual Warranties</h3>
                    <p>Each party represents and warrants that: (a) it has the full right, power, and authority to enter into and perform its obligations under these terms; (b) its performance will not violate any applicable law or regulation; and (c) it will comply with all applicable US federal and state laws.</p>

                    <h3>8.2 Disclaimer of Warranties</h3>
                    <p>EXCEPT AS EXPRESSLY SET OUT IN THESE TERMS, FALHEN PRODUCTIONS PROVIDES ALL SERVICES "AS IS" AND DISCLAIMS ALL WARRANTIES, EXPRESS OR IMPLIED, INCLUDING IMPLIED WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE, AND NON-INFRINGEMENT, TO THE FULLEST EXTENT PERMITTED BY APPLICABLE LAW.</p>
                </section>

                <section class="legal-section" id="sec-9">
                    <h2>9. Limitation of Liability</h2>
                    <h3>9.1 Exclusion of Consequential Loss</h3>
                    <p>TO THE MAXIMUM EXTENT PERMITTED BY APPLICABLE LAW, FALHEN PRODUCTIONS SHALL NOT BE LIABLE FOR ANY INDIRECT, INCIDENTAL, SPECIAL, CONSEQUENTIAL, OR PUNITIVE DAMAGES, INCLUDING LOSS OF PROFITS, REVENUE, DATA, GOODWILL, OR BUSINESS OPPORTUNITIES, ARISING OUT OF OR IN CONNECTION WITH OUR SERVICES OR THESE TERMS.</p>

                    <h3>9.2 Cap on Liability</h3>
                    <p>Our total aggregate liability to you for any claim arising out of or in connection with a project shall not exceed the total fees paid by you to Falhen Productions for that specific project in the 12 months preceding the claim.</p>

                    <h3>9.3 Force Majeure</h3>
                    <p>Neither party shall be liable for delays or failures in performance resulting from circumstances beyond reasonable control, including natural disasters, severe weather affecting outdoor shoots, pandemics, acts of government, power failures, or internet outages. The affected party must notify the other within 5 business days.</p>

                    <h3>9.4 Essential Basis</h3>
                    <p>The limitations of liability in this section reflect a fair allocation of risk between the parties and are an essential basis of the bargain.</p>
                </section>

                <section class="legal-section" id="sec-10">
                    <h2>10. Indemnification</h2>
                    <h3>10.1 Client Indemnification</h3>
                    <p>You agree to indemnify, defend, and hold harmless Falhen Productions and its officers, directors, employees, and agents from and against any claims, liabilities, damages, losses, and expenses (including reasonable attorneys' fees) arising out of: (a) your breach of these terms; (b) your use of deliverables in violation of applicable law; (c) materials, music, or clearances you provide that infringe third-party rights; or (d) your negligence or wilful misconduct.</p>
                </section>

                <section class="legal-section" id="sec-11">
                    <h2>11. Confidentiality</h2>
                    <h3>11.1 Mutual Confidentiality</h3>
                    <p>Both parties agree to keep confidential all non-public information disclosed by the other party in connection with the project ("Confidential Information") and not to disclose it to third parties without prior written consent, except as required by law or necessary to deliver the services. This obligation survives termination for 3 years.</p>

                    <h3>11.2 Exclusions</h3>
                    <p>Confidentiality obligations do not apply to information that is or becomes publicly available through no fault of the receiving party, was already known prior to disclosure, is independently developed, or is required to be disclosed by court order.</p>
                </section>

                <section class="legal-section" id="sec-12">
                    <h2>12. Data Protection</h2>
                    <h3>12.1 Personal Data</h3>
                    <p>The collection and processing of personal data in connection with these terms is governed by our <a href="/privacy">Privacy Policy</a> and <a href="/cookies">Cookie Policy</a>, which are incorporated herein by reference. Both parties agree to comply with applicable data protection laws, including GDPR, UK GDPR, and CCPA/CPRA.</p>

                    <h3>12.2 Data Processing Agreement</h3>
                    <p>Where Falhen Productions processes personal data on your behalf as a data processor, our <a href="/dpa">Data Processing Agreement (DPA)</a> governs in accordance with GDPR Article 28 and applicable US privacy laws.</p>
                </section>

                <section class="legal-section" id="sec-13">
                    <h2>13. Governing Law &amp; Dispute Resolution</h2>
                    <h3>13.1 Governing Law &amp; Venue</h3>
                    <p>These Terms of Service are governed by the laws of the United States and the State of Illinois, without regard to conflict of law provisions. Exclusive venue for any court proceedings permitted under these terms lies in the state or federal courts located in Cook County, Illinois.</p>

                    <h3>13.2 Informal Resolution</h3>
                    <p>Before initiating formal legal proceedings, both parties agree to attempt to resolve any dispute through good-faith negotiation for at least 30 days following written notice of the dispute.</p>

                    <h3>13.3 Binding Arbitration</h3>
                    <p>If informal resolution fails, any dispute arising out of or relating to these terms shall be resolved by binding arbitration administered by the American Arbitration Association (AAA) under its Commercial Arbitration Rules in Cook County, Illinois, conducted in English.</p>

                    <h3>13.4 Class Action Waiver</h3>
                    <p>YOU AND FALHEN PRODUCTIONS AGREE THAT EACH MAY BRING CLAIMS AGAINST THE OTHER ONLY IN YOUR OR ITS INDIVIDUAL CAPACITY AND NOT AS A PLAINTIFF OR CLASS MEMBER IN ANY PURPORTED CLASS OR REPRESENTATIVE PROCEEDING.</p>

                    <h3>13.5 Exceptions</h3>
                    <p>Notwithstanding the arbitration clause, either party may bring qualifying claims in small claims court or seek emergency injunctive relief to prevent irreparable harm (such as intellectual property infringement) pending arbitration.</p>
                </section>

                <section class="legal-section" id="sec-14">
                    <h2>14. General Provisions</h2>
                    <h3>14.1 Entire Agreement</h3>
                    <p>These Terms of Service, together with any signed proposal, SOW, or <a href="/dpa">DPA</a>, constitute the entire agreement between you and Falhen Productions and supersede all prior understandings.</p>

                    <h3>14.2 Severability</h3>
                    <p>If any provision is found unenforceable, it shall be modified to the minimum extent necessary to make it enforceable, and the remaining provisions will continue in full force.</p>

                    <h3>14.3 Waiver</h3>
                    <p>Failure to enforce any provision shall not constitute a waiver of our right to enforce that provision in the future unless made in writing.</p>

                    <h3>14.4 Assignment</h3>
                    <p>You may not assign your rights or obligations under these terms without our prior written consent. Falhen Productions may assign these terms in connection with a merger, acquisition, or sale of assets.</p>

                    <h3>14.5 Contact</h3>
                    <p>For questions about these Terms of Service, contact us at: <?php echo falhenProtectedEmailText('legal@falhen.com', ['fallback' => 'Legal Desk']); ?> | <?php echo falhenProtectedEmailText('hello@falhen.com', ['fallback' => 'Studio Desk']); ?>.</p>
                </section>

                <footer class="legal-footer">
                    <div class="legal-footer-links">
                        <a href="/privacy"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Privacy Policy</a>
                        <a href="/cookies"><i class="fa-solid fa-cookie" aria-hidden="true"></i> Cookie Policy</a>
                        <a href="/dpa"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> Data Processing Agreement</a>
                    </div>
                    <a href="/"><i class="fa-solid fa-house" aria-hidden="true"></i> Back to Home</a>
                </footer>
            </main>
        </div>
    </div>

    <nav class="mobile-bottom-dock" aria-label="Mobile Quick Navigation">
        <a href="/" class="dock-item"><div class="dock-icon-box"><i class="fa-solid fa-house"></i></div><span class="dock-label">HOME</span></a>
        <a href="/services" class="dock-item"><div class="dock-icon-box"><i class="fa-solid fa-briefcase"></i></div><span class="dock-label">SERVICES</span></a>
        <a href="/portfolio" class="dock-item"><div class="dock-icon-box"><i class="fa-solid fa-film"></i></div><span class="dock-label">WORK</span></a>
        <a href="/contact" class="dock-item"><div class="dock-icon-box"><i class="fa-solid fa-envelope"></i></div><span class="dock-label">CONTACT</span></a>
        <button type="button" class="dock-item dock-top-btn" onclick="window.scrollTo({top: 0, behavior: 'smooth'})"><div class="dock-icon-box"><i class="fa-solid fa-arrow-up"></i></div><span class="dock-label">TOP</span></button>
    </nav>

    <?php require_once __DIR__ . '/includes/cookie-banner.php'; ?>
    <?php falhenRenderAntiSpamScript(); ?>
    <script src="/assets/js/main.js"></script>
    <script src="/assets/js/legal.js"></script>
</body>
</html>
